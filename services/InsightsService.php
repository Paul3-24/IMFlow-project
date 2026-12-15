<?php
/**
 * AI Dashboard Insights for administrators and IMDC staff.
 *
 * All statistics are computed here with SQL from the live database. The AI
 * only writes the narrative around them. Two safeguards keep it honest:
 *  - revision-request themes must list the review ids they came from, and
 *    IMFlow counts those ids itself (ids that do not exist are discarded);
 *  - every number in the AI's text is checked against the computed facts and
 *    unmatched numbers are flagged on screen.
 */
class InsightsService
{
    public static function facts(int $days = 90): array
    {
        $days = max(7, min(730, $days));
        $p = ['d' => $days];
        $status = [];
        foreach (db_all('SELECT status, count(*) AS n FROM submissions GROUP BY status') as $r) $status[$r['status']] = (int) $r['n'];

        $pending = db_all("SELECT s.reference_no, m.title, s.status, d.code AS department,
                                  GREATEST(0, floor(extract(epoch FROM now() - COALESCE(h.changed, s.updated_at)) / 86400))::int AS days_waiting
                             FROM submissions s JOIN instructional_materials m ON m.id = s.material_id JOIN departments d ON d.id = m.department_id
                        LEFT JOIN LATERAL (SELECT max(created_at) AS changed FROM submission_status_history WHERE submission_id = s.id) h ON TRUE
                            WHERE s.status IN ('submitted','initial_checking','awaiting_assignment','under_review','resubmitted','revision_required','approved')
                            ORDER BY days_waiting DESC, s.id LIMIT 15");

        $stages = db_all("WITH t AS (
                SELECT to_status AS stage, created_at,
                       LEAD(created_at) OVER (PARTITION BY submission_id ORDER BY created_at, id) AS left_at
                  FROM submission_status_history)
              SELECT stage, count(*) AS transitions,
                     round(avg(extract(epoch FROM COALESCE(left_at, now()) - created_at) / 86400)::numeric, 1) AS avg_days,
                     count(*) FILTER (WHERE left_at IS NULL) AS currently_in_stage
                FROM t WHERE created_at > now() - make_interval(days => :d)
                 AND stage IN ('submitted','initial_checking','awaiting_assignment','under_review','revision_required','resubmitted','approved')
               GROUP BY stage ORDER BY avg_days DESC", $p);
        foreach ($stages as &$s) { $s['avg_days'] = (float) $s['avg_days']; $s['transitions'] = (int) $s['transitions']; $s['currently_in_stage'] = (int) $s['currently_in_stage']; $s['label'] = status_meta($s['stage'])['label']; }
        unset($s);

        $overdue = db_all("SELECT s.reference_no, m.title, ra.due_date, (current_date - ra.due_date) AS days_overdue
                             FROM reviewer_assignments ra JOIN submissions s ON s.id = ra.submission_id JOIN instructional_materials m ON m.id = s.material_id
                            WHERE ra.status IN ('assigned','in_progress') AND ra.due_date < current_date ORDER BY ra.due_date LIMIT 10");

        $monthly = db_all("WITH months AS (SELECT generate_series(date_trunc('month', now()) - interval '5 months', date_trunc('month', now()), interval '1 month') AS m)
              SELECT to_char(m, 'Mon YYYY') AS month,
                     (SELECT count(DISTINCT submission_id) FROM submission_status_history h WHERE h.to_status = 'submitted' AND date_trunc('month', h.created_at) = m) AS submitted,
                     (SELECT count(*) FROM reviews r WHERE r.status = 'submitted' AND date_trunc('month', r.submitted_at) = m) AS reviews_completed,
                     (SELECT count(*) FROM submission_status_history h WHERE h.to_status = 'revision_required' AND date_trunc('month', h.created_at) = m) AS revision_requests,
                     (SELECT count(*) FROM approvals a WHERE a.decision IN ('approved','approved_minor') AND date_trunc('month', a.decided_at) = m) AS approved,
                     (SELECT count(*) FROM archived_materials a WHERE date_trunc('month', a.archived_at) = m) AS archived
                FROM months ORDER BY m");
        foreach ($monthly as &$mo) foreach ($mo as $k => $v) if ($k !== 'month') $mo[$k] = (int) $v;
        unset($mo);

        $reasons = db_all("SELECT rv.id AS review_id, rv.recommendation, left(COALESCE(NULLIF(rv.recommendations, ''), rv.summary, ''), 500) AS text
                             FROM reviews rv WHERE rv.status = 'submitted' AND rv.recommendation IN ('minor_revisions','major_revisions')
                              AND rv.submitted_at > now() - make_interval(days => :d) ORDER BY rv.submitted_at DESC LIMIT 60", $p);

        $aiIssues = db_all("SELECT s.category, count(*) AS n FROM ai_suggestions s JOIN ai_analysis_results a ON a.id = s.analysis_id
                             WHERE a.created_at > now() - make_interval(days => :d) AND a.analysis_type IN ('document_analysis','writing_assistant','preliminary_evaluation')
                               AND s.category NOT IN ('general_feedback','criterion_feedback','recommendation')
                             GROUP BY s.category ORDER BY n DESC LIMIT 10", $p);
        foreach ($aiIssues as &$i) $i['n'] = (int) $i['n'];
        unset($i);

        $weakCriteria = db_all("SELECT c.name, round(avg(rs.score::numeric / c.max_score) * 100, 1) AS avg_percent, count(*) AS scores
                                  FROM review_scores rs JOIN evaluation_criteria c ON c.id = rs.criterion_id JOIN reviews r ON r.id = rs.review_id
                                 WHERE r.status = 'submitted' AND r.submitted_at > now() - make_interval(days => :d)
                                 GROUP BY c.id, c.name HAVING count(*) > 0 ORDER BY avg_percent, c.name LIMIT 7", $p);
        foreach ($weakCriteria as &$w) { $w['avg_percent'] = (float) $w['avg_percent']; $w['scores'] = (int) $w['scores']; }
        unset($w);

        $decisions = [];
        foreach (db_all('SELECT decision, count(*) AS n FROM approvals WHERE decided_at > now() - make_interval(days => :d) GROUP BY decision', $p) as $r) {
            $decisions[decision_meta($r['decision'])[0]] = (int) $r['n'];
        }

        return [
            'period_days' => $days,
            'generated_at' => date('c'),
            'status_counts' => $status,
            'total_submissions' => array_sum($status),
            'pending' => $pending,
            'stage_durations' => $stages,
            'overdue_reviews' => $overdue,
            'monthly' => $monthly,
            'decisions' => $decisions,
            'revision_reviews' => $reasons,
            'ai_issue_categories' => $aiIssues,
            'weak_criteria' => $weakCriteria,
        ];
    }

    public static function generate(array $user, int $days): int
    {
        AIService::assertFeature('insights', $user);
        AIService::checkRateLimit((int) $user['id']);
        $facts = self::facts($days);
        // Review texts may quote materials; only send them when content sharing is authorized
        $sendReasons = !AIService::isExternal() || setting_bool('ai_external_authorized');
        $factsForAi = $facts;
        $factsForAi['revision_reviews'] = $sendReasons ? array_map(fn($r) => ['review_id' => (int) $r['review_id'], 'recommendation' => $r['recommendation'], 'text' => AIService::redact($r['text'])], $facts['revision_reviews']) : [];
        $factsForAi['pending'] = array_map(fn($r) => ['reference_no' => $r['reference_no'], 'status' => $r['status'], 'department' => $r['department'], 'days_waiting' => (int) $r['days_waiting']], $facts['pending']);
        $factsForAi['overdue_reviews'] = array_map(fn($r) => ['reference_no' => $r['reference_no'], 'days_overdue' => (int) $r['days_overdue']], $facts['overdue_reviews']);

        $id = (int) db_val("INSERT INTO ai_analysis_results (user_id, analysis_type, source_label, source_chars, sent_chars, provider, model, request_meta)
                            VALUES (:u, 'workflow_insights', :l, 0, :s, :p, :m, CAST(:meta AS jsonb)) RETURNING id", [
            'u' => $user['id'], 'l' => "Workflow records, last $days days", 's' => strlen(json_encode($factsForAi)),
            'p' => AIService::provider(), 'm' => AIService::model(), 'meta' => json_encode(['days' => $days, 'review_texts_sent' => $sendReasons])]);
        log_activity('ai.workflow_insights', 'ai_analysis', $id, ['days' => $days]);
        try {
            $system = AIService::guardrails() . "\n\nTASK: Write a short management briefing for the IMDC from the workflow statistics provided as JSON. Explain what the numbers show: pending submissions, bottlenecks (stages with long average days or many items waiting, overdue reviews), common reasons reviewers requested revisions, frequently identified document issues, and the monthly trend. \n"
                . "STRICT: use ONLY numbers that appear in the JSON, exactly as written. Do not compute new totals, averages or percentages. Never invent records or reference numbers. If data is thin, say so.\n"
                . "For revision reasons, group the reviews in revision_reviews into themes and list for each theme the review_id values it is based on (IMFlow counts them itself).\n\n"
                . "JSON schema:\n{\n  \"headline\": \"one sentence\",\n  \"summary\": [\"2-4 short paragraphs\"],\n  \"pending_summary\": \"...\",\n  \"bottlenecks\": [{\"stage\": \"...\", \"observation\": \"...\"}],\n"
                . "  \"revision_themes\": [{\"theme\": \"...\", \"review_ids\": [12, 15], \"example\": \"short paraphrase\"}],\n  \"document_issues\": \"...\",\n  \"monthly_activity\": \"...\",\n  \"recommendations\": [\"practical next steps for IMDC\"]\n}";
            $res = AIService::generate($system, [['role' => 'user', 'content' => "<statistics>\n" . json_encode($factsForAi, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n</statistics>"]], true, fn() => self::mock($facts));
            $d = $res['data'] ?? [];

            $validIds = array_flip(array_map('intval', array_column($facts['revision_reviews'], 'review_id')));
            $themes = [];
            foreach (AIService::list($d['revision_themes'] ?? [], 10) as $t) {
                $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($t['review_ids'] ?? [])), fn($i) => isset($validIds[$i]))));
                if (!$ids) continue;
                $themes[] = ['theme' => AIService::str($t['theme'] ?? '', 200), 'review_ids' => $ids, 'count' => count($ids), 'example' => AIService::str($t['example'] ?? '', 400)];
            }
            usort($themes, fn($a, $b) => $b['count'] <=> $a['count']);
            $result = [
                'headline' => AIService::str($d['headline'] ?? '', 300),
                'summary' => array_map(fn($x) => AIService::str($x, 1500), AIService::list(is_array($d['summary'] ?? null) ? $d['summary'] : [$d['summary'] ?? ''], 5)),
                'pending_summary' => AIService::str($d['pending_summary'] ?? '', 1500),
                'bottlenecks' => array_map(fn($b) => ['stage' => AIService::str($b['stage'] ?? '', 80), 'observation' => AIService::str($b['observation'] ?? $b, 800)], AIService::list($d['bottlenecks'] ?? [], 8)),
                'revision_themes' => $themes,
                'document_issues' => AIService::str($d['document_issues'] ?? '', 1500),
                'monthly_activity' => AIService::str($d['monthly_activity'] ?? '', 1500),
                'recommendations' => array_map(fn($x) => AIService::str($x, 500), AIService::list($d['recommendations'] ?? [], 8)),
                'facts' => $facts,
            ];
            $result['number_check'] = self::checkNumbers($result, $facts);
            db_tx(fn() => DocumentAnalysisService::finishRecord($id, $res, $result, $result['headline']));
            return $id;
        } catch (Throwable $e) {
            DocumentAnalysisService::failRecord($id, $e);
            throw $e instanceof AIException ? $e : new AIException(AIService::userError($e), 500, $e);
        }
    }

    /** Find numbers in the AI text that do not occur anywhere in the facts. */
    public static function checkNumbers(array $result, array $facts): array
    {
        $known = [];
        $walk = function ($v) use (&$walk, &$known) {
            if (is_array($v)) { foreach ($v as $k => $x) { if (is_int($k)) $known[(string) $k] = true; $walk($x); } return; }
            if (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v))) { $known[(string) (0 + $v)] = true; return; }
            if (is_string($v) && preg_match_all('/\d+(?:\.\d+)?/', $v, $m)) foreach ($m[0] as $n) $known[(string) (0 + $n)] = true;
        };
        $walk($facts);
        $text = implode(' ', array_merge([$result['headline'], $result['pending_summary'], $result['document_issues'], $result['monthly_activity']],
            $result['summary'], $result['recommendations'], array_column($result['bottlenecks'], 'observation'), array_column($result['revision_themes'], 'theme')));
        preg_match_all('/(?<![\w.\-])\d+(?:[.,]\d+)?(?![\w])/', $text, $m);
        $unmatched = [];
        foreach (array_unique($m[0]) as $n) {
            $v = (string) (0 + str_replace(',', '', $n));
            if (!isset($known[$v]) && (int) $v > 1) $unmatched[] = $n;   // 0 and 1 are too generic to check
        }
        return ['checked' => count(array_unique($m[0])), 'unmatched' => array_values($unmatched)];
    }

    private static function mock(array $f): array
    {
        $s = $f['status_counts'];
        $waiting = ($s['submitted'] ?? 0) + ($s['resubmitted'] ?? 0) + ($s['initial_checking'] ?? 0) + ($s['awaiting_assignment'] ?? 0);
        $slow = $f['stage_durations'][0] ?? null;
        $themes = [];
        $kw = ['objective' => 'Learning objectives need work', 'reference' => 'References and citations', 'assessment' => 'Assessments and answer keys',
               'grammar' => 'Grammar and proofreading', 'format' => 'Formatting and layout', 'example' => 'More examples or activities', 'activit' => 'More examples or activities'];
        foreach ($f['revision_reviews'] as $r) {
            foreach ($kw as $k => $label) {
                if (stripos($r['text'], $k) !== false) { $themes[$label][] = (int) $r['review_id']; }
            }
        }
        $themeList = [];
        foreach ($themes as $t => $ids) $themeList[] = ['theme' => $t, 'review_ids' => array_values(array_unique($ids)), 'example' => ''];
        return [
            'headline' => "IMFlow holds {$f['total_submissions']} submissions; $waiting are waiting for IMDC action.",
            'summary' => [
                'This briefing was written by the offline demo provider from the statistics on this page.',
                $slow ? "The slowest stage in the last {$f['period_days']} days was {$slow['label']} (average {$slow['avg_days']} days)." : 'There is not enough status history yet to measure stage durations.',
            ],
            'pending_summary' => "$waiting submission(s) are waiting for a completeness check or reviewer assignment, and " . ($s['under_review'] ?? 0) . ' are under review.',
            'bottlenecks' => array_map(fn($x) => ['stage' => $x['label'], 'observation' => "Average {$x['avg_days']} days; {$x['currently_in_stage']} currently in this stage."], array_slice($f['stage_durations'], 0, 3)),
            'revision_themes' => $themeList,
            'document_issues' => $f['ai_issue_categories'] ? 'The most frequent AI-detected issue category is "' . $f['ai_issue_categories'][0]['category'] . '".' : 'No AI analyses were run in this period.',
            'monthly_activity' => 'See the monthly table for submissions, reviews and approvals.',
            'recommendations' => count($f['overdue_reviews']) ? ['Follow up on overdue reviews.'] : ['Keep reviewer due dates realistic.'],
        ];
    }
}
