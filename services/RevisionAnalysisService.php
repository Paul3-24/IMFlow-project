<?php
/**
 * AI Revision Assistant: compares two versions of a material (or a faculty
 * member's unsaved draft against the last version), summarizes significant
 * changes and checks whether each reviewer comment appears to be addressed.
 *
 * The comment list is built by IMFlow from the database and numbered C1..Cn;
 * the AI may only refer to those numbers, so it cannot invent feedback. The
 * reviewer (or IMDC) must mark every assessment as verified or disputed.
 */
class RevisionAnalysisService
{
    /** Who may run / view comparisons for this submission */
    public static function canAccess(array $sub, array $user): bool
    {
        return DocumentAnalysisService::canUseSubmission($sub, $user);
    }

    /** Reviewers verify; IMDC staff and administrators may too. Faculty may not verify their own revision. */
    public static function canVerify(array $sub, array $user): bool
    {
        if (in_array($user['role'], ['admin', 'staff'], true)) return true;
        return $user['role'] === 'reviewer' && is_assigned_reviewer((int) $sub['id'], (int) $user['id']);
    }

    private static function mainText(int $revisionId): array
    {
        $f = db_one("SELECT * FROM submission_files WHERE revision_id = :r AND file_role = 'main' ORDER BY id LIMIT 1", ['r' => $revisionId]);
        if (!$f) throw new AIException('A version has no main file.', 422);
        try {
            $path = stored_file_path($f);
        } catch (RuntimeException $e) {
            throw new AIException('A file is missing from storage.', 404);
        }
        return TextExtractor::extract($path, $f['original_name'])['paragraphs'];
    }

    /** Reviewer feedback given on a version, as numbered comments. */
    public static function commentsFor(int $revisionId): array
    {
        $out = [];
        $n = 0;
        $reviews = db_all("SELECT id, summary, recommendations FROM reviews WHERE revision_id = :r AND status = 'submitted' ORDER BY submitted_at, id", ['r' => $revisionId]);
        foreach ($reviews as $ri => $r) {
            $who = 'Reviewer ' . chr(65 + $ri);
            foreach (preg_split('/\n+/', (string) $r['recommendations']) as $line) {
                $line = trim(preg_replace('/^\s*([\-*•]|\d+[.)])\s*/u', '', $line));
                if (mb_strlen($line) >= 8) $out[] = ['id' => 'C' . (++$n), 'source' => "$who · recommended revision", 'text' => $line];
            }
            foreach (db_all('SELECT rs.remarks, c.name FROM review_scores rs JOIN evaluation_criteria c ON c.id = rs.criterion_id WHERE rs.review_id = :r AND rs.remarks IS NOT NULL ORDER BY c.sort_order', ['r' => $r['id']]) as $s) {
                if (mb_strlen(trim($s['remarks'])) >= 8) $out[] = ['id' => 'C' . (++$n), 'source' => "$who · {$s['name']}", 'text' => trim($s['remarks'])];
            }
            if (!$r['recommendations'] && mb_strlen(trim((string) $r['summary'])) >= 8) {
                $out[] = ['id' => 'C' . (++$n), 'source' => "$who · overall evaluation", 'text' => trim($r['summary'])];
            }
        }
        foreach (db_all('SELECT comment FROM review_comments WHERE revision_id = :r AND review_id IS NULL ORDER BY created_at', ['r' => $revisionId]) as $c) {
            if (mb_strlen(trim($c['comment'])) >= 8) $out[] = ['id' => 'C' . (++$n), 'source' => 'Discussion comment', 'text' => trim($c['comment'])];
        }
        return array_slice($out, 0, 60);
    }

