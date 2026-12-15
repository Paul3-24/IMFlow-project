<?php
/**
 * IMFlow AI Chatbot.
 *
 * Answers come only from approved knowledge articles (ai_knowledge_articles)
 * that the user's role may read, plus the user's OWN records (their
 * submissions or assignments). Admin-only articles and other people's data
 * are never put in the prompt for faculty or reviewers, so the model cannot
 * reveal them. When no approved source matches, IMFlow answers with a
 * referral to IMDC personnel without calling the model at all.
 */
class ChatbotService
{
    public const MAX_QUESTION = 1000;

    public static function audiences(string $role): array
    {
        return match ($role) {
            'faculty'  => ['all', 'faculty'],
            'reviewer' => ['all', 'reviewer'],
            'staff'    => ['all', 'staff_admin', 'faculty', 'reviewer'],
            'admin'    => ['all', 'staff_admin', 'admin', 'faculty', 'reviewer'],
            default    => ['all'],
        };
    }

    /** Full-text search over approved articles the role may read. */
    public static function retrieve(string $question, string $role, int $limit = 4): array
    {
        $aud = self::audiences($role);
        $in = implode(',', array_map(fn($i) => ':a' . $i, array_keys($aud)));
        $params = ['q' => $question];
        foreach ($aud as $i => $a) $params['a' . $i] = $a;
        // OR the search terms together so partial matches still rank
        return db_all("WITH q AS (
                SELECT NULLIF(replace(plainto_tsquery('english', :q)::text, '&', '|'), '') AS t)
              SELECT k.id, k.title, k.category, k.content, ts_rank(k.search_tsv, to_tsquery('english', q.t)) AS rank
                FROM ai_knowledge_articles k, q
               WHERE k.is_approved AND k.audience IN ($in) AND q.t IS NOT NULL AND k.search_tsv @@ to_tsquery('english', q.t)
               ORDER BY rank DESC, k.id LIMIT $limit", $params);
    }

