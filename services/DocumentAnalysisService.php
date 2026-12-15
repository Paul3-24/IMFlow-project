<?php
/**
 * AI document analysis, writing assistant and preliminary evaluation.
 *
 * Every run is stored in ai_analysis_results (status pending → completed or
 * failed) and its individual findings in ai_suggestions, where a person can
 * accept, modify or reject each one. Nothing here touches the uploaded file,
 * a review or a submission status.
 */
class DocumentAnalysisService
{
    /* ============================================================ sources */

    /**
     * Resolve what to analyze. $in: source=file|upload|text, file_id, text.
     * Returns paragraphs + metadata, after access checks and validation.
     */
    public static function resolveSource(array $user, array $in, ?array $upload, bool $allowText = true): array
    {
        $source = (string) ($in['source'] ?? 'file');
        if ($source === 'file') {
            $fileId = (int) ($in['file_id'] ?? 0);
            $f = db_one('SELECT f.*, r.submission_id, r.version_no FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE f.id = :id', ['id' => $fileId]);
            if (!$f) throw new AIException('Choose a file to analyze.', 422);
            $sub = load_submission((int) $f['submission_id']);
            if (!$sub || !self::canUseSubmission($sub, $user)) throw new AIException('You do not have access to this file.', 403);
            try {
                $path = stored_file_path($f);
            } catch (RuntimeException $e) {
                throw new AIException('The file is missing from storage.', 404);
            }
            $x = TextExtractor::extract($path, $f['original_name']);
            return $x + ['label' => $f['original_name'] . ' (v' . $f['version_no'] . ')', 'sha256' => $f['sha256'], 'file' => $f,
                         'submission' => $sub, 'revision_id' => (int) $f['revision_id']];
        }
        if ($source === 'upload') {
            if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new AIException('Choose a PDF or DOCX file to upload.', 422);
            // Validated and stored privately for the uploader (storage/uploads/ai, served only to them)
            $up = TemplateComparisonService::storeAnalyzerUpload($user, $upload, (string) ($in['title'] ?? ''));
            $x = TextExtractor::extract($up['path'], $up['original_name']);
            return $x + ['label' => mb_substr($up['original_name'], 0, 200) . ' (uploaded for analysis)', 'sha256' => $up['sha256'],
                         'file' => null, 'submission' => null, 'revision_id' => null, 'upload_id' => $up['id']];
        }
        if ($source === 'text' && $allowText) {
            $text = trim(str_replace("\r\n", "\n", (string) ($in['text'] ?? '')));
            if (mb_strlen($text) < 40) throw new AIException('Paste at least a few sentences (40 characters or more).', 422);
            if (mb_strlen($text) > 100000) throw new AIException('Pasted text is limited to 100,000 characters.', 422);
            $paras = array_values(array_filter(array_map('trim', preg_split("/\n+/", $text)), fn($p) => $p !== ''));
            return ['paragraphs' => $paras, 'text' => implode("\n", $paras), 'method' => 'pasted', 'label' => 'Pasted text',
                    'sha256' => hash('sha256', $text), 'file' => null, 'submission' => null, 'revision_id' => null];
        }
        throw new AIException('Unknown document source.', 422);
    }

    /** AI may read a submission's files: owner, IMDC staff/admin, or an assigned reviewer. */
    public static function canUseSubmission(array $sub, array $user): bool
    {
        if (in_array($user['role'], ['admin', 'staff'], true)) return true;
        if ((int) $sub['faculty_id'] === (int) $user['id']) return true;
        return $user['role'] === 'reviewer' && is_assigned_reviewer((int) $sub['id'], (int) $user['id']);
    }