    /**
     * Run a comparison. $in: submission_id, from (version_no), to (version_no) or source=upload with a draft file.
     */
    public static function compare(array $user, array $in, ?array $upload): int
    {
        AIService::assertFeature('revision', $user);
        $sub = load_submission((int) ($in['submission_id'] ?? 0));
        if (!$sub || !self::canAccess($sub, $user)) throw new AIException('Submission not found.', 404);
        $versions = array_column(db_all('SELECT * FROM revisions WHERE submission_id = :s ORDER BY version_no', ['s' => $sub['id']]), null, 'version_no');
        $draft = ($in['source'] ?? '') === 'upload';
        if ($draft && (int) $sub['faculty_id'] !== (int) $user['id']) throw new AIException('Only the author can check a draft revision.', 403);
        $fromNo = (int) ($in['from'] ?? 0);
        $toNo = $draft ? null : (int) ($in['to'] ?? 0);
        if (!isset($versions[$fromNo])) throw new AIException('Choose the earlier version.', 422);
        if (!$draft && (!isset($versions[$toNo]) || $toNo <= $fromNo)) throw new AIException('Choose a later version to compare with.', 422);

        AIService::assertContentAllowed(!empty($in['confirm']));
        AIService::checkRateLimit((int) $user['id']);

        $a = self::mainText((int) $versions[$fromNo]['id']);
        if ($draft) {
            $src = DocumentAnalysisService::resolveSource($user, ['source' => 'upload'], $upload, false);
            $b = $src['paragraphs'];
            $draftLabel = $src['label'];
            $notes = AIService::str($in['notes'] ?? '', 3000);
        } else {
            $b = self::mainText((int) $versions[$toNo]['id']);
            $draftLabel = null;
            $notes = (string) ($versions[$toNo]['change_notes'] ?? '');
        }
        $diff = diff_lines($a, $b);
        $added = array_values(array_map(fn($d) => $d['text'], array_filter($diff, fn($d) => $d['op'] === '+')));
        $removed = array_values(array_map(fn($d) => $d['text'], array_filter($diff, fn($d) => $d['op'] === '-')));
        $comments = self::commentsFor((int) $versions[$fromNo]['id']);

        $id = (int) db_val('INSERT INTO ai_revision_comparisons (submission_id, from_revision_id, to_revision_id, draft_label, requested_by, provider, model,
                                   paragraphs_added, paragraphs_removed) VALUES (:s, :f, :t, :dl, :u, :p, :m, :pa, :pr) RETURNING id', [
            's' => $sub['id'], 'f' => $versions[$fromNo]['id'], 't' => $draft ? null : $versions[$toNo]['id'], 'dl' => $draftLabel,
            'u' => $user['id'], 'p' => AIService::provider(), 'm' => AIService::model(), 'pa' => count($added), 'pr' => count($removed)]);
        log_activity('ai.revision_comparison', 'submission', (int) $sub['id'], ['comparison_id' => $id]);

        try {
            if (!$added && !$removed) {
                throw new AIException('The two versions have the same text, so there is nothing to compare.', 422);
            }
            // Build a compact change list with a little context, within the character budget
            $budget = max(4000, (int) setting('ai_max_input_chars', 60000) - 6000);
            $lines = [];
            $used = 0;
            $truncated = false;
            foreach ($diff as $i => $d) {
                $near = ($diff[$i - 1]['op'] ?? ' ') !== ' ' || ($diff[$i + 1]['op'] ?? ' ') !== ' ';
                if ($d['op'] === ' ' && !$near) continue;
                $line = ($d['op'] === '+' ? '+ ' : ($d['op'] === '-' ? '- ' : '  ')) . AIService::redact(mb_strimwidth($d['text'], 0, 1500, '…'));
                if ($used + mb_strlen($line) > $budget) { $truncated = true; break; }
                $lines[] = $line;
                $used += mb_strlen($line);
            }
            $commentText = $comments ? implode("\n", array_map(fn($c) => "{$c['id']} ({$c['source']}): " . AIService::redact($c['text']), $comments)) : '(no reviewer comments were recorded on the earlier version)';
            $system = AIService::guardrails() . "\n\nTASK: Help a reviewer check a revised instructional material. You get the reviewer comments on the earlier version (C1, C2, ...), the author's change notes, and a paragraph diff (lines starting with + were added, - were removed, two spaces = unchanged context). Summarize significant changes, judge for EACH comment whether the revision appears to address it, quote evidence from the diff, and list concerns that look unresolved. Only use the comment ids given. When the diff does not show enough, use status \"unclear\". The reviewer will verify everything you say.\n\n"
                . "JSON schema:\n{\n  \"summary\": \"3-5 sentences\",\n  \"significant_changes\": [{\"type\": \"added|removed|modified|reorganized\", \"description\": \"...\", \"location\": \"...\"}],\n"
                . "  \"comment_checks\": [{\"comment_id\": \"C1\", \"status\": \"addressed|partially_addressed|not_addressed|unclear\", \"evidence\": \"short quote or explanation\", \"note\": \"...\"}],\n"
                . "  \"unresolved_concerns\": [{\"concern\": \"...\", \"related_comment\": \"C2 or null\", \"severity\": \"low|medium|high\"}],\n  \"revision_summary\": \"a short revision summary the reviewer could adapt\"\n}";
            $msg = "Material: \"{$sub['title']}\" ({$sub['material_type']}, {$sub['course_code']}). Comparing v$fromNo with " . ($draft ? 'an unsaved draft revision' : "v$toNo") . ".\n\n"
                . "<reviewer_comments>\n$commentText\n</reviewer_comments>\n\n<change_notes>\n" . ($notes !== '' ? AIService::redact($notes) : '(none)') . "\n</change_notes>\n\n"
                . "<diff>\n" . implode("\n", $lines) . ($truncated ? "\n[diff truncated]" : '') . "\n</diff>";
            $res = AIService::generate($system, [['role' => 'user', 'content' => $msg]], true, fn() => MockAI::revision($comments, $added, $removed, $notes));
            $d = $res['data'] ?? [];

            $byId = array_column($comments, null, 'id');
            $checks = [];
            foreach (AIService::list($d['comment_checks'] ?? [], 80) as $c) {
                $cid = strtoupper(trim((string) ($c['comment_id'] ?? '')));
                if (!isset($byId[$cid]) || isset($checks[$cid])) continue;   // drop ids IMFlow did not supply
                $st = in_array($c['status'] ?? '', ['addressed', 'partially_addressed', 'not_addressed', 'unclear'], true) ? $c['status'] : 'unclear';
                $checks[$cid] = ['comment_id' => $cid, 'source' => $byId[$cid]['source'], 'comment' => $byId[$cid]['text'], 'status' => $st,
                                 'evidence' => AIService::str($c['evidence'] ?? '', 800), 'note' => AIService::str($c['note'] ?? '', 800)];
            }
            foreach ($comments as $c) {   // every real comment gets a row, even if the AI skipped it
                if (!isset($checks[$c['id']])) $checks[$c['id']] = ['comment_id' => $c['id'], 'source' => $c['source'], 'comment' => $c['text'], 'status' => 'unclear', 'evidence' => '', 'note' => 'The AI did not assess this comment.'];
            }
            $result = [
                'summary' => AIService::str($d['summary'] ?? '', 3000),
                'significant_changes' => array_map(fn($x) => ['type' => AIService::str($x['type'] ?? 'modified', 20), 'description' => AIService::str($x['description'] ?? $x, 800), 'location' => AIService::str($x['location'] ?? '', 100)], AIService::list($d['significant_changes'] ?? [], 25)),
                'comment_checks' => array_values($checks),
                'unresolved_concerns' => array_map(fn($x) => ['concern' => AIService::str($x['concern'] ?? $x, 800), 'related_comment' => isset($byId[strtoupper((string) ($x['related_comment'] ?? ''))]) ? strtoupper($x['related_comment']) : null, 'severity' => AIService::severity($x['severity'] ?? 'medium')], AIService::list($d['unresolved_concerns'] ?? [], 20)),
                'revision_summary' => AIService::str($d['revision_summary'] ?? '', 3000),
                'counts' => ['added' => count($added), 'removed' => count($removed), 'comments' => count($comments)],
                'diff_truncated' => $truncated,
                'change_notes' => $notes,
            ];
            db_exec("UPDATE ai_revision_comparisons SET status = 'completed', summary = :s, result = CAST(:r AS jsonb), input_tokens = :i, output_tokens = :o, duration_ms = :d WHERE id = :id", [
                's' => $result['summary'], 'r' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'i' => $res['input_tokens'], 'o' => $res['output_tokens'], 'd' => $res['duration_ms'], 'id' => $id]);
            return $id;
        } catch (Throwable $e) {
            db_exec("UPDATE ai_revision_comparisons SET status = 'failed', error_message = :e WHERE id = :id", ['e' => mb_substr(AIService::userError($e), 0, 1000), 'id' => $id]);
            throw $e instanceof AIException ? $e : new AIException(AIService::userError($e), 500, $e);
        }
    }

    public static function load(int $id, array $user): array
    {
        $c = db_one('SELECT c.*, vf.version_no AS from_no, vt.version_no AS to_no, u.first_name, u.last_name, vb.first_name AS v_first, vb.last_name AS v_last
                       FROM ai_revision_comparisons c JOIN revisions vf ON vf.id = c.from_revision_id LEFT JOIN revisions vt ON vt.id = c.to_revision_id
                       JOIN users u ON u.id = c.requested_by LEFT JOIN users vb ON vb.id = c.verified_by WHERE c.id = :id', ['id' => $id]);
        if (!$c) throw new AIException('Comparison not found.', 404);
        $sub = load_submission((int) $c['submission_id']);
        // Draft checks are private to the author; saved-version comparisons are shared with people working on the submission
        $ok = $c['to_revision_id'] === null ? (int) $c['requested_by'] === (int) $user['id'] : ($sub && self::canAccess($sub, $user));
        if (!$ok) throw new AIException('Comparison not found.', 404);
        $c['result'] = json_decode($c['result'] ?: '{}', true) ?: [];
        $c['submission'] = $sub;
        return $c;
    }

    public static function verify(int $id, string $status, string $notes, array $user): void
    {
        $c = self::load($id, $user);
        if (!self::canVerify($c['submission'], $user)) throw new AIException('Only a reviewer or IMDC can verify revision assessments.', 403);
        if ($c['status'] !== 'completed' || $c['to_revision_id'] === null) throw new AIException('This comparison cannot be verified.', 422);
        if (!in_array($status, ['verified', 'disputed', 'unverified'], true)) throw new AIException('Unknown verification status.', 422);
        if ($status === 'disputed' && mb_strlen(trim($notes)) < 5) throw new AIException('Say what is wrong with the AI assessment.', 422);
        db_exec('UPDATE ai_revision_comparisons SET verification_status = :s, verifier_notes = :n, verified_by = :u,
                        verified_at = CASE WHEN :s2 = \'unverified\' THEN NULL ELSE now() END WHERE id = :id',
            ['s' => $status, 's2' => $status, 'n' => trim($notes) ?: null, 'u' => $status === 'unverified' ? null : $user['id'], 'id' => $id]);
        log_activity('ai.revision_' . $status, 'submission', (int) $c['submission_id'], ['comparison_id' => $id]);
    }
}