    /** The user's own records, for questions like "what is the status of my module?" */
    public static function personalContext(array $user): string
    {
        $uid = (int) $user['id'];
        if ($user['role'] === 'faculty') {
            $rows = db_all("SELECT s.id, s.reference_no, m.title, s.status, s.current_version, s.updated_at FROM submissions s
                             JOIN instructional_materials m ON m.id = s.material_id WHERE m.faculty_id = :u ORDER BY s.updated_at DESC LIMIT 6", ['u' => $uid]);
            if (!$rows) return 'The user has no submissions yet.';
            $lines = [];
            foreach ($rows as $r) {
                $line = "- {$r['reference_no']} \"{$r['title']}\": status " . status_meta($r['status'])['label'] . ", version {$r['current_version']}";
                if ($r['status'] === 'revision_required') {
                    $fb = db_all("SELECT rv.recommendation, rv.recommendations FROM reviews rv JOIN revisions v ON v.id = rv.revision_id
                                  WHERE rv.submission_id = :s AND rv.status = 'submitted' ORDER BY v.version_no DESC, rv.id LIMIT 3", ['s' => $r['id']]);
                    foreach ($fb as $i => $f) {
                        $line .= "\n    Reviewer " . chr(65 + $i) . ' (' . recommendation_label($f['recommendation']) . '): ' . mb_strimwidth((string) $f['recommendations'], 0, 500, '…');
                    }
                }
                $lines[] = $line;
            }
            return "The user's own submissions (reviewer names are confidential and must never be revealed):\n" . implode("\n", $lines);
        }
        if ($user['role'] === 'reviewer') {
            $rows = db_all("SELECT s.reference_no, m.title, ra.status, ra.due_date FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id
                             JOIN submissions s ON s.id = ra.submission_id JOIN instructional_materials m ON m.id = s.material_id
                            WHERE r.user_id = :u AND ra.status IN ('assigned','in_progress') ORDER BY ra.due_date NULLS LAST LIMIT 8", ['u' => $uid]);
            return $rows ? "The user's open review assignments:\n" . implode("\n", array_map(fn($r) => "- {$r['reference_no']} \"{$r['title']}\": {$r['status']}, due " . ($r['due_date'] ?: 'not set'), $rows))
                         : 'The user has no open review assignments.';
        }
        $c = db_one("SELECT count(*) FILTER (WHERE status IN ('submitted','resubmitted')) AS to_check,
                            count(*) FILTER (WHERE status = 'awaiting_assignment') AS to_assign,
                            count(*) FILTER (WHERE status = 'under_review') AS in_review FROM submissions");
        return "Current workflow counts (from the database): {$c['to_check']} waiting for completeness check, {$c['to_assign']} awaiting reviewer assignment, {$c['in_review']} under review.";
    }

    public static function contactLine(): string
    {
        $parts = array_filter([setting('contact_email'), setting('contact_phone')]);
        return 'Please contact IMDC personnel' . ($parts ? ' (' . implode(', ', $parts) . ')' : '') . ' for an official answer.';
    }

    public static function newConversation(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function history(int $userId, string $conversation, int $limit = 40): array
    {
        return db_all('SELECT id, role, message, sources, is_fallback, provider, created_at FROM ai_chat_history
                        WHERE user_id = :u AND conversation = CAST(:c AS uuid) ORDER BY created_at, id LIMIT ' . (int) $limit,
            ['u' => $userId, 'c' => $conversation]);
    }

    public static function latestConversation(int $userId): ?string
    {
        return db_val('SELECT conversation::text FROM ai_chat_history WHERE user_id = :u ORDER BY created_at DESC LIMIT 1', ['u' => $userId]);
    }

    public static function ask(array $user, string $question, ?string $conversation): array
    {
        AIService::assertFeature('chatbot', $user);
        $question = trim(preg_replace('/\s+/u', ' ', $question));
        if ($question === '') throw new AIException('Type a question first.', 422);
        if (mb_strlen($question) > self::MAX_QUESTION) throw new AIException('Questions are limited to ' . self::MAX_QUESTION . ' characters.', 422);
        if (!$conversation || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $conversation)) {
            $conversation = self::newConversation();
        }
        AIService::checkRateLimit((int) $user['id']);
        $uid = (int) $user['id'];

        $prior = array_slice(self::history($uid, $conversation, 200), -2 * max(0, (int) setting('ai_chat_history_turns', 6)));
        db_exec('INSERT INTO ai_chat_history (user_id, conversation, role, message) VALUES (:u, CAST(:c AS uuid), \'user\', :m)',
            ['u' => $uid, 'c' => $conversation, 'm' => $question]);

        // Retrieval: the question, plus the previous question for follow-ups like "and after that?"
        $lastQ = '';
        foreach (array_reverse($prior) as $p) { if ($p['role'] === 'user') { $lastQ = $p['message']; break; } }
        $articles = self::retrieve($question, $user['role']);
        if (count($articles) < 2 && $lastQ !== '') {
            $more = self::retrieve($lastQ . ' ' . $question, $user['role']);
            $articles = array_values(array_column(array_merge($articles, $more), null, 'id'));
        }
        $articles = array_slice($articles, 0, 4);
        $personalQ = (bool) preg_match('/\b(my|mine|status|feedback|assigned|due|pending|submissions?|reviews?|deadline)\b/i', $question);
        $sources = array_map(fn($a) => ['id' => (int) $a['id'], 'title' => $a['title']], $articles);

        $start = microtime(true);
        if (!$articles && !$personalQ) {
            $answer = "I don't have approved IMFlow or IMDC information about that, so I can't answer it reliably. " . self::contactLine();
            return self::store($uid, $conversation, $answer, [], true, ['provider' => 'imflow', 'model' => 'no-source-fallback', 'input_tokens' => null, 'output_tokens' => null, 'duration_ms' => (int) ((microtime(true) - $start) * 1000)]);
        }

        $sourceText = $articles
            ? implode("\n\n", array_map(fn($a, $i) => "[S" . ($i + 1) . "] {$a['title']}\n{$a['content']}", $articles, array_keys($articles)))
            : '(no matching article)';
        $roleLabel = $user['role_label'];
        $system = "You are the IMFlow AI Chatbot for the Instructional Materials Development Center (IMDC) of " . setting('campus_name', 'BISU Candijay Campus') . ".\n"
            . "You are talking to a signed-in user whose role is: $roleLabel.\n"
            . "Rules:\n"
            . "- Answer ONLY from the SOURCES and USER CONTEXT below. Cite sources inline as [S1], [S2].\n"
            . "- If they do not contain the answer, say you do not have approved information and tell the user: " . self::contactLine() . "\n"
            . "- Never invent university policies, deadlines, formats, fees or requirements. Never guess numbers.\n"
            . "- Do not reveal reviewer identities, other users' data, or administrator-only information.\n"
            . "- Be brief and practical: at most about 150 words, plain text, short numbered steps when helpful.\n"
            . "- You cannot change anything in IMFlow; tell the user where in IMFlow to do it.\n\n"
            . "SOURCES:\n$sourceText\n\nUSER CONTEXT:\n" . self::personalContext($user);
        $messages = [];
        foreach ($prior as $p) $messages[] = ['role' => $p['role'], 'content' => $p['message']];
        $messages[] = ['role' => 'user', 'content' => $question];

        try {
            $res = AIService::generate($system, $messages, false, fn() => self::mockAnswer($question, $articles, $user, $personalQ), 1200);
        } catch (Throwable $e) {
            $msg = AIService::userError($e);
            db_exec('INSERT INTO ai_chat_history (user_id, conversation, role, message, provider, model, error_message) VALUES (:u, CAST(:c AS uuid), \'assistant\', :m, :p, :mo, :e)',
                ['u' => $uid, 'c' => $conversation, 'm' => 'Sorry, I could not answer just now. ' . $msg, 'p' => AIService::provider(), 'mo' => AIService::model(), 'e' => $msg]);
            throw $e instanceof AIException ? $e : new AIException($msg, 500, $e);
        }
        return self::store($uid, $conversation, trim($res['text']), $sources, false, $res);
    }

    private static function store(int $uid, string $conv, string $answer, array $sources, bool $fallback, array $res): array
    {
        $id = (int) db_val('INSERT INTO ai_chat_history (user_id, conversation, role, message, sources, provider, model, is_fallback, input_tokens, output_tokens, duration_ms)
                            VALUES (:u, CAST(:c AS uuid), \'assistant\', :m, CAST(:s AS jsonb), :p, :mo, :f, :i, :o, :d) RETURNING id', [
            'u' => $uid, 'c' => $conv, 'm' => $answer, 's' => json_encode($sources, JSON_UNESCAPED_UNICODE), 'p' => $res['provider'], 'mo' => $res['model'],
            'f' => $fallback, 'i' => $res['input_tokens'], 'o' => $res['output_tokens'], 'd' => $res['duration_ms']]);
        return ['id' => $id, 'conversation' => $conv, 'answer' => $answer, 'sources' => $sources, 'fallback' => $fallback];
    }

    /** Offline answer: quote the most relevant sentences of the best article. */
    private static function mockAnswer(string $q, array $articles, array $user, bool $personalQ): string
    {
        $out = [];
        if ($personalQ && preg_match('/\b(my|mine)\b/i', $q)) {
            $out[] = self::personalContext($user);
        }
        if ($articles) {
            $terms = array_filter(preg_split('/\W+/', mb_strtolower($q)), fn($w) => mb_strlen($w) > 3);
            $a = $articles[0];
            $sents = preg_split('/(?<=[.!?])\s+/', $a['content']);
            $scored = [];
            foreach ($sents as $i => $s) {
                $score = 0;
                foreach ($terms as $t) if (str_contains(mb_strtolower($s), rtrim($t, 's'))) $score++;
                $scored[] = [$score, $i, $s];
            }
            usort($scored, fn($x, $y) => $y[0] <=> $x[0] ?: $x[1] <=> $y[1]);
            $pick = array_slice($scored, 0, 3);
            usort($pick, fn($x, $y) => $x[1] <=> $y[1]);
            $out[] = implode(' ', array_column($pick, 2)) . ' [S1]';
        }
        if (!$out) {
            return "I don't have approved information about that. " . self::contactLine();
        }
        return implode("\n\n", $out);
    }
}
