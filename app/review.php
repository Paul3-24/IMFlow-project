<?php
/**
 * Reviewer evaluation form for one assignment.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$aid = int_param('assignment');
$a = db_one('SELECT ra.*, r.user_id AS reviewer_user_id FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id WHERE ra.id = :id', ['id' => $aid]);
$isMine = $a && (int) $a['reviewer_user_id'] === (int) $user['id'];
if (!$a || (!$isMine && !in_array($user['role'], ['admin', 'staff'], true))) {
    abort(404, 'Review assignment not found.');
}
$sub = load_submission((int) $a['submission_id']);
$revision = db_one('SELECT * FROM revisions WHERE id = :id', ['id' => $a['revision_id']]);
$files = db_all('SELECT * FROM submission_files WHERE revision_id = :r ORDER BY file_role, id', ['r' => $a['revision_id']]);
$criteria = db_all('SELECT * FROM evaluation_criteria WHERE is_active ORDER BY sort_order, id');
$review = db_one('SELECT * FROM reviews WHERE assignment_id = :a', ['a' => $aid]);
$saved = [];
if ($review) {
    foreach (db_all('SELECT * FROM review_scores WHERE review_id = :r', ['r' => $review['id']]) as $s) {
        $saved[$s['criterion_id']] = $s;
    }
}
$editable = $isMine && in_array($a['status'], ['assigned', 'in_progress'], true) && $sub['status'] === 'under_review';
// Latest AI preliminary evaluation by this reviewer (suggested scores are shown as hints only)
$aiEval = $isMine ? db_one("SELECT id, public_id, created_at FROM ai_analysis_results WHERE analysis_type = 'preliminary_evaluation' AND status = 'completed'
                             AND assignment_id = :a AND user_id = :u ORDER BY created_at DESC LIMIT 1", ['a' => $aid, 'u' => $user['id']]) : null;
$aiHints = [];
if ($aiEval) {
    foreach (db_all("SELECT criterion_id, suggested_score FROM ai_suggestions WHERE analysis_id = :a AND category = 'criterion_feedback' AND suggested_score IS NOT NULL", ['a' => $aiEval['id']]) as $h) {
        $aiHints[(int) $h['criterion_id']] = (float) $h['suggested_score'];
    }
}
$errors = null;

if (is_post()) {
    verify_csrf();
    if (!$editable) abort(403, 'This review can no longer be edited.');
    $final = ($_POST['action'] ?? '') === 'submit';
    try {
        wf_save_review($a, $_POST, $final);
        if ($final) {
            flash('success', 'Review submitted. IMDC and the faculty member have been notified.');
            redirect('app/reviews.php', ['tab' => 'completed']);
        }
        flash('success', 'Draft saved.');
        redirect('app/review.php', ['assignment' => $aid]);
    } catch (WorkflowException $e) {
        $errors = $e->getMessage();
        // keep entered values on screen
        $review = array_merge($review ?? [], array_intersect_key($_POST, array_flip(['recommendation', 'summary', 'recommendations', 'completeness_ok'])));
        foreach ($_POST['scores'] ?? [] as $cid => $v) {
            $saved[(int) $cid] = ['score' => $v['score'] ?? '', 'remarks' => $v['remarks'] ?? ''];
        }
    }
}

// Previous rounds (for context on re-reviews)
$previous = db_all("SELECT rv.*, v.version_no FROM reviews rv JOIN revisions v ON v.id = rv.revision_id
    WHERE rv.submission_id = :s AND rv.status = 'submitted' AND rv.revision_id <> :r ORDER BY v.version_no DESC", ['s' => $sub['id'], 'r' => $a['revision_id']]);
$prevRev = $revision['version_no'] > 1 ? db_one('SELECT * FROM revisions WHERE submission_id = :s AND version_no = :v', ['s' => $sub['id'], 'v' => $revision['version_no']]) : null;

$pageTitle = 'Evaluate material';
$pageDesc = $sub['title'] . ' · v' . $revision['version_no'];
$activeNav = $user['role'] === 'reviewer' ? ($editable ? 'pending' : 'completed') : 'review-mgmt';
$breadcrumbs = [[$user['role'] === 'reviewer' ? 'Assigned Materials' : 'Review Management', url($user['role'] === 'reviewer' ? 'app/reviews.php' : 'app/admin/assignments.php')], ['Evaluation', null]];
$pageActions = '<a class="btn btn-light btn-sm" href="' . e(submission_link((int) $sub['id'])) . '"><i class="bi bi-box-arrow-up-right"></i>Submission page</a>';
require APP_ROOT . '/includes/layout/app_top.php';
$checked = fn($cid, $n) => (string) ($saved[$cid]['score'] ?? '') === (string) $n ? 'checked' : '';
?>
<?php if ($errors): ?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><?= e($errors) ?></div></div><?php endif; ?>
<?php if ($editable && AIService::canUse('evaluation', $user)): ?>
    <div class="ai-notice"><i class="bi bi-stars"></i><div><b>IMFlow AI preliminary evaluation</b> ·
        <?php if ($aiEval): ?>Last run <?= e(time_ago($aiEval['created_at'])) ?>. <a href="<?= e(url('app/ai/result.php', ['id' => $aiEval['public_id']])) ?>">Review its suggestions</a> or <a href="<?= e(url('app/ai/evaluate.php', ['assignment' => $aid])) ?>">run it again</a>.
        <?php else: ?><a href="<?= e(url('app/ai/evaluate.php', ['assignment' => $aid])) ?>">Run a preliminary evaluation</a> to get draft feedback for each criterion.<?php endif; ?>
        <div class="small text-muted mt-1">AI scores appear as hints next to each criterion. They are never saved; you choose every score.</div></div></div>
<?php endif; ?>
<?php if (!$editable): ?>
    <div class="alert alert-info"><i class="bi bi-info-circle"></i><div><?= $a['status'] === 'completed' ? 'You submitted this review on ' . e(fmt_datetime($review['submitted_at'] ?? null)) . '. It is shown read-only.' : 'This review is closed (' . e(str_replace('_', ' ', $a['status'])) . ').' ?></div></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4 order-xl-2">
        <div class="card-x mb-4 position-sticky" style="top:calc(var(--topbar-h) + 1rem)">
            <div class="card-head"><div><h2>Material</h2><p class="sub"><?= e($sub['reference_no']) ?> · v<?= (int) $revision['version_no'] ?></p></div></div>
            <div class="card-body">
                <dl class="dl-x mb-3" style="grid-template-columns:100px 1fr">
                    <dt>Type</dt><dd><?= e($sub['material_type']) ?></dd>
                    <dt>Course</dt><dd><?= e($sub['course_code']) ?> – <?= e($sub['course_title']) ?></dd>
                    <dt>Department</dt><dd><?= e($sub['department_code']) ?></dd>
                    <dt>AY / Sem</dt><dd><?= e($sub['academic_year']) ?>, <?= e($sub['semester']) ?></dd>
                    <dt>Due</dt><dd class="<?= $editable && $a['due_date'] && strtotime($a['due_date']) < strtotime('today') ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($a['due_date'])) ?></dd>
                </dl>
                <p class="small text-muted" style="white-space:pre-line"><?= e(mb_strimwidth($sub['description'], 0, 400, '…')) ?></p>
                <?php if ($a['notes']): ?><div class="p-2 rounded-3 small mb-3" style="background:var(--purple-50)"><b>Note from IMDC:</b> <?= e($a['notes']) ?></div><?php endif; ?>
                <?php foreach ($files as $f) echo file_row($f); ?>
                <?php if ($revision['version_no'] > 1): ?>
                    <div class="small mt-3"><b>Change notes (v<?= (int) $revision['version_no'] ?>):</b> <?= e($revision['change_notes']) ?></div>
                    <a class="btn btn-sm btn-light mt-2" href="<?= e(url('app/compare.php', ['id' => $sub['id'], 'b' => $revision['version_no'], 'a' => $revision['version_no'] - 1])) ?>"><i class="bi bi-layout-split"></i>Compare with v<?= (int) $revision['version_no'] - 1 ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-8 order-xl-1">
        <form method="post" data-validate>
            <?= csrf_field() ?>
            <fieldset <?= $editable ? '' : 'disabled' ?>>
            <div class="card-x mb-4">
                <div class="card-head"><div><h2>1 · Completeness</h2><p class="sub">Is everything needed for evaluation included?</p></div></div>
                <div class="card-body">
                    <div class="rec-options">
                        <input type="radio" name="completeness_ok" id="c1" value="1" <?= ($review['completeness_ok'] ?? null) === true || ($review['completeness_ok'] ?? '') === '1' ? 'checked' : '' ?>><label for="c1"><i class="bi bi-check-circle text-success"></i>Complete</label>
                        <input type="radio" name="completeness_ok" id="c0" value="0" <?= ($review['completeness_ok'] ?? null) === false || ($review['completeness_ok'] ?? '') === '0' ? 'checked' : '' ?>><label for="c0"><i class="bi bi-exclamation-triangle text-warning"></i>Something is missing</label>
                    </div>
                </div>
            </div>

            <div class="card-x mb-4">
                <div class="card-head"><div><h2>2 · Evaluation criteria</h2><p class="sub">Score each criterion; remarks are optional but help the author</p></div></div>
                <div class="card-body">
                    <?php if (!$criteria): ?><p class="text-muted">No active criteria. An administrator can add them in System Settings.</p><?php endif; ?>
                    <?php foreach ($criteria as $c): ?>
                        <div class="criteria-row">
                            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                <div><b><?= e($c['name']) ?></b><?php if ((float) $c['weight'] !== 1.0): ?> <span class="chip">×<?= e(rtrim(rtrim($c['weight'], '0'), '.')) ?> weight</span><?php endif; ?>
                                    <?php if (isset($aiHints[(int) $c['id']])): ?> <span class="score-hint" title="AI suggestion, advisory only">AI suggests <?= (int) $aiHints[(int) $c['id']] ?>/<?= (int) $c['max_score'] ?></span><?php endif; ?>
                                    <div class="small text-muted"><?= e($c['description']) ?></div></div>
                            </div>
                            <div class="score-scale mb-2" role="radiogroup" aria-label="<?= e($c['name']) ?> score">
                                <?php for ($n = 1; $n <= (int) $c['max_score']; $n++): ?>
                                    <input type="radio" name="scores[<?= (int) $c['id'] ?>][score]" id="s<?= (int) $c['id'] ?>_<?= $n ?>" value="<?= $n ?>" <?= $checked($c['id'], $n) ?>>
                                    <label for="s<?= (int) $c['id'] ?>_<?= $n ?>"><?= $n ?></label>
                                <?php endfor; ?>
                                <span class="small text-muted align-self-center ms-2">1 = poor · <?= (int) $c['max_score'] ?> = excellent</span>
                            </div>
                            <input class="form-control form-control-sm" name="scores[<?= (int) $c['id'] ?>][remarks]" maxlength="1000" placeholder="Remarks (optional)" value="<?= e($saved[$c['id']]['remarks'] ?? '') ?>" aria-label="Remarks for <?= e($c['name']) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card-x mb-4">
                <div class="card-head"><div><h2>3 · Comments &amp; recommendation</h2><p class="sub">Shared with the faculty member (your name is kept anonymous)</p></div></div>
                <div class="card-body">
                    <div class="mb-3 field"><label class="form-label" for="summary">Overall evaluation<span class="req">*</span></label>
                        <textarea class="form-control" id="summary" name="summary" rows="4" maxlength="5000" placeholder="Strengths, weaknesses and overall quality of the material."><?= e($review['summary'] ?? '') ?></textarea></div>
                    <div class="mb-3 field"><label class="form-label" for="recommendations">Recommended revisions</label>
                        <textarea class="form-control" id="recommendations" name="recommendations" rows="4" maxlength="5000" placeholder="Specific, actionable changes (required when requesting revisions). One per line works best."><?= e($review['recommendations'] ?? '') ?></textarea></div>
                    <label class="form-label">Recommendation<span class="req">*</span></label>
                    <div class="rec-options">
                        <?php foreach (['approve' => ['patch-check', 'success', 'Approve as is'], 'minor_revisions' => ['pencil', 'info', 'Request minor revisions'], 'major_revisions' => ['arrow-repeat', 'warning', 'Request major revisions'], 'reject' => ['x-octagon', 'danger', 'Recommend rejection']] as $k => [$ic, $tone, $lbl]): ?>
                            <input type="radio" name="recommendation" id="r_<?= $k ?>" value="<?= $k ?>" <?= ($review['recommendation'] ?? '') === $k ? 'checked' : '' ?>><label for="r_<?= $k ?>"><i class="bi bi-<?= $ic ?> text-<?= $tone ?>"></i><?= $lbl ?></label>
                        <?php endforeach; ?>
                    </div>
                    <p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>When every assigned reviewer has submitted, a revision request returns the material to the author automatically; otherwise IMDC records the final decision.</p>
                </div>
            </div>
            </fieldset>
            <?php if ($editable): ?>
                <div class="d-flex flex-wrap justify-content-end gap-2">
                    <button class="btn btn-light" type="submit" name="action" value="draft" formnovalidate><i class="bi bi-save"></i>Save draft</button>
                    <button class="btn btn-primary" type="submit" name="action" value="submit" data-confirm="Submit your review? You can't edit it afterwards."><i class="bi bi-send-check"></i>Submit review</button>
                </div>
            <?php endif; ?>
        </form>

        <?php if ($previous): ?>
            <div class="card-x mt-4"><div class="card-head"><h2>Earlier review rounds</h2></div><div class="card-body">
                <?php foreach ($previous as $pr): ?>
                    <div class="review-box"><div class="d-flex justify-content-between"><b>v<?= (int) $pr['version_no'] ?> · <?= e(recommendation_label($pr['recommendation'])) ?></b><span class="small text-muted"><?= e(fmt_date($pr['submitted_at'])) ?></span></div>
                        <p class="small mb-1 mt-2" style="white-space:pre-line"><?= e($pr['summary']) ?></p>
                        <?php if ($pr['recommendations']): ?><p class="small text-muted mb-0" style="white-space:pre-line"><?= e($pr['recommendations']) ?></p><?php endif; ?></div>
                <?php endforeach; ?>
            </div></div>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
