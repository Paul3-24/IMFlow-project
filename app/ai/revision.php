<?php
/**
 * AI Revision Assistant / AI Revision Comparison.
 *   ?id=N            view a comparison (and verify it, for reviewers / IMDC)
 *   ?submission=N    start a comparison for a submission
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$blocked = ai_unavailable('revision', $user);
$cmp = null;
if ($id = int_param('id')) {
    try {
        $cmp = RevisionAnalysisService::load($id, $user);
    } catch (AIException $e) {
        abort(404, $e->getMessage());
    }
}

// Submissions the user can compare: at least 2 versions, or the faculty member's own material awaiting revision (draft check)
$where = match ($user['role']) {
    'faculty'  => 'm.faculty_id = :u',
    'reviewer' => "EXISTS (SELECT 1 FROM reviewer_assignments ra JOIN reviewers rr ON rr.id = ra.reviewer_id WHERE ra.submission_id = s.id AND rr.user_id = :u AND ra.status <> 'cancelled')",
    default    => "s.status <> 'draft' AND :u > 0",
};
$subs = db_all("SELECT s.id, s.reference_no, m.title, s.status, s.current_version, m.faculty_id FROM submissions s JOIN instructional_materials m ON m.id = s.material_id
                 WHERE ($where) AND (s.current_version > 1 OR (s.status = 'revision_required' AND m.faculty_id = :u)) ORDER BY s.updated_at DESC LIMIT 60", ['u' => $user['id']]);
$selSub = int_param('submission') ?: ($cmp['submission_id'] ?? ($subs[0]['id'] ?? 0));
$versions = $selSub ? db_all('SELECT version_no, submitted_at FROM revisions WHERE submission_id = :s ORDER BY version_no', ['s' => $selSub]) : [];
$selRow = current(array_filter($subs, fn($s) => (int) $s['id'] === (int) $selSub)) ?: null;
$isAuthor = $selRow && (int) $selRow['faculty_id'] === (int) $user['id'];
$history = $selSub ? db_all('SELECT c.id, c.status, c.verification_status, c.created_at, vf.version_no AS from_no, vt.version_no AS to_no, c.requested_by
                               FROM ai_revision_comparisons c JOIN revisions vf ON vf.id = c.from_revision_id LEFT JOIN revisions vt ON vt.id = c.to_revision_id
                              WHERE c.submission_id = :s AND (c.to_revision_id IS NOT NULL OR c.requested_by = :u) ORDER BY c.created_at DESC LIMIT 8',
    ['s' => $selSub, 'u' => $user['id']]) : [];

$pageTitle = $user['role'] === 'faculty' ? 'AI Revision Assistant' : 'AI Revision Comparison';
$pageDesc = 'Compare versions, summarize changes and check whether reviewer comments appear to be addressed.';
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], [$pageTitle, $cmp ? url('app/ai/revision.php', ['submission' => $cmp['submission_id']]) : null]];
if ($cmp) $breadcrumbs[] = ['Result', null];
require APP_ROOT . '/includes/layout/app_top.php';
$statusTone = ['addressed' => 'success', 'partially_addressed' => 'warning', 'not_addressed' => 'danger', 'unclear' => 'secondary'];
?>
<?= ai_notice() ?>

<?php if ($cmp): $r = $cmp['result']; $canVerify = RevisionAnalysisService::canVerify($cmp['submission'], $user) && $cmp['to_revision_id'] !== null; ?>
    <div class="ai-result-meta mb-3">
        <?= ai_label('revision assessment') ?>
        <span><i class="bi bi-file-earmark-text"></i><?= e($cmp['submission']['reference_no']) ?> · v<?= (int) $cmp['from_no'] ?> → <?= $cmp['to_no'] ? 'v' . (int) $cmp['to_no'] : e($cmp['draft_label'] ?: 'draft') ?></span>
        <span><i class="bi bi-cpu"></i><?= e(config('ai.providers')[$cmp['provider']]['label'] ?? $cmp['provider']) ?></span>
        <span><i class="bi bi-person"></i>Run by <?= e(full_name($cmp)) ?>, <?= e(fmt_datetime($cmp['created_at'])) ?></span>
    </div>
    <?php if ($cmp['status'] === 'failed'): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><b>The comparison failed.</b> <?= e($cmp['error_message']) ?></div></div>
    <?php else: ?>
    <?php
    $vTone = ['verified' => 'success', 'disputed' => 'danger', 'unverified' => 'warning'][$cmp['verification_status']];
    ?>
    <div class="alert alert-<?= $vTone ?>"><i class="bi bi-<?= $cmp['verification_status'] === 'verified' ? 'patch-check' : ($cmp['verification_status'] === 'disputed' ? 'flag' : 'hourglass-split') ?>"></i><div>
        <?php if ($cmp['to_revision_id'] === null): ?><b>Draft check.</b> This compares your unsaved draft with v<?= (int) $cmp['from_no'] ?>. It is private to you and is not sent to reviewers.
        <?php elseif ($cmp['verification_status'] === 'unverified'): ?><b>Not yet verified by a reviewer.</b> These AI assessments must be checked by the reviewer before they are relied on.
        <?php else: ?><b><?= $cmp['verification_status'] === 'verified' ? 'Verified' : 'Disputed' ?> by <?= e(trim($cmp['v_first'] . ' ' . $cmp['v_last'])) ?></b> on <?= e(fmt_datetime($cmp['verified_at'])) ?>.<?php if ($cmp['verifier_notes']): ?> Notes: <?= e($cmp['verifier_notes']) ?><?php endif; ?><?php endif; ?>
    </div></div>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-x mb-4"><div class="card-head"><div><h2>Summary of changes</h2><p class="sub"><?= (int) $cmp['paragraphs_added'] ?> paragraphs added or changed · <?= (int) $cmp['paragraphs_removed'] ?> removed<?= !empty($r['diff_truncated']) ? ' · long diff was shortened for the AI' : '' ?></p></div><?= ai_label() ?></div>
                <div class="card-body"><p style="white-space:pre-line"><?= e($r['summary'] ?? '') ?></p>
                    <?php if (!empty($r['significant_changes'])): ?><ul class="ai-changes"><?php foreach ($r['significant_changes'] as $c): ?><li><span class="chip"><?= e($c['type']) ?></span> <?= e($c['description']) ?><?= $c['location'] ? ' <span class="text-muted small">(' . e($c['location']) . ')</span>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
                </div></div>
            <div class="card-x mb-4"><div class="card-head"><div><h2>Were the reviewer comments addressed?</h2><p class="sub">Comments come from the reviews of v<?= (int) $cmp['from_no'] ?>; the AI's judgement needs the reviewer's confirmation</p></div></div>
                <div class="card-body">
                    <?php if (empty($r['comment_checks'])): ?><p class="text-muted mb-0">No reviewer comments were recorded on the earlier version.</p><?php endif; ?>
                    <?php foreach ($r['comment_checks'] ?? [] as $c): ?>
                        <div class="ai-check">
                            <div class="d-flex justify-content-between gap-2 flex-wrap"><span class="small text-muted"><?= e($c['comment_id']) ?> · <?= e($c['source']) ?></span>
                                <span class="status-badge tone-<?= $statusTone[$c['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $c['status']))) ?></span></div>
                            <p class="mb-1"><b><?= e($c['comment']) ?></b></p>
                            <?php if ($c['evidence']): ?><p class="small mb-1"><i class="bi bi-search me-1 text-muted"></i><?= e($c['evidence']) ?></p><?php endif; ?>
                            <?php if ($c['note']): ?><p class="small text-muted mb-0"><?= e($c['note']) ?></p><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div></div>
        </div>
        <div class="col-xl-4">
            <div class="card-x mb-4"><div class="card-head"><h2>Possibly unresolved</h2></div><div class="card-body small">
                <?php if (empty($r['unresolved_concerns'])): ?><p class="text-muted mb-0">None flagged.</p><?php endif; ?>
                <?php foreach ($r['unresolved_concerns'] ?? [] as $u): ?><div class="mb-2"><?= ai_severity_badge($u['severity']) ?> <?= e($u['concern']) ?><?= $u['related_comment'] ? ' <span class="text-muted">(' . e($u['related_comment']) . ')</span>' : '' ?></div><?php endforeach; ?>
            </div></div>
            <div class="card-x mb-4"><div class="card-head"><h2>Revision summary</h2></div><div class="card-body small"><p style="white-space:pre-line" class="mb-2"><?= e($r['revision_summary'] ?? '') ?></p>
                <?php if (!empty($r['change_notes'])): ?><p class="text-muted mb-0"><b>Author's change notes:</b> <?= e($r['change_notes']) ?></p><?php endif; ?></div></div>
            <?php if ($canVerify): ?>
            <form class="card-x" data-ai-form="<?= e(url('api/ai.php', ['action' => 'verify'])) ?>"><input type="hidden" name="id" value="<?= (int) $cmp['id'] ?>">
                <div class="card-head"><h2>Reviewer verification</h2></div><div class="card-body">
                    <div class="rec-options mb-2">
                        <input type="radio" name="status" id="vv" value="verified" <?= $cmp['verification_status'] === 'verified' ? 'checked' : '' ?> required><label for="vv"><i class="bi bi-patch-check text-success"></i>I checked it; it is accurate</label>
                        <input type="radio" name="status" id="vd" value="disputed" <?= $cmp['verification_status'] === 'disputed' ? 'checked' : '' ?>><label for="vd"><i class="bi bi-flag text-danger"></i>Parts are wrong</label>
                    </div>
                    <textarea class="form-control form-control-sm" name="notes" rows="3" maxlength="2000" placeholder="Notes (required when disputing)"><?= e($cmp['verifier_notes'] ?? '') ?></textarea>
                    <div class="mt-2"><?= ai_submit_button('Save verification', 'check2') ?></div><?= ai_error_box() ?>
                </div></form>
            <?php endif; ?>
            <a class="btn btn-light w-100 mt-3" href="<?= e(url('app/compare.php', ['id' => $cmp['submission_id'], 'a' => $cmp['from_no'], 'b' => $cmp['to_no'] ?: $cmp['from_no'] + 1])) ?>"<?= $cmp['to_no'] ? '' : ' hidden' ?>><i class="bi bi-layout-split"></i>Open the paragraph diff</a>
        </div>
    </div>
    <?php endif; ?>

<?php elseif ($blocked): ?><?= $blocked ?>
<?php elseif (!$subs): ?>
    <?= empty_state('Nothing to compare yet', $user['role'] === 'faculty' ? 'When a material is returned for revision, you can check a draft against the reviewer comments here.' : 'Comparisons are available once a material has a revised version.', 'arrow-left-right') ?>
<?php else: ?>
<div class="row g-4">
    <div class="col-xl-7">
        <form class="card-x" data-ai-form="<?= e(url('api/ai.php', ['action' => 'revision'])) ?>" enctype="multipart/form-data" novalidate>
            <div class="card-head"><div><h2>Compare versions</h2><p class="sub">Uses the main file of each version</p></div><?= ai_label() ?></div>
            <div class="card-body">
                <label class="form-label" for="sub">Material</label>
                <select class="form-select mb-3" id="sub" name="submission_id" data-autosubmit-nav="<?= e(url('app/ai/revision.php')) ?>" data-param="submission">
                    <?php foreach ($subs as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) $selSub ? 'selected' : '' ?>><?= e($s['reference_no']) ?> · <?= e(mb_strimwidth($s['title'], 0, 60, '…')) ?> (<?= (int) $s['current_version'] ?> version<?= $s['current_version'] > 1 ? 's' : '' ?>)</option><?php endforeach; ?>
                </select>
                <?php if ($isAuthor && $selRow['status'] === 'revision_required'): ?>
                    <div class="rec-options mb-3">
                        <input type="radio" name="source" id="srcVer" value="versions" <?= count($versions) > 1 ? 'checked' : 'disabled' ?> data-ai-source><label for="srcVer"><i class="bi bi-layers"></i>Two saved versions</label>
                        <input type="radio" name="source" id="srcDraft" value="upload" <?= count($versions) > 1 ? '' : 'checked' ?> data-ai-source><label for="srcDraft"><i class="bi bi-upload"></i>Check my draft revision</label>
                    </div>
                <?php else: ?><input type="hidden" name="source" value="versions"><?php endif; ?>
                <div class="row g-3">
                    <div class="col-sm-6"><label class="form-label" for="from">Earlier version (with reviewer comments)</label>
                        <select class="form-select" id="from" name="from"><?php foreach ($versions as $i => $v): ?><option value="<?= (int) $v['version_no'] ?>" <?= $i === max(0, count($versions) - 2) ? 'selected' : '' ?>>v<?= (int) $v['version_no'] ?> · <?= e(fmt_date($v['submitted_at'])) ?></option><?php endforeach; ?></select></div>
                    <div class="col-sm-6" data-ai-pane="versions"<?= count($versions) > 1 ? '' : ' hidden' ?>><label class="form-label" for="to">Revised version</label>
                        <select class="form-select" id="to" name="to"><?php foreach ($versions as $i => $v): if ($i === 0) continue; ?><option value="<?= (int) $v['version_no'] ?>" <?= $i === count($versions) - 1 ? 'selected' : '' ?>>v<?= (int) $v['version_no'] ?> · <?= e(fmt_date($v['submitted_at'])) ?></option><?php endforeach; ?></select></div>
                </div>
                <?php if ($isAuthor && $selRow['status'] === 'revision_required'): ?>
                <div data-ai-pane="upload" class="mt-3"<?= count($versions) > 1 ? ' hidden' : '' ?>>
                    <label class="form-label" for="draftDoc">Draft revision (PDF or DOCX)</label><input class="form-control" type="file" id="draftDoc" name="document" accept=".pdf,.docx">
                    <label class="form-label mt-2" for="notes">What did you change? (optional)</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="3000"></textarea>
                    <div class="form-text">Choose the version the reviewers commented on (usually the latest) as the earlier version. The draft is read once for this check, is not stored and is not shared with reviewers.</div>
                </div>
                <?php endif; ?>
                <div class="mt-3"><?= ai_consent_field() ?></div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-3"><?= ai_submit_button('Compare with AI', 'arrow-left-right') ?><span class="small text-muted" data-ai-wait hidden>Comparing versions and checking comments…</span></div>
                <?= ai_error_box() ?>
            </div>
        </form>
    </div>
    <div class="col-xl-5">
        <div class="card-x"><div class="card-head"><h2>Earlier comparisons</h2></div>
            <?php if (!$history): ?><div class="card-body small text-muted">None yet for this material.</div><?php else: ?>
            <div class="list-group list-group-flush"><?php foreach ($history as $h): ?>
                <a class="list-group-item list-group-item-action small d-flex justify-content-between" href="<?= e(url('app/ai/revision.php', ['id' => $h['id']])) ?>">
                    <span>v<?= (int) $h['from_no'] ?> → <?= $h['to_no'] ? 'v' . (int) $h['to_no'] : 'draft' ?> · <?= e(time_ago($h['created_at'])) ?></span>
                    <span class="status-badge tone-<?= $h['status'] === 'failed' ? 'danger' : ($h['verification_status'] === 'verified' ? 'success' : ($h['verification_status'] === 'disputed' ? 'danger' : 'warning')) ?>"><?= $h['status'] === 'failed' ? 'Failed' : e(ucfirst($h['verification_status'])) ?></span></a>
            <?php endforeach; ?></div><?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
