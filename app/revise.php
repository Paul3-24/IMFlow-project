<?php
/**
 * Faculty: read the feedback and upload a revised version.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_perm('submissions.create');
$id = int_param('id');
$sub = load_submission($id);
if (!$sub || (int) $sub['faculty_id'] !== (int) $user['id']) {
    abort(404, 'Submission not found.');
}
if ($sub['status'] !== 'revision_required') {
    flash('info', 'This material is not waiting for a revision.');
    redirect('app/submission.php', ['id' => $id]);
}
$prev = current_revision($id);
$prevSupporting = db_all("SELECT * FROM submission_files WHERE revision_id = :r AND file_role = 'supporting' ORDER BY id", ['r' => $prev['id']]);
$prevMain = db_one("SELECT * FROM submission_files WHERE revision_id = :r AND file_role = 'main' LIMIT 1", ['r' => $prev['id']]);
$mainExt = setting_list('allowed_extensions', 'pdf,docx');
$suppExt = setting_list('supporting_extensions', 'pdf,docx,xlsx,pptx,png,jpg,jpeg,zip');
$maxSupp = (int) setting('max_supporting_files', 5);
$errors = [];

if (is_post()) {
    verify_csrf();
    $notes = trim((string) ($_POST['change_notes'] ?? ''));
    $main = normalize_files($_FILES['main_file'] ?? null);
    $supp = normalize_files($_FILES['supporting_files'] ?? null);
    $carry = array_map('intval', (array) ($_POST['carry'] ?? []));
    if (!$main) {
        $errors['main_file'] = 'Attach the revised material file.';
    } elseif ($err = validate_upload($main[0], $mainExt)) {
        $errors['main_file'] = $err;
    }
    if (count($supp) + count($carry) > $maxSupp) {
        $errors['supporting_files'] = "At most {$maxSupp} supporting documents per version.";
    }
    foreach ($supp as $f) {
        if ($err = validate_upload($f, $suppExt)) { $errors['supporting_files'] = $err; break; }
    }
    if (mb_strlen($notes) < 10) {
        $errors['change_notes'] = 'Summarize what you changed in response to the feedback (at least 10 characters).';
    }
    if (!$errors) {
        try {
            $v = wf_resubmit($sub, $main[0], $supp, $notes, $carry);
            flash('success', "Version {$v} submitted. IMDC has been notified.");
            redirect('app/submission.php', ['id' => $id]);
        } catch (WorkflowException $e) {
            $errors['form'] = $e->getMessage();
        }
    }
}

// Feedback to address: latest decision remarks, reviews on the latest version, check notes, latest comments
$decision = db_one('SELECT * FROM approvals WHERE submission_id = :s ORDER BY decided_at DESC LIMIT 1', ['s' => $id]);
$reviews = db_all("SELECT rv.* FROM reviews rv WHERE rv.revision_id = :r AND rv.status = 'submitted' ORDER BY rv.submitted_at", ['r' => $prev['id']]);
$lastReturn = db_one("SELECT * FROM submission_status_history WHERE submission_id = :s AND to_status = 'revision_required' ORDER BY created_at DESC LIMIT 1", ['s' => $id]);

$pageTitle = 'Upload revision';
$pageDesc = $sub['title'] . ' · new version v' . ((int) $prev['version_no'] + 1);
$activeNav = 'my-submissions';
$breadcrumbs = [['My Submissions', url('app/submissions.php')], [$sub['reference_no'], submission_link($id)], ['Upload revision', null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><?= e($errors['form'] ?? 'Please fix the highlighted fields. Re-select your files before submitting again.') ?></div></div><?php endif; ?>
<div class="row g-4">
    <div class="col-xl-5 order-xl-2">
        <div class="card-x mb-4">
            <div class="card-head"><div><h2><i class="bi bi-chat-square-text me-1" style="color:var(--purple-600)"></i>Feedback to address</h2><p class="sub">Returned <?= e(time_ago($lastReturn['created_at'] ?? null)) ?></p></div></div>
            <div class="card-body">
                <?php if ($lastReturn && $lastReturn['remarks']): ?><div class="mb-3"><span class="chip mb-1">Reason</span><p class="small mb-0"><?= e($lastReturn['remarks']) ?></p></div><?php endif; ?>
                <?php if ($decision && in_array($decision['decision'], ['approved_minor', 'major_revisions'], true)): [$dl, $dt] = decision_meta($decision['decision']); ?>
                    <div class="mb-3"><span class="status-badge tone-<?= $dt ?>"><?= e($dl) ?></span><?php if ($decision['remarks']): ?><p class="small mt-2 mb-0"><?= e($decision['remarks']) ?></p><?php endif; ?></div>
                <?php endif; ?>
                <?php if ($sub['check_notes'] && str_contains((string) ($lastReturn['remarks'] ?? ''), 'Incomplete')): ?>
                    <div class="mb-3"><span class="chip mb-1">IMDC completeness check</span><p class="small mb-0"><?= e($sub['check_notes']) ?></p></div>
                <?php endif; ?>
                <?php foreach ($reviews as $i => $r): ?>
                    <div class="review-box">
                        <div class="d-flex justify-content-between mb-2"><b>Reviewer <?= chr(65 + $i) ?></b><span class="small text-muted"><?= e(recommendation_label($r['recommendation'])) ?> · <?= e(number_format((float) $r['overall_score'], 0)) ?>/100</span></div>
                        <p class="small mb-2" style="white-space:pre-line"><?= e($r['summary']) ?></p>
                        <?php if ($r['recommendations']): ?><div class="p-2 rounded-3 small" style="background:var(--warning-bg);white-space:pre-line"><b>Revisions:</b> <?= e($r['recommendations']) ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <a href="<?= e(submission_link($id)) ?>#feedback" class="small fw-semibold">See full comment thread <i class="bi bi-arrow-right"></i></a>
            </div>
        </div>
        <?php if (AIService::canUse('revision', $user)): ?>
        <div class="card-x mb-4"><div class="card-body d-flex gap-3 align-items-start">
            <span class="ic tone-purple" style="width:40px;height:40px;border-radius:11px;display:grid;place-items:center;flex:none"><i class="bi bi-stars"></i></span>
            <div class="small"><b class="d-block">Check your draft first</b>The AI Revision Assistant compares your draft with v<?= (int) $prev['version_no'] ?> and shows which reviewer comments look addressed. It is private to you, and its findings are suggestions.
                <a class="d-block fw-semibold mt-1" href="<?= e(url('app/ai/revision.php', ['submission' => $id])) ?>">Open AI Revision Assistant <i class="bi bi-arrow-right"></i></a></div>
        </div></div>
        <?php endif; ?>
    </div>
    <div class="col-xl-7 order-xl-1">
        <form method="post" enctype="multipart/form-data" data-validate class="card-x">
            <?= csrf_field() ?>
            <div class="card-head"><div><h2>Version <?= (int) $prev['version_no'] + 1 ?></h2><p class="sub">Replaces v<?= (int) $prev['version_no'] ?><?= $prevMain ? ' (' . e($prevMain['original_name']) . ')' : '' ?> — previous versions stay in the history</p></div></div>
            <div class="card-body">
                <div class="mb-4 field">
                    <label class="form-label" for="main_file">Revised material file<span class="req">*</span></label>
                    <div class="dropzone<?= isset($errors['main_file']) ? ' is-invalid' : '' ?>" data-list="main-list" data-ext="<?= e(implode(',', $mainExt)) ?>" data-max-mb="<?= (int) setting('max_upload_mb', 20) ?>">
                        <input type="file" id="main_file" name="main_file" required accept="<?= e('.' . implode(',.', $mainExt)) ?>" data-label="Revised file">
                        <i class="bi bi-cloud-arrow-up"></i><div class="fw-semibold mt-2">Drop the revised file or <span style="color:var(--purple-600)">browse</span></div>
                        <div class="small text-muted"><?= e(strtoupper(implode(', ', $mainExt))) ?> · up to <?= (int) setting('max_upload_mb', 20) ?> MB</div>
                    </div>
                    <ul class="file-list" id="main-list"></ul><?= field_error($errors, 'main_file') ?>
                </div>
                <div class="mb-4 field">
                    <label class="form-label" for="change_notes">What did you change?<span class="req">*</span></label>
                    <textarea class="form-control<?= field_class($errors, 'change_notes') ?>" id="change_notes" name="change_notes" rows="4" required minlength="10" maxlength="3000"
                              placeholder="List how you addressed each reviewer comment, e.g. “Added answer keys to Lessons 2–4; corrected citations in Chapter 1.”"><?= e($_POST['change_notes'] ?? '') ?></textarea>
                    <?= field_error($errors, 'change_notes') ?>
                </div>
                <?php if ($prevSupporting): ?>
                    <p class="form-label">Keep supporting documents from v<?= (int) $prev['version_no'] ?></p>
                    <?php foreach ($prevSupporting as $f): ?>
                        <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="carry[]" value="<?= (int) $f['id'] ?>" id="c<?= (int) $f['id'] ?>" checked>
                            <label class="form-check-label small" for="c<?= (int) $f['id'] ?>"><i class="bi bi-<?= e(file_icon($f['original_name'])) ?> me-1"></i><?= e($f['original_name']) ?> <span class="text-muted">(<?= human_size($f['file_size']) ?>)</span></label></div>
                    <?php endforeach; ?>
                    <div class="mb-3"></div>
                <?php endif; ?>
                <div class="field">
                    <label class="form-label" for="supporting_files">Add or replace supporting documents <span class="text-muted fw-normal">(optional)</span></label>
                    <div class="dropzone" data-list="supp-list" data-ext="<?= e(implode(',', $suppExt)) ?>" data-max-mb="<?= (int) setting('max_upload_mb', 20) ?>" data-max-count="<?= $maxSupp ?>">
                        <input type="file" id="supporting_files" name="supporting_files[]" multiple accept="<?= e('.' . implode(',.', $suppExt)) ?>">
                        <i class="bi bi-paperclip"></i><div class="fw-semibold mt-2">Add supporting documents</div>
                    </div>
                    <ul class="file-list" id="supp-list"></ul><?= field_error($errors, 'supporting_files') ?>
                </div>
            </div>
            <div class="card-head border-top" style="border-bottom:0">
                <a class="btn btn-light" href="<?= e(submission_link($id)) ?>">Cancel</a>
                <button class="btn btn-primary" type="submit" data-confirm="Submit version <?= (int) $prev['version_no'] + 1 ?> to IMDC?"><i class="bi bi-arrow-up-circle"></i>Submit revision</button>
            </div>
        </form>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
