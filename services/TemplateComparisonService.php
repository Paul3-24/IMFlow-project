<?php
/**
 * BISU template comparison for the AI Document Analyzer.
 *
 * 1. Resolve and validate the document (a submission file the user may read,
 *    or a new upload that is stored privately for the uploader).
 * 2. Find the active, published BISU template for the material type.
 * 3. Measure formatting deterministically (DocumentInspector) and run rule
 *    checks. The AI never decides fonts, sizes, margins or spacing.
 * 4. Send only the extracted text (redacted) and the requirements that need
 *    reading to the AI provider (Gemini), asking for structured JSON.
 * 5. Validate the answer: unknown requirement ids are dropped, statuses are
 *    restricted to four values, and "passed" is only accepted when the quoted
 *    evidence really appears in the document. Anything that cannot be
 *    confirmed becomes "Unable to verify".
 * 6. Store the report with the exact template version used.
 *
 * The report is advisory. It never approves, rejects or scores a material.
 */
class TemplateComparisonService
{
    public const STATUSES = ['passed' => 'Passed', 'missing' => 'Missing', 'needs_improvement' => 'Needs Improvement', 'unable_to_verify' => 'Unable to Verify'];
    public const STATUS_TONES = ['passed' => 'success', 'missing' => 'danger', 'needs_improvement' => 'warning', 'unable_to_verify' => 'secondary'];
    public const STATUS_ICONS = ['passed' => 'check-circle-fill', 'missing' => 'x-circle-fill', 'needs_improvement' => 'exclamation-triangle-fill', 'unable_to_verify' => 'question-circle-fill'];
    public const WRITING_ASPECTS = [
        'grammar_spelling' => 'Grammar and spelling', 'clarity' => 'Sentence clarity', 'readability' => 'Readability',
        'organization' => 'Organization of ideas', 'terminology' => 'Consistency of terminology',
    ];
    private const AI_TYPES = ['section_present', 'ai_review'];

    /* =============================================================== run */

