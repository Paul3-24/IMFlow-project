<?php
/**
 * AI Writing Assistant: grammar, wording, structure, readability and instructional suggestions.
 * The source file is never modified; accepted edits go into a separate downloadable copy.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$blocked = ai_unavailable('writing', $user);
$history = db_all("SELECT a.public_id, a.source_label, a.status, a.created_at,
                          (SELECT count(*) FROM ai_suggestions s WHERE s.analysis_id = a.id) AS n,
                          (SELECT count(*) FROM ai_suggestions s WHERE s.analysis_id = a.id AND s.status IN ('accepted','modified')) AS ok
                     FROM ai_analysis_results a WHERE user_id = :u AND analysis_type = 'writing_assistant' ORDER BY created_at DESC LIMIT 8", ['u' => $user['id']]);

$pageTitle = 'AI Writing Assistant';
$pageDesc = 'Suggestions for grammar, spelling, clearer wording, sentence structure, readability and instructional content.';
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], [$pageTitle, null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?= ai_notice() ?>
<?php if ($blocked): ?><?= $blocked ?><?php else: ?>
<div class="row g-4">
    <div class="col-xl-7">
        <form class="card-x" data-ai-form="<?= e(url('api/ai.php', ['action' => 'writing'])) ?>" enctype="multipart/form-data" novalidate>
            <div class="card-head"><div><h2>What should I check?</h2><p class="sub">Your original stays unchanged</p></div><?= ai_label() ?></div>
            <div class="card-body">
                <?= ai_source_picker($user, true, int_param('file') ?: null) ?>
                <div class="mt-3"><label class="form-label" for="focus">Focus (optional)</label>
                    <input class="form-control" id="focus" name="focus" maxlength="200" placeholder="e.g. simpler sentences for first-year students"></div>
                <div class="mt-3"><?= ai_consent_field() ?></div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                    <?= ai_submit_button('Check my writing', 'spellcheck') ?>
                    <span class="small text-muted" data-ai-wait hidden>Checking the text. This can take up to a minute…</span>
                </div>
                <?= ai_error_box() ?>
            </div>
        </form>
    </div>
    <div class="col-xl-5">
        <div class="card-x"><div class="card-head"><h2>How it works</h2></div><div class="card-body small">
            <ol class="ps-3 d-grid gap-1 mb-0">
                <li>IMFlow reads the text and the AI proposes specific edits.</li>
                <li>You accept, edit or reject each suggestion.</li>
                <li>Download an edited copy with only the edits you accepted. Your uploaded file is never changed.</li>
                <li>If you are happy with it, upload the edited copy as your revision.</li>
            </ol></div></div>
        <?php if ($history): ?>
        <div class="card-x mt-4"><div class="card-head"><h2>Earlier checks</h2></div><div class="list-group list-group-flush">
            <?php foreach ($history as $h): ?>
                <a class="list-group-item list-group-item-action small" href="<?= e(url('app/ai/result.php', ['id' => $h['public_id']])) ?>"><b><?= e(mb_strimwidth($h['source_label'], 0, 60, '…')) ?></b>
                    <span class="d-block text-muted"><?= e(time_ago($h['created_at'])) ?> · <?= (int) $h['n'] ?> suggestions, <?= (int) $h['ok'] ?> accepted</span></a>
            <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
