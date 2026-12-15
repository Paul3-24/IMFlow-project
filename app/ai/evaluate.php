<?php
/**
 * AI Preliminary Evaluation for reviewers: criterion-by-criterion suggestions
 * the reviewer inspects, edits, accepts or rejects. Never an official score.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$blocked = ai_unavailable('evaluation', $user);
$where = $user['role'] === 'admin' ? "ra.status IN ('assigned','in_progress')" : "r.user_id = :u AND ra.status IN ('assigned','in_progress','completed')";
$assignments = db_all("SELECT ra.id, ra.status, ra.due_date, s.reference_no, m.title, v.version_no, u.first_name, u.last_name
                         FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id JOIN users u ON u.id = r.user_id
                         JOIN submissions s ON s.id = ra.submission_id JOIN instructional_materials m ON m.id = s.material_id
                         JOIN revisions v ON v.id = ra.revision_id
                        WHERE $where ORDER BY (ra.status = 'completed'), ra.due_date NULLS LAST, ra.id DESC LIMIT 60",
    $user['role'] === 'admin' ? [] : ['u' => $user['id']]);
$selected = int_param('assignment') ?: (int) ($assignments[0]['id'] ?? 0);
$criteria = db_all('SELECT * FROM evaluation_criteria WHERE is_active AND use_for_ai ORDER BY sort_order, id');
$previous = $selected ? db_all("SELECT public_id, status, created_at, summary FROM ai_analysis_results
                                 WHERE analysis_type = 'preliminary_evaluation' AND assignment_id = :a AND user_id = :u ORDER BY created_at DESC LIMIT 5",
    ['a' => $selected, 'u' => $user['id']]) : [];

$pageTitle = 'AI Preliminary Evaluation';
$pageDesc = 'Draft feedback against the IMDC evaluation criteria. You decide what to keep and choose every score.';
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], [$pageTitle, null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?= ai_notice() ?>
<?php if ($blocked): ?><?= $blocked ?>
<?php elseif (!$assignments): ?><?= empty_state('No assigned materials', 'When IMDC assigns you a material, you can run a preliminary evaluation here.', 'inboxes') ?>
<?php else: ?>
<div class="row g-4">
    <div class="col-xl-7">
        <form class="card-x" data-ai-form="<?= e(url('api/ai.php', ['action' => 'evaluate'])) ?>" novalidate>
            <div class="card-head"><div><h2>Evaluate an assigned material</h2><p class="sub">The AI reads the main file of the assigned version</p></div><?= ai_label() ?></div>
            <div class="card-body">
                <label class="form-label" for="assignment">Assignment</label>
                <select class="form-select mb-3" id="assignment" name="assignment_id" data-autosubmit-nav="<?= e(url('app/ai/evaluate.php')) ?>">
                    <?php foreach ($assignments as $a): ?>
                        <option value="<?= (int) $a['id'] ?>" <?= (int) $a['id'] === $selected ? 'selected' : '' ?>><?= e($a['reference_no']) ?> · v<?= (int) $a['version_no'] ?> · <?= e(mb_strimwidth($a['title'], 0, 60, '…')) ?><?= $a['status'] === 'completed' ? ' (completed)' : '' ?><?= $user['role'] === 'admin' ? ' · ' . e(full_name($a)) : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <fieldset><legend class="form-label">Criteria to evaluate</legend>
                    <div class="row g-2">
                        <?php foreach ($criteria as $c): ?>
                            <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="criteria[]" value="<?= (int) $c['id'] ?>" id="c<?= (int) $c['id'] ?>" checked>
                                <label class="form-check-label small" for="c<?= (int) $c['id'] ?>"><b><?= e($c['name']) ?></b><span class="d-block text-muted"><?= e($c['description']) ?></span></label></div></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!$criteria): ?><p class="text-muted small">No criteria are enabled for AI. An administrator can enable them in System Settings › Review criteria.</p><?php endif; ?>
                </fieldset>
                <div class="mt-3"><?= ai_consent_field() ?></div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                    <?= ai_submit_button('Run preliminary evaluation', 'clipboard-data') ?>
                    <span class="small text-muted" data-ai-wait hidden>Evaluating against <?= count($criteria) ?> criteria. This can take a minute…</span>
                </div>
                <?= ai_error_box() ?>
            </div>
        </form>
    </div>
    <div class="col-xl-5">
        <div class="card-x mb-4"><div class="card-head"><h2>Human review comes first</h2></div><div class="card-body small">
            <ul class="ps-3 d-grid gap-1 mb-0">
                <li>The AI's scores are suggestions shown next to each criterion. They are never saved as your scores.</li>
                <li>Inspect each feedback suggestion, then accept it, edit it, or reject it.</li>
                <li>Only text you accepted is copied into your review draft, and only when you press the copy button.</li>
                <li>You still read the material, choose the scores and submit the review yourself.</li>
            </ul></div></div>
        <?php if ($previous): ?>
        <div class="card-x"><div class="card-head"><h2>Earlier evaluations of this assignment</h2></div><div class="list-group list-group-flush">
            <?php foreach ($previous as $p): ?>
                <a class="list-group-item list-group-item-action small" href="<?= e(url('app/ai/result.php', ['id' => $p['public_id']])) ?>"><b><?= e(fmt_datetime($p['created_at'])) ?></b> · <?= e($p['status']) ?>
                    <span class="d-block text-muted"><?= e(mb_strimwidth((string) $p['summary'], 0, 120, '…')) ?></span></a>
            <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