    public static function analyze(array $user, array $in, ?array $upload): int
    {
        AIService::assertFeature('analysis', $user);
        AIService::checkRateLimit((int) $user['id']);
        $doc = self::resolveDocument($user, $in, $upload);
        $type = db_one('SELECT id, name FROM material_types WHERE id = :id', ['id' => $doc['material_type_id']]);
        if (!$type) throw new AIException('Select the material type.', 422);
        $active = TemplateService::activeForType((int) $type['id']);
        if (!$active) {
            throw new AIException('BISU template comparison is unavailable for ' . $type['name'] . ' because no approved template has been published. Run a general analysis instead.', 422);
        }
        $useAi = !empty($in['ai_review']);
        $writing = $useAi && !empty($in['writing_review']) && setting_bool('ai_template_writing_review');
        $aiSkip = null;
        if ($useAi) {
            if (AIService::isExternal() && !setting_bool('ai_external_authorized')) {
                $aiSkip = 'The AI review was skipped: sending material content to ' . AIService::providerLabel() . ' has not been authorized by the institution. Formatting and structure were still checked on the IMFlow server.';
                $useAi = $writing = false;
            } else {
                AIService::assertContentAllowed(!empty($in['confirm']));
            }
        }

        $x = TextExtractor::extract($doc['path'], $doc['original_name']);
        $profile = DocumentInspector::inspect($doc['path'], $doc['ext']);
        $paras = $x['paragraphs'];
        $version = $active['version'];
        $reqs = $active['requirements'];

        $docInfo = [
            'title' => $doc['title'] ?: self::guessTitle($paras, $doc['original_name']),
            'faculty' => $doc['faculty_name'], 'material_type' => $type['name'], 'filename' => $doc['original_name'],
            'submission_version' => $doc['version_label'], 'reference_no' => $doc['reference_no'],
            'template' => $version['template_name'], 'template_version' => $version['version_label'], 'template_is_demo' => (bool) $version['is_demo'],
            'guideline_reference' => $version['guideline_reference'], 'format' => strtoupper($doc['ext']),
        ];
        $meta = ['extraction' => $x['method'], 'ai_review' => $useAi, 'writing_review' => $writing, 'options' => ['ai_review' => !empty($in['ai_review']), 'writing_review' => !empty($in['writing_review'])]];
        $id = (int) db_val("INSERT INTO ai_analysis_results (user_id, analysis_type, submission_id, revision_id, file_id, upload_id, material_type_id, template_version_id,
                                   source_label, source_sha256, source_chars, provider, model, request_meta)
                            VALUES (:u, 'template_comparison', :s, :r, :f, :up, :m, :tv, :l, :h, :c, :p, :mo, CAST(:meta AS jsonb)) RETURNING id", [
            'u' => $user['id'], 's' => $doc['submission_id'], 'r' => $doc['revision_id'], 'f' => $doc['file_id'], 'up' => $doc['upload_id'],
            'm' => $type['id'], 'tv' => $version['id'], 'l' => mb_substr($doc['label'], 0, 255), 'h' => $doc['sha256'], 'c' => mb_strlen($x['text']),
            'p' => $useAi ? AIService::provider() : 'rules', 'mo' => $useAi ? AIService::model() : 'imflow-rules', 'meta' => json_encode($meta)]);
        log_activity('ai.template_comparison', 'ai_analysis', $id, ['template' => $version['template_name'], 'version' => $version['version_label'],
            'source' => $doc['label'], 'ai' => $useAi ? AIService::provider() : 'none']);

        try {
            $headings = self::headingCandidates($paras);
            $findings = [];
            foreach ($reqs as $r) $findings[$r['id']] = self::ruleCheck($r, $profile, $paras, $headings);

            $ai = null;
            $aiError = null;
            $res = ['input_tokens' => null, 'output_tokens' => null, 'duration_ms' => null];
            $sent = ['chars' => 0, 'truncated' => false, 'redactions' => []];
            $aiItems = array_values(array_filter($reqs, fn($r) => in_array($r['check_type'], self::AI_TYPES, true) && ($findings[$r['id']]['status'] ?? null) === null));
            if ($useAi && ($aiItems || $writing)) {
                try {
                    [$ai, $res, $sent] = self::askAi($aiItems, $findings, $paras, $type['name'], $writing);
                } catch (AIException $e) {
                    if ($e->status() === 429 && str_contains($e->getMessage(), 'limit of')) throw $e;
                    $aiError = 'The AI review could not be completed: ' . $e->getMessage() . ' Items that needed it are marked "Unable to verify".';
                }
            }
            $docText = self::norm(implode("\n", $paras));
            $final = [];
            $order = 0;
            foreach ($reqs as $r) {
                $f = self::merge($r, $findings[$r['id']], $ai['findings'][$r['id']] ?? null, $docText, $useAi && !$aiError);
                $f['sort_order'] = $order++;
                $final[] = $f;
            }
            $general = [];
            foreach ($ai['general'] ?? [] as $g) {
                $g['sort_order'] = $order++;
                $general[] = $g;
            }
            $counts = array_fill_keys(array_keys(self::STATUSES), 0);
            foreach ($final as $f) $counts[$f['status']]++;
            $requiredOpen = count(array_filter($final, fn($f) => $f['is_required'] && in_array($f['status'], ['missing', 'needs_improvement'], true)));
            $overall = self::overall($counts, $requiredOpen);
            $result = [
                'document' => $docInfo + ['pages' => $profile['pages'] ?? null, 'words' => $profile['words'] ?? str_word_count(implode(' ', $paras))],
                'counts' => $counts, 'total' => count($final), 'required_open' => $requiredOpen, 'overall' => $overall,
                'summary' => AIService::str($ai['summary'] ?? '', 2000),
                'recommendations' => self::recommendations($final, $ai['recommendations'] ?? []),
                'profile' => self::profileSummary($profile),
                'notes' => array_values(array_filter([$aiSkip, $aiError, !empty($profile['error']) ? $profile['error'] : null,
                    !$useAi && !$aiSkip ? 'The AI review was not requested, so content and writing requirements are marked "Unable to verify".' : null,
                    $sent['truncated'] ? 'The document was longer than the AI limit; the AI read only the first part.' : null])),
                'ai_used' => $useAi && !$aiError,
            ];
            db_tx(function () use ($id, $final, $general, $result, $res, $sent, $overall) {
                foreach (array_merge($final, $general) as $f) {
                    db_exec('INSERT INTO ai_requirement_findings (analysis_id, requirement_id, category, requirement_name, expected, actual, status, explanation,
                                    suggestion, evidence, location, method, is_template_requirement, sort_order)
                             VALUES (:a, :r, :c, :n, :e, :ac, :s, :ex, :sg, :ev, :lo, :m, :t, :o)', [
                        'a' => $id, 'r' => $f['requirement_id'], 'c' => $f['category'], 'n' => mb_substr($f['name'], 0, 160), 'e' => $f['expected'],
                        'ac' => $f['actual'], 's' => $f['status'], 'ex' => $f['explanation'], 'sg' => $f['suggestion'], 'ev' => $f['evidence'],
                        'lo' => $f['location'] ? mb_substr($f['location'], 0, 120) : null, 'm' => $f['method'], 't' => $f['is_template'] ? 't' : 'f', 'o' => $f['sort_order']]);
                }
                db_exec("UPDATE ai_analysis_results SET status = 'completed', summary = :s, result = CAST(:r AS jsonb), sent_chars = :sc, was_truncated = :tr,
                                input_tokens = :i, output_tokens = :o, duration_ms = :d, completed_at = now(),
                                request_meta = request_meta || CAST(:rm AS jsonb) WHERE id = :id", [
                    's' => $overall['label'], 'r' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'sc' => $sent['chars'],
                    'tr' => $sent['truncated'] ? 't' : 'f', 'i' => $res['input_tokens'], 'o' => $res['output_tokens'], 'd' => $res['duration_ms'],
                    'rm' => json_encode(['redactions' => $sent['redactions']]), 'id' => $id]);
            });
            return $id;
        } catch (Throwable $e) {
            DocumentAnalysisService::failRecord($id, $e);
            throw $e instanceof AIException ? $e : new AIException(AIService::userError($e), 500, $e);
        }
    }

    /* ========================================================= documents */

    /** A submission file the user may read, or a validated upload stored for the uploader. */
    public static function resolveDocument(array $user, array $in, ?array $upload): array
    {
        $source = (string) ($in['source'] ?? 'file');
        if ($source === 'file') {
            $f = db_one('SELECT f.*, r.submission_id, r.version_no FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE f.id = :id', ['id' => (int) ($in['file_id'] ?? 0)]);
            if (!$f) throw new AIException('Choose a file to analyze.', 422);
            $sub = load_submission((int) $f['submission_id']);
            if (!$sub || !DocumentAnalysisService::canUseSubmission($sub, $user)) throw new AIException('You do not have access to this file.', 403);
            $path = TemplateService::storedPath($f['stored_name']);
            $ext = TextExtractor::validate($path, $f['original_name']);
            $owner = db_one('SELECT first_name, last_name FROM users WHERE id = :id', ['id' => $sub['faculty_id']]);
            $typeId = (int) ($in['material_type_id'] ?? 0) ?: (int) $sub['material_type_id'];
            return ['path' => $path, 'ext' => $ext, 'original_name' => $f['original_name'], 'sha256' => $f['sha256'], 'title' => $sub['title'],
                    'faculty_name' => $owner ? $owner['first_name'] . ' ' . $owner['last_name'] : '—', 'material_type_id' => $typeId,
                    'version_label' => 'Version ' . $f['version_no'] . ($f['file_role'] === 'main' ? '' : ' (supporting file)'), 'reference_no' => $sub['reference_no'],
                    'submission_id' => (int) $sub['id'], 'revision_id' => (int) $f['revision_id'], 'file_id' => (int) $f['id'], 'upload_id' => null,
                    'label' => $f['original_name'] . ' (v' . $f['version_no'] . ')'];
        }
        if ($source === 'upload') {
            $up = self::storeAnalyzerUpload($user, $upload, (string) ($in['title'] ?? ''));
            $typeId = (int) ($in['material_type_id'] ?? 0);
            if (!$typeId) throw new AIException('Select the material type so the right BISU template can be used.', 422);
            return ['path' => $up['path'], 'ext' => $up['ext'], 'original_name' => $up['original_name'], 'sha256' => $up['sha256'], 'title' => $up['title'],
                    'faculty_name' => $user['first_name'] . ' ' . $user['last_name'], 'material_type_id' => $typeId,
                    'version_label' => 'Not submitted (uploaded for analysis)', 'reference_no' => null,
                    'submission_id' => null, 'revision_id' => null, 'file_id' => null, 'upload_id' => $up['id'],
                    'label' => $up['original_name'] . ' (uploaded for analysis)'];
        }
        throw new AIException('Choose a submission file or upload a PDF/DOCX file.', 422);
    }

    /** Validate (extension, size, real content type, structure) and store privately. */
    public static function storeAnalyzerUpload(array $user, ?array $upload, string $title = ''): array
    {
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new AIException('Choose a PDF or DOCX file to upload.', 422);
        if ($err = validate_upload($upload, ['pdf', 'docx'])) throw new AIException($err, 422);
        $ext = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));
        TextExtractor::validate($upload['tmp_name'], (string) $upload['name']);
        $s = TemplateService::storeUpload($upload, 'ai');
        $original = mb_substr(preg_replace('/[^\pL\pN\s._()\-]/u', '_', basename((string) $upload['name'])), 0, 255);
        $title = mb_substr(trim($title), 0, 255);
        $id = (int) db_val('INSERT INTO ai_document_uploads (user_id, title, original_name, stored_name, mime_type, file_size, sha256)
                            VALUES (:u, :t, :o, :s, :m, :z, :h) RETURNING id', ['u' => $user['id'], 't' => $title ?: null, 'o' => $original,
                            's' => $s['stored_name'], 'm' => $s['mime'], 'z' => $s['size'], 'h' => $s['sha256']]);
        log_activity('ai.document_uploaded', 'ai_upload', $id, ['file' => $original, 'size' => $s['size']]);
        return ['id' => $id, 'path' => $s['path'], 'ext' => $ext, 'original_name' => $original, 'sha256' => $s['sha256'], 'title' => $title];
    }

    private static function guessTitle(array $paras, string $file): string
    {
        foreach (array_slice($paras, 0, 6) as $p) {
            $t = trim(ltrim($p, '#- '));
            if ($t !== '' && mb_strlen($t) <= 150) return $t;
        }
        return preg_replace('/\.(pdf|docx)$/i', '', $file);
    }

    /* ======================================================= rule checks */

    private static function norm(string $s): string
    {
        $s = mb_strtolower(html_entity_decode($s, ENT_QUOTES, 'UTF-8'));
        $s = str_replace(['’', '‘', '“', '”', '–', '—'], ["'", "'", '"', '"', '-', '-'], $s);
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function normHeading(string $s): string
    {
        $s = self::norm(ltrim($s, '#- '));
        $s = preg_replace('/^(?:(?:part|unit|chapter|lesson|module|section)\s+)?[\divxlc]+(?:\.\d+)*[.):\-]?\s+/u', '', $s);
        return trim(preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $s));
    }

    /** Paragraphs that look like headings: DOCX heading styles (#) or short title-like lines. */
    public static function headingCandidates(array $paras): array
    {
        $out = [];
        foreach ($paras as $i => $p) {
            $styled = str_starts_with($p, '#');
            $t = trim(ltrim($p, '#- '));
            $words = count(preg_split('/\s+/u', $t));
            if ($styled || ($words <= 10 && mb_strlen($t) <= 90 && !preg_match('/[.,;]$/u', $t) && preg_match('/^[\p{Lu}\d]/u', $t))) {
                $out[] = ['index' => $i, 'text' => $t, 'norm' => self::normHeading($t), 'full' => trim(preg_replace('/[^\p{L}\p{N} ]+/u', ' ', self::norm($t))), 'styled' => $styled];
            }
        }
        return $out;
    }

    private static function matchHeading(array $keywords, array $headings): ?array
    {
        $keys = array_values(array_filter(array_map(fn($kw) => self::normHeading($kw), $keywords), fn($k) => $k !== ''));
        // 1. exact heading text (with or without a "Lesson 1.1" style prefix)
        foreach ($keys as $k) {
            foreach ($headings as $h) {
                if ($h['norm'] === $k || ($h['full'] ?? '') === $k) return $h;
            }
        }
        // 2. the keyword as whole words inside a short heading, e.g. "Lesson 1.1 What is a Database" for "Lesson"
        foreach ($keys as $k) {
            $re = '/(^|\s)' . preg_quote($k, '/') . '(\s|$)/u';
            foreach ($headings as $h) {
                foreach (array_unique([$h['norm'], $h['full'] ?? $h['norm']]) as $text) {
                    if (preg_match($re, $text) && mb_strlen($text) <= mb_strlen($k) + 45) return $h;
                }
            }
        }
        return null;
    }

    /** Skeleton of a finding. status null = needs the AI (or falls back later). */
    private static function finding(array $r, ?string $status, string $actual, string $explanation = '', string $suggestion = '', ?string $location = null, string $method = 'rule'): array
    {
        return ['status' => $status, 'actual' => $actual, 'explanation' => $explanation, 'suggestion' => $suggestion, 'location' => $location, 'method' => $method, 'evidence' => null];
    }

    public static function ruleCheck(array $r, array $prof, array $paras, array $headings): array
    {
        $p = $r['params'];
        $isPdf = ($prof['format'] ?? '') === 'pdf';
        $pct = fn($v) => round($v * 100) . '%';
        $dist = fn(?array $d, callable $label = null) => $d ? implode(', ', array_map(fn($k, $v) => ($label ? $label($k) : $k) . ' ' . round($v * 100) . '%', array_keys($d['all']), $d['all'])) : 'not measurable';
        $unable = fn(string $why, string $actual = 'Not measurable from this file') => self::finding($r, 'unable_to_verify', $actual, $why, 'Check this item manually against the template.', null, 'rule');
        if (!empty($prof['error']) && $r['category'] === 'formatting') return $unable($prof['error']);

        switch ($r['check_type']) {
            case 'section_present':
                $h = self::matchHeading($p['keywords'] ?? [], $headings);
                if ($h) {
                    $loc = 'P' . ($h['index'] + 1);
                    $n = count($paras);
                    $pos = $p['position'] ?? null;
                    if ($pos === 'start' && $h['index'] > max(3, $n * 0.3)) {
                        return self::finding($r, 'needs_improvement', "Heading “{$h['text']}” found at $loc, but not near the beginning.", 'The template expects this section near the start of the material.', 'Move this section closer to the beginning, as in the template.', $loc);
                    }
                    if ($pos === 'end' && $h['index'] < $n * 0.6) {
                        return self::finding($r, 'needs_improvement', "Heading “{$h['text']}” found at $loc, but not near the end.", 'The template expects this section near the end of the material.', 'Move this section toward the end, as in the template.', $loc);
                    }
                    return self::finding($r, 'passed', "Heading “{$h['text']}” found at $loc.", 'A heading matching the required section was found.', '', $loc);
                }
                // Not found as a heading: note whether the words occur in the text, then let the AI look for it
                $mention = null;
                foreach ($p['keywords'] ?? [] as $kw) {
                    foreach ($paras as $i => $para) {
                        if (preg_match('/\b' . preg_quote(self::norm($kw), '/') . '\b/u', self::norm($para))) { $mention = ['P' . ($i + 1), $kw]; break 2; }
                    }
                }
                $f = self::finding($r, null, $mention ? "No heading named “" . implode('” or “', $p['keywords']) . "”; the words “{$mention[1]}” appear in the text at {$mention[0]}."
                    : 'No heading or text matching “' . implode('” or “', $p['keywords'] ?? []) . '” was found.', '', '', $mention[0] ?? null);
                $f['fallback'] = $mention ? 'needs_improvement' : 'missing';
                return $f;

            case 'section_order':
                $found = [];
                $notFound = [];
                foreach ($p['sections'] ?? [] as $grp) {
                    $h = self::matchHeading(explode('|', $grp), $headings);
                    if ($h) $found[] = ['name' => explode('|', $grp)[0], 'index' => $h['index']];
                    else $notFound[] = explode('|', $grp)[0];
                }
                if (count($found) < 2) return $unable('Fewer than two of the listed sections were found as headings, so their order cannot be checked.', 'Found: ' . (implode(', ', array_column($found, 'name')) ?: 'none'));
                $actual = $found;
                usort($actual, fn($a, $b) => $a['index'] <=> $b['index']);
                $ok = array_column($actual, 'name') === array_column($found, 'name');
                $text = 'Order in the document: ' . implode(' → ', array_map(fn($x) => $x['name'] . ' (P' . ($x['index'] + 1) . ')', $actual)) . ($notFound ? '. Not found: ' . implode(', ', $notFound) . '.' : '.');
                return $ok
                    ? self::finding($r, 'passed', $text, 'The sections that were found appear in the required order.' . ($notFound ? ' Missing sections are reported separately.' : ''))
                    : self::finding($r, 'needs_improvement', $text, 'Some sections appear in a different order from the template.', 'Reorder the sections to follow: ' . implode(' → ', array_map(fn($g) => explode('|', $g)[0], $p['sections'])) . '.');

            case 'font_family':
                $d = $prof['body_font'] ?? null;
                if (!$d) return $unable('The body font could not be measured from this file.');
                $want = self::fontKey($p['font'] ?? '');
                $share = 0;
                foreach ($d['all'] as $font => $s) if (self::fontKey($font) === $want) $share += $s;
                $actual = 'Body text fonts: ' . $dist($d) . ($isPdf ? ' (embedded PDF fonts)' : '');
                if ($share >= ($p['min_share'] ?? 0.8)) return self::finding($r, 'passed', $actual, $pct($share) . " of the body text uses {$p['font']}.");
                $note = $isPdf && $share === 0 && preg_match('/liberation|carlito|dejavu|caladea/i', implode(' ', array_keys($d['all']))) ? ' The PDF may have been made on a computer without that font, which substitutes a look-alike; export the PDF from a computer that has the font, or upload the DOCX.' : '';
                return self::finding($r, 'needs_improvement', $actual, "Only " . $pct($share) . " of the body text uses {$p['font']}; at least " . $pct($p['min_share'] ?? 0.8) . ' is expected.' . $note, "Change the body text font to {$p['font']} (Normal style).");

            case 'font_size':
                $d = $prof['body_size'] ?? null;
                if (!$d) return $unable('Font sizes could not be measured from this file.');
                $share = 0;
                foreach ($d['all'] as $sz => $s) if (abs((float) $sz - (float) $p['size']) <= (float) ($p['tolerance'] ?? 0.5)) $share += $s;
                $actual = 'Body text sizes: ' . $dist($d, fn($k) => $k . ' pt') . ($isPdf ? ' (estimated from the PDF)' : '');
                if ($share >= ($p['min_share'] ?? 0.8)) return self::finding($r, 'passed', $actual, $pct($share) . " of the body text is {$p['size']} pt" . ($isPdf ? ' (measured from PDF text operators).' : '.'));
                if ($isPdf && ((float) $d['dominant'] < 6 || (float) $d['dominant'] > 30)) return $unable('Font sizes in this PDF could not be measured reliably.', $actual);
                return self::finding($r, 'needs_improvement', $actual, 'Only ' . $pct($share) . " of the body text is {$p['size']} pt.", "Set the body text (Normal style) to {$p['size']} pt.");

            case 'line_spacing':
                if ($isPdf) return $unable('Line spacing settings are not stored in a PDF. Upload the DOCX to verify it.');
                $d = $prof['line_spacing'] ?? null;
                if (!$d) return $unable('No body paragraphs long enough to measure line spacing were found.');
                $share = 0;
                foreach ($d['all'] as $k => $s) if (str_starts_with($k, 'multiple:') && abs((float) substr($k, 9) - (float) $p['value']) <= (float) ($p['tolerance'] ?? 0.05)) $share += $s;
                $actual = 'Body paragraphs: ' . $dist($d, [DocumentInspector::class, 'spacingLabel']);
                return $share >= ($p['min_share'] ?? 0.7)
                    ? self::finding($r, 'passed', $actual, $pct($share) . " of body text uses {$p['value']} line spacing.")
                    : self::finding($r, 'needs_improvement', $actual, 'Only ' . $pct($share) . " of body text uses {$p['value']} line spacing.", "Select the body text and set Line spacing to {$p['value']} (Paragraph › Line spacing).");

            case 'margins':
                $tol = (float) ($p['tolerance'] ?? 0.05);
                if ($isPdf) {
                    $m = $prof['text_margins'] ?? null;
                    if (!$m) return $unable('Margin settings are not stored in a PDF. Upload the DOCX to verify them.');
                    $actual = "Closest text to the edges (estimate): left {$m['left']} in, right {$m['right']} in, top {$m['top']} in, bottom {$m['bottom']} in.";
                    $bad = array_filter(['left', 'right'], fn($k) => $m[$k] + 0.15 < (float) $p[$k]);
                    return $bad
                        ? self::finding($r, 'needs_improvement', $actual, 'Text reaches into the ' . implode(' and ', $bad) . ' margin, so the margins are smaller than required.', "Set the margins to top {$p['top']} in, bottom {$p['bottom']} in, left {$p['left']} in, right {$p['right']} in.")
                        : $unable('A PDF does not store margin settings. No text intrudes into the required side margins, but the exact settings can only be verified in the DOCX.', $actual);
                }
                $secs = array_filter($prof['sections'] ?? [], fn($s) => $s['margins']);
                if (!$secs) return $unable('No page margin settings were found in the file.');
                $bad = [];
                foreach ($secs as $i => $s) foreach (['top', 'bottom', 'left', 'right'] as $k) if (abs($s['margins'][$k] - (float) $p[$k]) > $tol) $bad[] = "$k {$s['margins'][$k]} in" . (count($secs) > 1 ? ' (section ' . ($i + 1) . ')' : '');
                $m = reset($secs)['margins'];
                $actual = "Top {$m['top']} in, bottom {$m['bottom']} in, left {$m['left']} in, right {$m['right']} in" . (count($secs) > 1 ? ' (first of ' . count($secs) . ' sections)' : '') . '.';
                return !$bad
                    ? self::finding($r, 'passed', $actual, 'All page margins match the template.')
                    : self::finding($r, 'needs_improvement', $actual, 'These margins differ from the template: ' . implode(', ', array_unique($bad)) . '.', "Set Layout › Margins › Custom margins to top {$p['top']} in, bottom {$p['bottom']} in, left {$p['left']} in, right {$p['right']} in.");

            case 'alignment':
                if ($isPdf) return $unable('Paragraph alignment cannot be read reliably from a PDF. Upload the DOCX to verify it.');
                $d = $prof['alignment'] ?? null;
                if (!$d) return $unable('No body paragraphs long enough to judge alignment were found.');
                $share = $d['all'][$p['value']] ?? 0;
                $label = TemplateService::ALIGN[$p['value']] ?? $p['value'];
                $actual = 'Body paragraphs: ' . $dist($d, fn($k) => TemplateService::ALIGN[$k] ?? $k);
                return $share >= ($p['min_share'] ?? 0.7)
                    ? self::finding($r, 'passed', $actual, $pct($share) . " of body text is " . strtolower($label) . '.')
                    : self::finding($r, 'needs_improvement', $actual, 'Only ' . $pct($share) . ' of body text is ' . strtolower($label) . '.', "Set body paragraphs to " . strtolower($label) . ' alignment.');

            case 'heading_style':
                if ($isPdf) return $unable('Heading styles are not stored in a PDF. Upload the DOCX to verify them.');
                $styled = array_filter($prof['headings'] ?? [], fn($h) => $h['styled'] && $h['level'] >= 1);
                $bold = (int) ($prof['bold_headings'] ?? 0);
                if (!$styled) {
                    return $bold
                        ? self::finding($r, 'needs_improvement', "$bold section title(s) are typed as bold text without a heading style.", 'Section titles do not use Word heading styles, so they will not appear in the navigation pane or a table of contents.', 'Apply Heading 1 / Heading 2 styles to section titles (Home › Styles).')
                        : self::finding($r, 'missing', 'No section headings were found.', 'The document has no headings formatted with heading styles.', 'Add section titles and apply the Heading 1 / Heading 2 styles.');
                }
                $issues = [];
                $h1 = $prof['heading_props'][1] ?? null;
                if ($h1 && !empty($p['font']) && self::fontKey($h1['font']) !== self::fontKey($p['font'])) $issues[] = "Heading 1 font is {$h1['font']}, expected {$p['font']}";
                if ($h1 && !empty($p['size']) && abs($h1['size'] - (float) $p['size']) > 0.5) $issues[] = "Heading 1 size is {$h1['size']} pt, expected {$p['size']} pt";
                if ($h1 && !empty($p['bold']) && !$h1['bold']) $issues[] = 'Heading 1 is not bold';
                if ($bold > count($styled)) $issues[] = "$bold other section titles are bold text without a heading style";
                $actual = count($styled) . ' heading(s) use heading styles' . ($h1 ? " (Heading 1: {$h1['font']} {$h1['size']} pt" . ($h1['bold'] ? ', bold' : '') . ')' : '') . ($bold ? "; $bold bold-text title(s)" : '') . '.';
                return $issues
                    ? self::finding($r, 'needs_improvement', $actual, implode('; ', $issues) . '.', 'Apply and adjust the heading styles to match the template.')
                    : self::finding($r, 'passed', $actual, 'Section titles use heading styles' . ($h1 && (!empty($p['font']) || !empty($p['size'])) ? ' with the required formatting.' : '.'));

            case 'page_numbering':
                $pn = $prof['page_numbers'] ?? ['present' => null];
                if ($pn['present'] === null) return $unable($pn['note'] ?? 'Page numbering could not be checked.');
                if (!$pn['present']) {
                    return self::finding($r, 'missing', $isPdf ? ($pn['note'] ?? 'No page numbers detected.') : 'No page number field was found in the headers or footers.', 'The pages are not numbered.', 'Insert page numbers' . (!empty($p['location']) ? ' in the ' . $p['location'] : '') . ' (Insert › Page Number).');
                }
                $where = $pn['where'] ?? [];
                $actual = $isPdf ? ($pn['note'] ?? 'Page numbers detected.') : 'Page number field in the ' . (implode(' and ', $where) ?: 'document') . ($pn['alignment'] ?? null ? ', ' . (TemplateService::ALIGN[$pn['alignment']] ?? $pn['alignment']) . ' aligned' : '') . '.';
                if (!$isPdf && !empty($p['location']) && !in_array($p['location'], $where, true)) {
                    return self::finding($r, 'needs_improvement', $actual, "Page numbers are not in the {$p['location']}.", "Move the page numbers to the {$p['location']}.");
                }
                if (!$isPdf && !empty($p['align']) && ($pn['alignment'] ?? null) && $pn['alignment'] !== $p['align']) {
                    return self::finding($r, 'needs_improvement', $actual, 'Page numbers are aligned differently from the template.', 'Align the page numbers ' . strtolower(TemplateService::ALIGN[$p['align']]) . '.');
                }
                return self::finding($r, 'passed', $actual, 'The pages are numbered' . ($isPdf && (!empty($p['location']) || !empty($p['align'])) ? '; their exact position cannot be confirmed from a PDF.' : '.'));

            case 'paper_size':
                $s = $prof['sections'][0] ?? null;
                if (!$s || !$s['width_in']) return $unable('The page size could not be read.');
                $name = DocumentInspector::paperName($s['width_in'], $s['height_in']);
                $actual = ($name ?: 'Custom size') . " ({$s['width_in']} × {$s['height_in']} in).";
                return $name === ($p['size'] ?? null)
                    ? self::finding($r, 'passed', $actual, "The pages are {$p['size']}.")
                    : self::finding($r, 'needs_improvement', $actual, "The template requires {$p['size']} paper.", "Set Layout › Size to {$p['size']}.");

            case 'orientation':
                $s = $prof['sections'][0] ?? null;
                if (!$s || !$s['width_in']) return $unable('The page orientation could not be read.');
                return $s['orientation'] === ($p['value'] ?? 'portrait')
                    ? self::finding($r, 'passed', ucfirst($s['orientation']) . '.', 'The orientation matches the template.')
                    : self::finding($r, 'needs_improvement', ucfirst($s['orientation']) . '.', 'The template requires ' . ($p['value'] ?? 'portrait') . ' pages.', 'Change Layout › Orientation.');

            case 'ai_review':
                return self::finding($r, null, '', '', '', null, 'ai');

            case 'manual':
            default:
                return self::finding($r, 'unable_to_verify', 'Not checked automatically.', 'This requirement must be checked by a person (reviewer or IMDC staff).', 'Check this item yourself before submitting.', null, 'none');
        }
    }

    private static function fontKey(string $f): string
    {
        return strtolower(str_replace(' ', '', DocumentInspector::fontFamily(str_replace(' ', '', $f)) ?: $f));
    }

    /* ============================================================== AI */

    private static function askAi(array $items, array $rule, array $paras, string $typeName, bool $writing): array
    {
        [$fit, $truncated] = AIService::fitParagraphs($paras);
        $redactions = [];
        $send = array_map(function ($p) use (&$redactions) {
            $c = [];
            $r = AIService::redact($p, $c);
            foreach ($c as $k => $v) $redactions[$k] = ($redactions[$k] ?? 0) + $v;
            return $r;
        }, $fit);
        $ids = [];
        $lines = [];
        foreach ($items as $n => $r) {
            $rid = 'R' . ($n + 1);
            $ids[$rid] = (int) $r['id'];
            $obs = $rule[$r['id']]['actual'] ?? '';
            $lines[] = "- $rid [" . TemplateService::CATEGORIES[$r['category']] . "] {$r['name']}\n  Expected standard: {$r['expected']}"
                . (!empty($r['params']['instructions']) ? "\n  What to check: {$r['params']['instructions']}" : '')
                . ($r['check_type'] === 'section_present' ? "\n  Look for this section even if its heading uses another name. Rule check result: $obs" : '');
        }
        $system = AIService::guardrails() . "\n\nTASK: Compare an instructional material against requirements configured by the BISU Instructional Materials Development Center (IMDC). "
            . "Judge ONLY the requirements listed. Do not add requirements, institutional policies or formatting rules of your own; formatting is measured separately by software and is not your task.\n"
            . "For each requirement choose exactly one status:\n"
            . "- passed: the document clearly meets it. You MUST copy a short exact quote (10–200 characters) from the document as evidence.\n"
            . "- missing: the required part is absent.\n- needs_improvement: present but incomplete, unclear or not as expected.\n"
            . "- unable_to_verify: the text does not let you decide (for example it depends on images, layout or information not in the text).\n"
            . "Never choose passed because you cannot inspect something. Refer to paragraphs as P<n>.\n\n"
            . "JSON schema:\n{\n  \"summary\": \"3-5 sentences on how well the material follows the listed requirements\",\n"
            . "  \"findings\": [{\"id\": \"R1\", \"status\": \"passed|missing|needs_improvement|unable_to_verify\", \"actual\": \"what the document contains for this requirement\", \"evidence\": \"exact quote or empty\", \"location\": \"P12\", \"explanation\": \"why this status\", \"suggestion\": \"specific improvement, or empty when passed\"}],\n"
            . ($writing ? "  \"general_writing\": [{\"aspect\": \"grammar_spelling|clarity|readability|organization|terminology\", \"status\": \"passed|needs_improvement\", \"actual\": \"what you observed\", \"explanation\": \"...\", \"suggestion\": \"...\", \"examples\": [{\"location\": \"P4\", \"quote\": \"exact text\", \"fix\": \"corrected text\"}]}],\n" : '')
            . "  \"recommendations\": [{\"priority\": \"high|medium|low\", \"recommendation\": \"actionable step for the faculty author\"}]\n}\n"
            . "Return one finding for every requirement id." . ($writing ? ' Return one general_writing entry for each of the five aspects, with at most 3 examples each.' : '') . ' At most 8 recommendations.';
        $user = "Material type: $typeName" . ($truncated ? "\nNOTE: only the first part of the document is included." : '')
            . "\n\n<requirements>\n" . ($lines ? implode("\n", $lines) : '(none – only the general writing review is requested)') . "\n</requirements>\n\n<document>\n" . AIService::numbered($send) . "\n</document>";
        $res = AIService::generate($system, [['role' => 'user', 'content' => $user]], true, fn() => MockAI::templateComparison($items, $fit, $writing));
        $data = is_array($res['data']) ? $res['data'] : [];

        $out = ['summary' => $data['summary'] ?? '', 'findings' => [], 'general' => [], 'recommendations' => []];
        foreach (AIService::list($data['findings'] ?? [], 100) as $f) {
            $rid = strtoupper(trim((string) ($f['id'] ?? '')));
            if (!isset($ids[$rid])) continue;                                  // unknown / invented requirement
            $out['findings'][$ids[$rid]] = $f;
        }
        if ($writing) {
            $docText = self::norm(implode("\n", $fit));
            $seen = [];
            foreach (AIService::list($data['general_writing'] ?? [], 10) as $g) {
                $aspect = (string) ($g['aspect'] ?? '');
                if (!isset(self::WRITING_ASPECTS[$aspect]) || isset($seen[$aspect])) continue;
                $seen[$aspect] = true;
                $examples = [];
                foreach (AIService::list($g['examples'] ?? [], 3) as $ex) {
                    $q = AIService::str($ex['quote'] ?? '', 300);
                    if (mb_strlen($q) < 3 || !str_contains($docText, self::norm($q))) continue;   // only real quotes
                    $examples[] = trim(($ex['location'] ?? '') . ': “' . $q . '”' . (!empty($ex['fix']) ? ' → “' . AIService::str($ex['fix'], 300) . '”' : ''));
                }
                $status = ($g['status'] ?? '') === 'passed' ? 'passed' : 'needs_improvement';
                $out['general'][] = ['requirement_id' => null, 'category' => 'writing', 'name' => self::WRITING_ASPECTS[$aspect] . ' (general check)',
                    'expected' => 'General writing quality (not a BISU template requirement)', 'actual' => AIService::str($g['actual'] ?? '', 1500) ?: null,
                    'status' => $status, 'explanation' => AIService::str($g['explanation'] ?? '', 2000) ?: null, 'suggestion' => AIService::str($g['suggestion'] ?? '', 2000) ?: null,
                    'evidence' => $examples ? implode("\n", $examples) : null, 'location' => null, 'method' => 'ai', 'is_template' => false, 'is_required' => false];
            }
        }
        foreach (AIService::list($data['recommendations'] ?? [], 8) as $rec) {
            $t = AIService::str(is_array($rec) ? ($rec['recommendation'] ?? '') : $rec, 600);
            if ($t !== '') $out['recommendations'][] = ['priority' => AIService::severity(is_array($rec) ? ($rec['priority'] ?? 'medium') : 'medium'), 'text' => $t];
        }
        $sent = ['chars' => mb_strlen(implode("\n", $send)), 'truncated' => $truncated, 'redactions' => $redactions];
        return [$out, $res, $sent];
    }

    /** Combine the rule result and the AI verdict into the final finding. */
    private static function merge(array $r, array $rule, ?array $ai, string $docText, bool $aiRan): array
    {
        $base = ['requirement_id' => (int) $r['id'], 'category' => $r['category'], 'name' => $r['name'], 'expected' => $r['expected'],
                 'is_template' => true, 'is_required' => (bool) $r['is_required']];
        if ($rule['status'] !== null) {
            return $base + ['status' => $rule['status'], 'actual' => $rule['actual'], 'explanation' => $rule['explanation'] ?: null,
                            'suggestion' => $rule['suggestion'] ?: null, 'location' => $rule['location'], 'method' => $rule['method'], 'evidence' => $rule['evidence'] ?? null];
        }
        $fallback = function (string $why) use ($base, $rule, $r) {
            if ($r['check_type'] === 'section_present') {
                $st = $rule['fallback'] ?? 'unable_to_verify';
                return $base + ['status' => $st, 'actual' => $rule['actual'],
                    'explanation' => ($st === 'missing' ? 'No matching heading or text was found.' : 'The topic is mentioned, but there is no clearly labelled section.') . ' ' . $why,
                    'suggestion' => 'Add a section titled “' . ($r['params']['keywords'][0] ?? $r['name']) . '”, as in the template.', 'location' => $rule['location'], 'method' => 'rule', 'evidence' => null];
            }
            return $base + ['status' => 'unable_to_verify', 'actual' => 'Not assessed.', 'explanation' => $why, 'suggestion' => 'Check this item manually against the template.', 'location' => null, 'method' => 'none', 'evidence' => null];
        };
        if (!$aiRan) return $fallback('An AI review is needed to judge this requirement and was not available.');
        if (!$ai) return $fallback('The AI did not return an assessment for this requirement.');

        $status = (string) ($ai['status'] ?? '');
        if (!isset(self::STATUSES[$status])) $status = 'unable_to_verify';
        $evidence = AIService::str($ai['evidence'] ?? '', 400);
        $verified = $evidence !== '' && mb_strlen($evidence) >= 8 && str_contains($docText, self::norm($evidence));
        $explanation = AIService::str($ai['explanation'] ?? '', 2000);
        if ($status === 'passed' && !$verified && $r['category'] !== 'writing') {
            $status = 'unable_to_verify';
            $explanation = 'The AI reported this as met, but the evidence it quoted could not be found in the document, so it is not counted as passed. ' . $explanation;
        }
        $method = $r['check_type'] === 'section_present' ? 'rule+ai' : 'ai';
        $actual = AIService::str($ai['actual'] ?? '', 1500);
        if ($r['check_type'] === 'section_present') $actual = trim($rule['actual'] . ' AI review: ' . $actual);
        return $base + ['status' => $status, 'actual' => $actual ?: null, 'explanation' => $explanation ?: null,
            'suggestion' => $status === 'passed' ? (AIService::str($ai['suggestion'] ?? '', 2000) ?: null) : (AIService::str($ai['suggestion'] ?? '', 2000) ?: 'Revise this part to meet the expected standard.'),
            'location' => AIService::str($ai['location'] ?? '', 120) ?: $rule['location'], 'method' => $method, 'evidence' => $verified ? $evidence : null];
    }

    private static function overall(array $c, int $requiredOpen): array
    {
        $total = array_sum($c);
        if ($c['missing'] > 0) return ['tone' => 'danger', 'label' => 'Missing requirements found', 'text' => "{$c['passed']} of $total requirements passed; {$c['missing']} missing and {$c['needs_improvement']} need improvement."];
        if ($c['needs_improvement'] > 0) return ['tone' => 'warning', 'label' => 'Needs improvement', 'text' => "{$c['passed']} of $total requirements passed; {$c['needs_improvement']} need improvement."];
        if ($c['unable_to_verify'] > 0) return ['tone' => 'info', 'label' => 'No problems found in checked items', 'text' => "{$c['passed']} of $total requirements passed; {$c['unable_to_verify']} could not be verified automatically and need a manual check."];
        return ['tone' => 'success', 'label' => 'All checked requirements passed', 'text' => "All $total requirements passed the automated checks."];
    }

    private static function recommendations(array $final, array $ai): array
    {
        $out = [];
        foreach ($final as $f) {
            if (in_array($f['status'], ['missing', 'needs_improvement'], true) && $f['suggestion']) {
                $out[] = ['priority' => $f['status'] === 'missing' && $f['is_required'] ? 'high' : 'medium', 'text' => $f['name'] . ': ' . $f['suggestion'], 'source' => 'requirement'];
            }
        }
        foreach ($ai as $a) $out[] = $a + ['source' => 'ai'];
        usort($out, fn($a, $b) => (['high' => 0, 'medium' => 1, 'low' => 2][$a['priority']] ?? 1) <=> (['high' => 0, 'medium' => 1, 'low' => 2][$b['priority']] ?? 1));
        return array_slice($out, 0, 20);
    }

    private static function profileSummary(array $p): array
    {
        $s = $p['sections'][0] ?? null;
        return array_filter([
            'format' => strtoupper($p['format'] ?? ''), 'pages' => $p['pages'] ?? null, 'words' => $p['words'] ?? null,
            'paper' => $s ? (DocumentInspector::paperName($s['width_in'], $s['height_in']) ?: 'Custom') . " ({$s['width_in']} × {$s['height_in']} in, {$s['orientation']})" : null,
            'margins' => $s && $s['margins'] ? "Top {$s['margins']['top']}, bottom {$s['margins']['bottom']}, left {$s['margins']['left']}, right {$s['margins']['right']} in" : null,
            'font' => $p['body_font']['dominant'] ?? null, 'size' => isset($p['body_size']['dominant']) ? $p['body_size']['dominant'] . ' pt' : null,
            'spacing' => isset($p['line_spacing']['dominant']) ? DocumentInspector::spacingLabel($p['line_spacing']['dominant']) : null,
            'alignment' => isset($p['alignment']['dominant']) ? (TemplateService::ALIGN[$p['alignment']['dominant']] ?? null) : null,
            'headings' => isset($p['headings']) && ($p['format'] ?? '') === 'docx' ? count($p['headings']) : null,
            'tables' => $p['tables'] ?? null, 'images' => $p['images'] ?? null,
            'page_numbers' => isset($p['page_numbers']['present']) ? ($p['page_numbers']['present'] ? 'Yes' : 'Not found') : null,
        ], fn($v) => $v !== null && $v !== '');
    }

    /* ============================================================ reading */

    /** Owner, administrators, and – for reports on a submission – IMDC staff and assigned reviewers. */
    public static function load(string $publicId, array $user): array
    {
        if (!preg_match('/^[0-9a-f\-]{36}$/i', $publicId)) throw new AIException('Report not found.', 404);
        $a = db_one("SELECT a.*, u.first_name || ' ' || u.last_name AS requested_by FROM ai_analysis_results a JOIN users u ON u.id = a.user_id
                      WHERE a.public_id = CAST(:p AS uuid) AND a.analysis_type = 'template_comparison'", ['p' => $publicId]);
        if (!$a || !self::canView($a, $user)) throw new AIException('Report not found.', 404);
        $a['result'] = json_decode($a['result'] ?: '{}', true) ?: [];
        $a['request_meta'] = json_decode($a['request_meta'] ?: '{}', true) ?: [];
        $a['findings'] = db_all('SELECT * FROM ai_requirement_findings WHERE analysis_id = :a ORDER BY sort_order, id', ['a' => $a['id']]);
        $a['version'] = $a['template_version_id'] ? TemplateService::version((int) $a['template_version_id']) : null;
        return $a;
    }

    public static function canView(array $a, array $user): bool
    {
        if ((int) $a['user_id'] === (int) $user['id'] || $user['role'] === 'admin') return true;
        if (!$a['submission_id']) return false;                       // private uploads stay private
        if ($user['role'] === 'staff') return true;
        if ($user['role'] === 'reviewer') return is_assigned_reviewer((int) $a['submission_id'], (int) $user['id']);
        if ($user['role'] === 'faculty') return (int) db_val('SELECT m.faculty_id FROM submissions s JOIN instructional_materials m ON m.id = s.material_id WHERE s.id = :s', ['s' => $a['submission_id']]) === (int) $user['id'];
        return false;
    }

    /** Reports the user can open, newest first. */
    public static function history(array $user, ?int $submissionId = null, int $limit = 10): array
    {
        $where = $submissionId ? 'a.submission_id = :s' : 'a.user_id = :u';
        $params = $submissionId ? ['s' => $submissionId] : ['u' => $user['id']];
        $rows = db_all("SELECT a.*, v.version_label, t.name AS template_name, t.is_demo FROM ai_analysis_results a
                          LEFT JOIN bisu_template_versions v ON v.id = a.template_version_id LEFT JOIN bisu_templates t ON t.id = v.template_id
                         WHERE a.analysis_type = 'template_comparison' AND $where ORDER BY a.created_at DESC LIMIT $limit", $params);
        return array_values(array_filter($rows, fn($a) => self::canView($a, $user)));
    }
}