    /** Files the user may pick in the analyzers (main + supporting PDF/DOCX). */
    public static function pickableFiles(array $user, int $limit = 80): array
    {
        $where = match ($user['role']) {
            'faculty'  => 'm.faculty_id = :u',
            'reviewer' => "EXISTS (SELECT 1 FROM reviewer_assignments ra JOIN reviewers rr ON rr.id = ra.reviewer_id WHERE ra.submission_id = s.id AND rr.user_id = :u AND ra.status <> 'cancelled')",
            default    => "s.status <> 'draft' AND :u > 0",
        };
        return db_all("SELECT f.id, f.original_name, f.file_role, v.version_no, s.id AS submission_id, s.reference_no, m.title, s.status, m.material_type_id
                         FROM submission_files f JOIN revisions v ON v.id = f.revision_id JOIN submissions s ON s.id = v.submission_id
                         JOIN instructional_materials m ON m.id = s.material_id
                        WHERE ($where) AND (lower(f.original_name) LIKE '%.pdf' OR lower(f.original_name) LIKE '%.docx')
                        ORDER BY s.updated_at DESC, v.version_no DESC, f.file_role, f.id LIMIT $limit", ['u' => $user['id']]);
    }

    /* ======================================================= bookkeeping */

    public static function startRecord(string $type, array $user, array $src, array $sentParas, bool $truncated, array $meta, ?int $assignmentId = null): int
    {
        return (int) db_val('INSERT INTO ai_analysis_results (user_id, analysis_type, submission_id, revision_id, file_id, upload_id, material_type_id, assignment_id, source_label,
                                  source_sha256, source_chars, sent_chars, was_truncated, provider, model, request_meta)
                             VALUES (:u, :t, :s, :r, :f, :up, :mt, :a, :l, :h, :sc, :sent, :tr, :p, :m, CAST(:meta AS jsonb)) RETURNING id', [
            'up' => $src['upload_id'] ?? null, 'mt' => $src['material_type_id'] ?? ($src['submission']['material_type_id'] ?? null),
            'u' => $user['id'], 't' => $type, 's' => $src['submission']['id'] ?? null, 'r' => $src['revision_id'] ?? null,
            'f' => $src['file']['id'] ?? null, 'a' => $assignmentId, 'l' => mb_substr($src['label'], 0, 255), 'h' => $src['sha256'] ?? null,
            'sc' => mb_strlen($src['text'] ?? implode("\n", $src['paragraphs'] ?? [])), 'sent' => mb_strlen(implode("\n", $sentParas)),
            'tr' => $truncated, 'p' => AIService::provider(), 'm' => AIService::model(),
            'meta' => json_encode($meta + ['extraction' => $src['method'] ?? null], JSON_UNESCAPED_UNICODE),
        ]);
    }

    public static function finishRecord(int $id, array $res, array $result, string $summary): void
    {
        db_exec("UPDATE ai_analysis_results SET status = 'completed', summary = :s, result = CAST(:r AS jsonb), input_tokens = :i,
                        output_tokens = :o, duration_ms = :d, completed_at = now() WHERE id = :id", [
            's' => mb_substr($summary, 0, 4000), 'r' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'i' => $res['input_tokens'], 'o' => $res['output_tokens'], 'd' => $res['duration_ms'], 'id' => $id]);
    }

    public static function failRecord(int $id, Throwable $e): void
    {
        try {
            db_exec("UPDATE ai_analysis_results SET status = 'failed', error_message = :e, completed_at = now() WHERE id = :id",
                ['e' => mb_substr(AIService::userError($e), 0, 1000), 'id' => $id]);
        } catch (Throwable $ignored) {
        }
    }

    private static function addSuggestion(int $analysisId, int $order, array $s): void
    {
        db_exec('INSERT INTO ai_suggestions (analysis_id, criterion_id, category, severity, location, paragraph_index, original_text,
                        suggested_text, explanation, suggested_score, sort_order)
                 VALUES (:a, :c, :cat, :sev, :loc, :pi, :o, :sg, :ex, :sc, :ord)', [
            'a' => $analysisId, 'c' => $s['criterion_id'] ?? null, 'cat' => $s['category'], 'sev' => AIService::severity($s['severity'] ?? 'medium'),
            'loc' => isset($s['location']) ? mb_substr(AIService::str($s['location']), 0, 255) : null,
            'pi' => $s['paragraph_index'] ?? null, 'o' => ($s['original'] ?? null) !== null ? AIService::str($s['original'], 4000) : null,
            'sg' => ($s['suggested'] ?? null) !== null && $s['suggested'] !== '' ? AIService::str($s['suggested'], 4000) : null,
            'ex' => AIService::str($s['explanation'] ?? '', 4000) ?: '—', 'sc' => $s['score'] ?? null, 'ord' => $order]);
    }

    /** Shared run wrapper: limits, privacy, redaction, record keeping, errors. */
    private static function run(string $type, string $feature, array $user, array $src, bool $confirmed, array $meta,
                                callable $prompt, callable $mock, callable $store, ?int $assignmentId = null): int
    {
        AIService::assertFeature($feature, $user);
        AIService::assertContentAllowed($confirmed);
        AIService::checkRateLimit((int) $user['id']);
        [$paras, $truncated] = AIService::fitParagraphs($src['paragraphs']);
        $redactions = [];
        $sendParas = array_map(function ($p) use (&$redactions) {
            $c = [];
            $r = AIService::redact($p, $c);
            foreach ($c as $k => $v) $redactions[$k] = ($redactions[$k] ?? 0) + $v;
            return $r;
        }, $paras);
        $id = self::startRecord($type, $user, $src, $paras, $truncated, $meta + ['redactions' => $redactions], $assignmentId);
        log_activity('ai.' . $type, 'ai_analysis', $id, ['provider' => AIService::provider(), 'source' => $src['label']]);
        try {
            [$system, $userMsg] = $prompt($sendParas, $truncated);
            $res = AIService::generate($system, [['role' => 'user', 'content' => $userMsg]], true, fn() => $mock($paras));
            if (!is_array($res['data'])) throw new AIException('The AI answer could not be read.', 502);
            db_tx(function () use ($id, $res, $paras, $store, $truncated) {
                [$result, $summary] = $store($id, $res['data'], $paras, $truncated);
                self::finishRecord($id, $res, $result, $summary);
            });
            return $id;
        } catch (Throwable $e) {
            self::failRecord($id, $e);
            throw $e instanceof AIException ? $e : new AIException(AIService::userError($e), 500, $e);
        }
    }

    private static function context(array $src, array $in = []): string
    {
        $s = $src['submission'];
        if (!$s) return 'Material details: not linked to a submission (' . $src['label'] . ').';
        return "Material details: title \"{$s['title']}\"; type {$s['material_type']}; course {$s['course_code']} – {$s['course_title']}; "
            . "department {$s['department_code']}; {$s['academic_year']}, {$s['semester']}.";
    }

    /* =================================================== A. document analysis */

    public static function analyze(array $user, array $in, ?array $upload): int
    {
        AIService::assertFeature('analysis', $user);
        $src = self::resolveSource($user, $in, $upload);
        $typeName = null;
        if (!$src['submission'] && !empty($in['material_type_id']) && ($t = db_one('SELECT id, name FROM material_types WHERE id = :id', ['id' => (int) $in['material_type_id']]))) {
            $src['material_type_id'] = (int) $t['id'];
            $typeName = $t['name'];
        }
        $meta = ['title' => $src['submission']['title'] ?? $src['label'], 'material_type' => $src['submission']['material_type'] ?? ($typeName ?? 'document')];
        return self::run('document_analysis', 'analysis', $user, $src, !empty($in['confirm']), [],
            function (array $paras, bool $truncated) use ($src) {
                $system = AIService::guardrails() . "\n\nTASK: Analyze an instructional material for the IMDC. Find what is missing or incomplete, unclear explanations, organization problems and potentially inconsistent information, and recommend improvements. Refer to paragraphs as P<n>.\n\n"
                    . "JSON schema:\n{\n  \"summary\": \"concise summary of the material, 3-6 sentences\",\n  \"key_topics\": [\"...\"],\n"
                    . "  \"sections_found\": [{\"section\": \"...\", \"location\": \"P3\"}],\n"
                    . "  \"missing_sections\": [{\"section\": \"...\", \"reason\": \"...\", \"severity\": \"low|medium|high\"}],\n"
                    . "  \"unclear_explanations\": [{\"location\": \"P7\", \"excerpt\": \"short quote\", \"issue\": \"...\", \"suggestion\": \"...\"}],\n"
                    . "  \"organization\": {\"assessment\": \"...\", \"strengths\": [\"...\"], \"issues\": [\"...\"]},\n"
                    . "  \"inconsistencies\": [{\"location\": \"P4, P19\", \"description\": \"...\", \"excerpts\": [\"...\"]}],\n"
                    . "  \"recommendations\": [{\"priority\": \"low|medium|high\", \"recommendation\": \"...\", \"rationale\": \"...\"}]\n}\n"
                    . "Typical parts of an instructional material are learning objectives, introduction, lesson content, learning activities, assessment with answer key or rubric, summary and references; judge which apply to this material type. Use at most 12 items per list.";
                $user = self::context($src) . ($truncated ? "\nNOTE: the document was too long; only the first part is included." : '')
                    . "\n\n<document>\n" . AIService::numbered($paras) . "\n</document>";
                return [$system, $user];
            },
            fn(array $paras) => MockAI::analysis($paras, $meta),
            function (int $id, array $d, array $paras, bool $truncated) {
                $r = [
                    'summary' => AIService::str($d['summary'] ?? '', 3000),
                    'key_topics' => array_map(fn($x) => AIService::str($x, 120), AIService::list($d['key_topics'] ?? [], 12)),
                    'sections_found' => array_map(fn($x) => ['section' => AIService::str($x['section'] ?? $x, 120), 'location' => AIService::str($x['location'] ?? '', 40)], AIService::list($d['sections_found'] ?? [], 20)),
                    'missing_sections' => AIService::list($d['missing_sections'] ?? [], 12),
                    'unclear_explanations' => AIService::list($d['unclear_explanations'] ?? [], 12),
                    'organization' => [
                        'assessment' => AIService::str($d['organization']['assessment'] ?? '', 1500),
                        'strengths' => array_map(fn($x) => AIService::str($x, 400), AIService::list($d['organization']['strengths'] ?? [], 8)),
                        'issues' => array_map(fn($x) => AIService::str($x, 400), AIService::list($d['organization']['issues'] ?? [], 8)),
                    ],
                    'inconsistencies' => AIService::list($d['inconsistencies'] ?? [], 12),
                    'recommendations' => AIService::list($d['recommendations'] ?? [], 12),
                    'paragraph_count' => count($paras),
                    'truncated' => $truncated,
                ];
                $n = 0;
                foreach ($r['missing_sections'] as $m) self::addSuggestion($id, $n++, ['category' => 'missing_section', 'severity' => $m['severity'] ?? 'medium', 'location' => $m['section'] ?? '', 'explanation' => ($m['section'] ?? 'Section') . ': ' . ($m['reason'] ?? '')]);
                foreach ($r['unclear_explanations'] as $u) self::addSuggestion($id, $n++, ['category' => 'unclear', 'location' => $u['location'] ?? '', 'original' => $u['excerpt'] ?? null, 'suggested' => $u['suggestion'] ?? null, 'explanation' => $u['issue'] ?? '']);
                foreach ($r['inconsistencies'] as $c) self::addSuggestion($id, $n++, ['category' => 'inconsistency', 'location' => $c['location'] ?? '', 'original' => AIService::str($c['excerpts'] ?? '', 1000) ?: null, 'explanation' => $c['description'] ?? '']);
                foreach ($r['organization']['issues'] as $o) self::addSuggestion($id, $n++, ['category' => 'organization', 'explanation' => $o]);
                foreach ($r['recommendations'] as $c) self::addSuggestion($id, $n++, ['category' => 'recommendation', 'severity' => $c['priority'] ?? 'medium', 'explanation' => ($c['recommendation'] ?? '') . (!empty($c['rationale']) ? ' — ' . $c['rationale'] : '')]);
                return [$r, $r['summary']];
            });
    }

    /* =================================================== B. writing assistant */

    public static function writing(array $user, array $in, ?array $upload): int
    {
        AIService::assertFeature('writing', $user);
        $src = self::resolveSource($user, $in, $upload);
        return self::run('writing_assistant', 'writing', $user, $src, !empty($in['confirm']), ['focus' => AIService::str($in['focus'] ?? '', 200)],
            function (array $paras, bool $truncated) use ($src, $in) {
                $system = AIService::guardrails() . "\n\nTASK: Act as a careful copy editor for an instructional material. Find grammar and spelling issues, wording that could be clearer, sentence-structure problems, readability problems, ambiguous explanations, and ways to improve the instructional content. Each suggestion must refer to one paragraph number and quote the exact original text from that paragraph (copied character for character) so the edit can be applied automatically. Keep the author's meaning and voice; do not rewrite whole sections.\n\n"
                    . "JSON schema:\n{\n  \"overview\": \"2-4 sentences on the overall writing quality\",\n  \"suggestions\": [{\n    \"paragraph\": 12,\n    \"category\": \"grammar|spelling|wording|sentence_structure|readability|ambiguity|instructional\",\n"
                    . "    \"original\": \"exact text from that paragraph\",\n    \"suggestion\": \"replacement text, or null when the advice cannot be expressed as a replacement\",\n    \"explanation\": \"why\",\n    \"severity\": \"low|medium|high\"\n  }]\n}\nReturn at most 60 suggestions, most important first.";
                $focus = AIService::str($in['focus'] ?? '', 200);
                $user = self::context($src) . ($focus ? "\nThe author asks you to focus on: $focus" : '') . ($truncated ? "\nNOTE: only the first part of the document is included." : '')
                    . "\n\n<document>\n" . AIService::numbered($paras) . "\n</document>";
                return [$system, $user];
            },
            fn(array $paras) => MockAI::writing($paras),
            function (int $id, array $d, array $paras, bool $truncated) {
                $allowed = ['grammar', 'spelling', 'wording', 'sentence_structure', 'readability', 'ambiguity', 'instructional'];
                $n = 0;
                $skipped = 0;
                foreach (AIService::list($d['suggestions'] ?? [], 80) as $s) {
                    $pi = (int) ($s['paragraph'] ?? 0) - 1;
                    $orig = (string) ($s['original'] ?? '');
                    $cat = in_array($s['category'] ?? '', $allowed, true) ? $s['category'] : 'wording';
                    $sug = isset($s['suggestion']) && is_string($s['suggestion']) && trim($s['suggestion']) !== '' ? $s['suggestion'] : null;
                    // An edit can only be applied when the quoted text really is in that paragraph
                    if (!isset($paras[$pi]) || $orig === '' || !str_contains($paras[$pi], $orig)) {
                        if ($sug !== null) { $skipped++; continue; }
                        $pi = isset($paras[$pi]) ? $pi : null;
                    }
                    if ($sug === $orig) continue;
                    self::addSuggestion($id, $n++, ['category' => $cat, 'severity' => $s['severity'] ?? 'low', 'paragraph_index' => $pi,
                        'location' => $pi !== null ? 'P' . ($pi + 1) : null, 'original' => $orig ?: null, 'suggested' => $sug, 'explanation' => $s['explanation'] ?? '']);
                }
                $r = ['overview' => AIService::str($d['overview'] ?? '', 2000), 'paragraphs' => $paras, 'truncated' => $truncated,
                      'unverifiable_dropped' => $skipped];
                return [$r, $r['overview'] ?: "$n writing suggestions"];
            });
    }

    /** Paragraphs with accepted/modified edits applied. The original upload is never modified. */
    public static function editedParagraphs(array $analysis): array
    {
        $paras = $analysis['result']['paragraphs'] ?? [];
        $sugs = db_all("SELECT * FROM ai_suggestions WHERE analysis_id = :a AND status IN ('accepted','modified') AND paragraph_index IS NOT NULL
                         AND original_text IS NOT NULL ORDER BY paragraph_index, sort_order", ['a' => $analysis['id']]);
        $applied = 0;
        foreach ($sugs as $s) {
            $new = $s['status'] === 'modified' ? $s['final_text'] : $s['suggested_text'];
            $i = (int) $s['paragraph_index'];
            if ($new === null || !isset($paras[$i])) continue;
            $pos = strpos($paras[$i], $s['original_text']);
            if ($pos === false) continue;   // overlapping edit already changed this text
            $paras[$i] = substr_replace($paras[$i], $new, $pos, strlen($s['original_text']));
            $applied++;
        }
        return [$paras, $applied];
    }

    /* ============================================ C. preliminary evaluation */

    public static function loadAssignment(int $assignmentId, array $user): array
    {
        $a = db_one('SELECT ra.*, r.user_id AS reviewer_user_id FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id WHERE ra.id = :id', ['id' => $assignmentId]);
        if (!$a || ($user['role'] !== 'admin' && (int) $a['reviewer_user_id'] !== (int) $user['id'])) {
            throw new AIException('Review assignment not found.', 404);
        }
        return $a;
    }

    public static function evaluate(array $user, array $in): int
    {
        AIService::assertFeature('evaluation', $user);
        $a = self::loadAssignment((int) ($in['assignment_id'] ?? 0), $user);
        if ($a['status'] === 'cancelled') throw new AIException('This assignment was cancelled.', 422);
        $main = db_one("SELECT id FROM submission_files WHERE revision_id = :r AND file_role = 'main' ORDER BY id LIMIT 1", ['r' => $a['revision_id']]);
        if (!$main) throw new AIException('This version has no main file.', 422);
        $src = self::resolveSource($user, ['source' => 'file', 'file_id' => $main['id']], null, false);

        $all = db_all('SELECT * FROM evaluation_criteria WHERE is_active AND use_for_ai ORDER BY sort_order, id');
        $chosen = array_map('intval', (array) ($in['criteria'] ?? []));
        $criteria = $chosen ? array_values(array_filter($all, fn($c) => in_array((int) $c['id'], $chosen, true))) : $all;
        if (!$criteria) throw new AIException('Select at least one evaluation criterion.', 422);
        $byCode = array_column($criteria, null, 'code');

        return self::run('preliminary_evaluation', 'evaluation', $user, $src, !empty($in['confirm']),
            ['criteria' => array_column($criteria, 'code')],
            function (array $paras, bool $truncated) use ($src, $criteria) {
                $list = implode("\n", array_map(fn($c) => "- {$c['code']}: {$c['name']} (score 1-{$c['max_score']}). {$c['description']}" . ($c['ai_guidance'] ? " Look for: {$c['ai_guidance']}" : ''), $criteria));
                $system = AIService::guardrails() . "\n\nTASK: Prepare a PRELIMINARY evaluation to help a human reviewer. You do not decide anything: the reviewer will inspect, edit, accept or reject each of your suggestions and choose the official scores. For each criterion give strengths, weaknesses with explanations and locations, a suggested score (advisory only) and feedback the reviewer could give the author. Then identify sections that need improvement and draft an overall comment and a list of recommended revisions.\n\n"
                    . "CRITERIA:\n$list\n\nJSON schema:\n{\n  \"overall_summary\": \"...\",\n  \"criteria\": [{\"criterion_code\": \"one of the codes above\", \"suggested_score\": 3, \"strengths\": [\"...\"],\n"
                    . "     \"weaknesses\": [{\"issue\": \"...\", \"location\": \"P12\", \"explanation\": \"...\"}], \"suggested_feedback\": \"text the reviewer could send the author\"}],\n"
                    . "  \"sections_needing_improvement\": [{\"location\": \"...\", \"reason\": \"...\"}],\n  \"suggested_overall_comment\": \"...\",\n  \"suggested_recommended_revisions\": [\"one actionable revision per item\"]\n}";
                $user = self::context($src) . ($truncated ? "\nNOTE: only the first part of the document is included; say so where it matters." : '')
                    . "\n\n<document>\n" . AIService::numbered($paras) . "\n</document>";
                return [$system, $user];
            },
            fn(array $paras) => MockAI::evaluation($paras, $criteria),
            function (int $id, array $d, array $paras, bool $truncated) use ($byCode) {
                $n = 0;
                $crit = [];
                foreach (AIService::list($d['criteria'] ?? [], 20) as $c) {
                    $code = (string) ($c['criterion_code'] ?? '');
                    if (!isset($byCode[$code])) continue;            // ignore criteria the AI invented
                    $cr = $byCode[$code];
                    $score = is_numeric($c['suggested_score'] ?? null) ? max(1, min((int) $cr['max_score'], (int) round((float) $c['suggested_score']))) : null;
                    $weak = array_map(fn($w) => ['issue' => AIService::str($w['issue'] ?? $w, 500), 'location' => AIService::str($w['location'] ?? '', 60), 'explanation' => AIService::str($w['explanation'] ?? '', 800)], AIService::list($c['weaknesses'] ?? [], 8));
                    $crit[$code] = ['criterion_id' => (int) $cr['id'], 'name' => $cr['name'], 'max_score' => (int) $cr['max_score'], 'suggested_score' => $score,
                                    'strengths' => array_map(fn($x) => AIService::str($x, 400), AIService::list($c['strengths'] ?? [], 8)), 'weaknesses' => $weak];
                    $detail = $weak ? "\nWeaknesses: " . implode('; ', array_map(fn($w) => $w['issue'] . ($w['location'] ? " ({$w['location']})" : ''), $weak)) : '';
                    self::addSuggestion($id, $n++, ['category' => 'criterion_feedback', 'criterion_id' => (int) $cr['id'], 'score' => $score,
                        'location' => $cr['name'], 'suggested' => AIService::str($c['suggested_feedback'] ?? '', 2000), 'explanation' => 'Suggested remarks for ' . $cr['name'] . '.' . $detail, 'severity' => $weak ? 'medium' : 'low']);
                }
                $overall = AIService::str($d['suggested_overall_comment'] ?? '', 4000);
                if ($overall !== '') self::addSuggestion($id, $n++, ['category' => 'general_feedback', 'location' => 'Overall evaluation', 'suggested' => $overall, 'explanation' => 'Draft overall evaluation for the review form.']);
                $revs = array_map(fn($x) => AIService::str($x, 500), AIService::list($d['suggested_recommended_revisions'] ?? [], 15));
                if ($revs) self::addSuggestion($id, $n++, ['category' => 'recommendation', 'location' => 'Recommended revisions', 'suggested' => implode("\n", array_map(fn($r) => '- ' . $r, $revs)), 'explanation' => 'Draft list of recommended revisions for the review form.']);
                foreach (AIService::list($d['sections_needing_improvement'] ?? [], 10) as $s) {
                    self::addSuggestion($id, $n++, ['category' => 'unclear', 'location' => AIService::str($s['location'] ?? '', 100), 'explanation' => AIService::str($s['reason'] ?? $s, 800)]);
                }
                $r = ['overall_summary' => AIService::str($d['overall_summary'] ?? '', 3000), 'criteria' => array_values($crit),
                      'sections_needing_improvement' => AIService::list($d['sections_needing_improvement'] ?? [], 10), 'truncated' => $truncated,
                      'notice' => 'Suggested scores are advisory. They are never copied into the review; the reviewer chooses every official score.'];
                return [$r, $r['overall_summary']];
            }, (int) $a['id']);
    }

    /**
     * Copy the reviewer's ACCEPTED (or edited) suggestions into their review draft.
     * Scores are never copied. Returns how many fields were filled.
     */
    public static function applyToReviewDraft(int $analysisId, array $user): int
    {
        $an = self::loadAnalysis($analysisId, $user, true);
        if ($an['analysis_type'] !== 'preliminary_evaluation' || !$an['assignment_id']) throw new AIException('Not an evaluation.', 422);
        $a = self::loadAssignment((int) $an['assignment_id'], $user);
        if ((int) $a['reviewer_user_id'] !== (int) $user['id']) throw new AIException('Only the assigned reviewer can fill this review.', 403);
        if (!in_array($a['status'], ['assigned', 'in_progress'], true)) throw new AIException('This review is closed.', 422);

        $sugs = db_all("SELECT * FROM ai_suggestions WHERE analysis_id = :a AND status IN ('accepted','modified') ORDER BY sort_order", ['a' => $analysisId]);
        if (!$sugs) throw new AIException('Accept or edit at least one suggestion first.', 422);
        $review = db_one('SELECT * FROM reviews WHERE assignment_id = :a', ['a' => $a['id']]);
        $data = ['summary' => $review['summary'] ?? '', 'recommendations' => $review['recommendations'] ?? '', 'recommendation' => $review['recommendation'] ?? '',
                 'completeness_ok' => $review === null || $review['completeness_ok'] === null ? '' : ($review['completeness_ok'] ? '1' : '0'), 'scores' => []];
        if ($review) {
            foreach (db_all('SELECT * FROM review_scores WHERE review_id = :r', ['r' => $review['id']]) as $s) {
                $data['scores'][$s['criterion_id']] = ['score' => $s['score'], 'remarks' => $s['remarks'] ?? ''];
            }
        }
        $join = fn(string $old, string $new) => trim($old) === '' ? $new : (str_contains($old, $new) ? $old : rtrim($old) . "\n" . $new);
        $filled = 0;
        foreach ($sugs as $s) {
            $text = trim((string) ($s['status'] === 'modified' ? $s['final_text'] : ($s['suggested_text'] ?? $s['explanation'])));
            if ($text === '') continue;
            if ($s['category'] === 'criterion_feedback' && $s['criterion_id']) {
                $cid = (int) $s['criterion_id'];
                $data['scores'][$cid]['score'] = $data['scores'][$cid]['score'] ?? '';
                $data['scores'][$cid]['remarks'] = mb_substr($join($data['scores'][$cid]['remarks'] ?? '', $text), 0, 1000);
                $filled++;
            } elseif ($s['category'] === 'general_feedback') {
                $data['summary'] = mb_substr($join($data['summary'], $text), 0, 5000);
                $filled++;
            } elseif (in_array($s['category'], ['recommendation', 'unclear'], true)) {
                $line = $s['category'] === 'unclear' ? '- ' . ($s['location'] ? $s['location'] . ': ' : '') . $text : $text;
                $data['recommendations'] = mb_substr($join($data['recommendations'], $line), 0, 5000);
                $filled++;
            }
        }
        if (!$filled) throw new AIException('None of the accepted suggestions can be placed on the review form.', 422);
        try {
            wf_save_review($a, $data, false);
        } catch (WorkflowException $e) {
            throw new AIException($e->getMessage(), 422);
        }
        log_activity('ai.evaluation_applied', 'ai_analysis', $analysisId, ['fields' => $filled]);
        return $filled;
    }

    /* ========================================================= viewing */

    /** Load an analysis the user may see (its author; administrators may view all). */
    public static function loadAnalysis(int $id, array $user, bool $mustOwn = false): array
    {
        $a = db_one('SELECT * FROM ai_analysis_results WHERE id = :id', ['id' => $id]);
        if (!$a) throw new AIException('AI result not found.', 404);
        $own = (int) $a['user_id'] === (int) $user['id'];
        if (!$own && ($mustOwn || $user['role'] !== 'admin')) throw new AIException('AI result not found.', 404);
        $a['result'] = json_decode($a['result'] ?: '{}', true) ?: [];
        $a['request_meta'] = json_decode($a['request_meta'] ?: '{}', true) ?: [];
        return $a;
    }

    public static function loadByPublicId(string $uuid, array $user): array
    {
        if (!preg_match('/^[0-9a-f\-]{36}$/i', $uuid)) throw new AIException('AI result not found.', 404);
        $id = (int) db_val('SELECT id FROM ai_analysis_results WHERE public_id = CAST(:p AS uuid)', ['p' => $uuid]);
        return self::loadAnalysis($id, $user);
    }

    /** Accept / modify / reject / reset one suggestion. Only the person who ran the analysis decides. */
    public static function decide(int $suggestionId, string $decision, ?string $text, array $user): array
    {
        $s = db_one('SELECT s.*, a.user_id, a.analysis_type FROM ai_suggestions s JOIN ai_analysis_results a ON a.id = s.analysis_id WHERE s.id = :id', ['id' => $suggestionId]);
        if (!$s || (int) $s['user_id'] !== (int) $user['id']) throw new AIException('Suggestion not found.', 404);
        $map = ['accept' => 'accepted', 'modify' => 'modified', 'reject' => 'rejected', 'reset' => 'pending'];
        if (!isset($map[$decision])) throw new AIException('Unknown decision.', 422);
        $status = $map[$decision];
        $final = null;
        if ($status === 'modified') {
            $final = trim((string) $text);
            if ($final === '' || mb_strlen($final) > 4000) throw new AIException('Enter your edited text (up to 4,000 characters).', 422);
        }
        db_exec('UPDATE ai_suggestions SET status = :st, final_text = :f, decided_by = :u, decided_at = CASE WHEN :st2 = \'pending\' THEN NULL ELSE now() END WHERE id = :id',
            ['st' => $status, 'st2' => $status, 'f' => $final, 'u' => $status === 'pending' ? null : $user['id'], 'id' => $suggestionId]);
        return db_one('SELECT id, status, final_text, decided_at FROM ai_suggestions WHERE id = :id', ['id' => $suggestionId]);
    }
}
