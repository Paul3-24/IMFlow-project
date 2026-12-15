    </main>
</div>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content" style="border-radius:16px;border:0">
    <div class="modal-body p-4">
      <div class="d-flex gap-3"><span class="ic tone-warning" style="width:44px;height:44px;border-radius:12px;display:grid;place-items:center;flex:none"><i class="bi bi-exclamation-triangle"></i></span>
      <div><h2 class="h5 mb-1" id="confirmTitle">Please confirm</h2><p class="text-muted mb-0" data-confirm-text></p></div></div>
    </div>
    <div class="modal-footer border-0 pt-0 px-4 pb-4"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" data-confirm-ok>Continue</button></div>
  </div></div>
</div>
<?php if (empty($hideChatWidget) && AIService::canUse('chatbot', $user) && !AIService::configurationProblem()): ?>
<button type="button" class="ai-fab" data-chat-open aria-controls="aiChatPanel" aria-expanded="false" title="Ask IMFlow AI"><i class="bi bi-chat-dots-fill"></i><span>Ask IMFlow AI</span></button>
<section class="ai-panel" id="aiChatPanel" hidden aria-label="IMFlow AI Chatbot" data-chat data-endpoint="<?= e(url('api/ai.php')) ?>" data-widget>
    <header><div><b><i class="bi bi-stars me-1"></i>IMFlow AI</b><small>Answers from approved IMDC sources · AI suggestions</small></div>
        <div class="d-flex gap-1"><a class="topbar-btn" href="<?= e(url('app/ai/chat.php')) ?>" title="Open full chat" aria-label="Open full chat"><i class="bi bi-arrows-angle-expand"></i></a>
        <button type="button" class="topbar-btn" data-chat-new title="New conversation" aria-label="New conversation"><i class="bi bi-plus-lg"></i></button>
        <button type="button" class="topbar-btn" data-chat-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div></header>
    <div class="ai-chat-log" data-chat-log aria-live="polite"><div class="ai-msg bot"><div class="bubble">Hi <?= e($user['first_name']) ?>! Ask me how IMFlow works, what a status means, or about your own <?= $user['role'] === 'reviewer' ? 'assignments' : 'submissions' ?>.</div></div></div>
    <form class="ai-chat-form" data-chat-form><textarea class="form-control" name="message" rows="1" maxlength="1000" placeholder="Ask a question…" aria-label="Your question" required></textarea><button class="btn btn-primary" type="submit" aria-label="Send"><i class="bi bi-send"></i></button></form>
</section>
<?php endif; ?>
<div data-csrf="<?= e(csrf_token()) ?>" data-base="<?= e(base_path()) ?>" id="app-meta" hidden></div>
<?= page_scripts(!empty($useCharts)) ?>
</body>
</html>
