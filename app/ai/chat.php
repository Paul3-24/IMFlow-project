<?php
/**
 * IMFlow AI Chatbot (full page). The same assistant is available from the
 * chat button on every page.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$blocked = ai_unavailable('chatbot', $user);
$conv = (string) ($_GET['c'] ?? '');
if (!preg_match('/^[0-9a-f\-]{36}$/i', $conv)) {
    $conv = isset($_GET['new']) ? ChatbotService::newConversation() : (ChatbotService::latestConversation((int) $user['id']) ?? ChatbotService::newConversation());
}
$messages = ChatbotService::history((int) $user['id'], $conv, 100);
$convs = db_all("SELECT conversation::text AS c, min(created_at) AS started, (array_agg(message ORDER BY created_at))[1] AS first
                   FROM ai_chat_history WHERE user_id = :u GROUP BY conversation ORDER BY max(created_at) DESC LIMIT 12", ['u' => $user['id']]);
$hideChatWidget = true;

$pageTitle = 'IMFlow AI Chatbot';
$pageDesc = 'Answers from approved IMFlow documentation and IMDC guidelines.';
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], ['Chatbot', null]];
$pageActions = '<a class="btn btn-light btn-sm" href="' . e(url('app/ai/chat.php', ['new' => 1])) . '"><i class="bi bi-plus-lg"></i>New conversation</a>';
require APP_ROOT . '/includes/layout/app_top.php';
$suggestions = match ($user['role']) {
    'faculty'  => ['How do I submit an instructional material?', 'What does "Revision Required" mean?', 'What is the status of my submissions?', 'How should I prepare my document?'],
    'reviewer' => ['What are the evaluation criteria?', 'What are my pending reviews?', 'How does the AI preliminary evaluation work?', 'What happens after I submit a review?'],
    default    => ['How do I assign reviewers?', 'How are final decisions recorded?', 'What do the workflow statuses mean?', 'How many submissions are waiting?'],
};
?>
<?php if ($blocked): ?><?= $blocked ?><?php else: ?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card-x ai-chat-page" data-chat data-conversation="<?= e($conv) ?>" data-endpoint="<?= e(url('api/ai.php')) ?>">
            <div class="card-head"><div><h2><i class="bi bi-chat-dots me-2 text-primary"></i>Ask IMFlow AI</h2><p class="sub">Answers are AI suggestions based on approved sources. For official decisions, contact IMDC.</p></div></div>
            <div class="ai-chat-log" data-chat-log aria-live="polite">
                <?php if (!$messages): ?>
                    <div class="ai-msg bot"><div class="bubble">Hi <?= e($user['first_name']) ?>! I can explain how IMFlow works, what statuses mean, how to prepare and submit materials, and your own feedback. What would you like to know?</div></div>
                <?php endif; ?>
                <?php foreach ($messages as $m): $src = json_decode($m['sources'] ?: '[]', true) ?: []; ?>
                    <div class="ai-msg <?= $m['role'] === 'user' ? 'me' : 'bot' ?>"><div class="bubble"><?= nl2br(e($m['message'])) ?></div>
                        <?php if ($m['role'] === 'assistant'): ?><div class="meta"><?= ai_label() ?><?php foreach ($src as $i => $s): ?><span class="src">S<?= $i + 1 ?> · <?= e($s['title']) ?></span><?php endforeach; ?></div><?php endif; ?></div>
                <?php endforeach; ?>
            </div>
            <div class="ai-chat-suggest" data-chat-suggest<?= $messages ? ' hidden' : '' ?>>
                <?php foreach ($suggestions as $q): ?><button type="button" class="chip" data-chat-q><?= e($q) ?></button><?php endforeach; ?>
            </div>
            <form class="ai-chat-form" data-chat-form>
                <textarea class="form-control" name="message" rows="1" maxlength="<?= ChatbotService::MAX_QUESTION ?>" placeholder="Ask a question about IMFlow…" aria-label="Your question" required></textarea>
                <button class="btn btn-primary" type="submit" aria-label="Send"><i class="bi bi-send"></i></button>
            </form>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card-x mb-4"><div class="card-head"><h2>Conversations</h2></div>
            <div class="list-group list-group-flush">
                <?php foreach ($convs as $c): ?><a class="list-group-item list-group-item-action small<?= $c['c'] === $conv ? ' active' : '' ?>" href="<?= e(url('app/ai/chat.php', ['c' => $c['c']])) ?>"><b class="d-block text-truncate"><?= e($c['first']) ?></b><span class="<?= $c['c'] === $conv ? '' : 'text-muted' ?>"><?= e(time_ago($c['started'])) ?></span></a><?php endforeach; ?>
                <?php if (!$convs): ?><div class="card-body small text-muted">No conversations yet.</div><?php endif; ?>
            </div></div>
        <div class="card-x"><div class="card-head"><h2>About the chatbot</h2></div><div class="card-body small">
            <ul class="ps-3 d-grid gap-1 mb-0">
                <li>It answers only from IMFlow help articles and IMDC guidelines approved by the administrator, and shows which ones it used.</li>
                <li>It can see your own submissions or assignments, never other people's.</li>
                <li>It does not invent policies. When it has no approved source, it refers you to IMDC: <?= e(implode(' · ', array_filter([setting('contact_email'), setting('contact_phone')]))) ?>.</li>
            </ul></div></div>
    </div>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
