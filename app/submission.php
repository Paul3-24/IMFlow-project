<?php
/**
 * Submission detail – progress, versions, reviews, feedback and every
 * role-specific workflow action.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$id = int_param('id');
$sub = load_submission($id);
if (!$sub || !can_view_submission($sub, $user)) {
    abort(404, 'Submission not found or you do not have access to it.');
}
$role = $user['role'];
$isOwner = (int) $sub['faculty_id'] === (int) $user['id'];
$isStaff = in_array($role, ['admin', 'staff'], true);
$isReviewer = $role === 'reviewer' && is_assigned_reviewer($id, (int) $user['id']);
$archiveOnly = !$isOwner && !$isStaff && !$isReviewer; // visitor through the archive
if ($sub['status'] === 'draft' && !$isOwner) {
    abort(404, 'Submission not found.');
}

/* ------------------------------------------------------------- actions */
if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'submit':
                if (!$isOwner) abort(403);
                wf_submit($sub);
                flash('success', 'Submitted to IMDC. You will be notified as it moves forward.');
                break;
            case 'delete_draft':
                if (!$isOwner || $sub['status'] !== 'draft') abort(403);
                $files = db_all('SELECT f.stored_name FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE r.submission_id = :s', ['s' => $id]);
                db_exec('DELETE FROM instructional_materials WHERE id = :m', ['m' => $sub['material_id']]);
                foreach ($files as $f) @unlink(config('upload_dir') . '/' . $f['stored_name']);
                log_activity('submission.deleted', 'submission', $id, ['title' => $sub['title']]);
                flash('success', 'Draft deleted.');
                redirect('app/submissions.php');
            case 'start_check':
                if (!can('submissions.check')) abort(403);
                wf_start_check($sub);
                flash('success', 'Completeness check started. The faculty member was notified.');
                break;
            case 'finish_check':
                if (!can('submissions.check')) abort(403);
                $complete = ($_POST['result'] ?? '') === 'complete';
                wf_finish_check($sub, $complete, trim((string) ($_POST['notes'] ?? '')));
                flash('success', $complete ? 'Marked complete. It is now awaiting reviewer assignment.' : 'Returned to the faculty member with your notes.');
                break;
            case 'assign':
                if (!can('assignments.manage')) abort(403);
                $rid = int_param('reviewer_id');
                if (!$rid) throw new WorkflowException('Select a reviewer.');
                wf_assign_reviewer($sub, $rid, trim((string) ($_POST['due_date'] ?? '')) ?: null, trim((string) ($_POST['notes'] ?? '')));
                flash('success', 'Reviewer assigned and notified.');
                break;
            case 'cancel_assignment':
                if (!can('assignments.manage')) abort(403);
                $aid = int_param('assignment_id');
                if (!db_val('SELECT 1 FROM reviewer_assignments WHERE id = :a AND submission_id = :s', ['a' => $aid, 's' => $id])) abort(404);
                wf_cancel_assignment($aid);
                flash('success', 'Assignment cancelled.');
                break;
            case 'decide':
                if (!can('approvals.decide')) abort(403);
                wf_decide($sub, (string) ($_POST['decision'] ?? ''), trim((string) ($_POST['remarks'] ?? '')));
                flash('success', 'Decision recorded and the faculty member was notified.');
                break;
            case 'archive':
                if (!can('archive.manage')) abort(403);
                wf_archive($sub, (string) ($_POST['visibility'] ?? 'campus'));
                flash('success', 'Material archived.');
                break;
            case 'comment':
                if ($archiveOnly || !can('comments.add')) abort(403);
                $text = trim((string) ($_POST['comment'] ?? ''));
                if (mb_strlen($text) < 2 || mb_strlen($text) > 3000) throw new WorkflowException('Comments must be 2–3000 characters.');
                add_comment($id, $text);
                $link = submission_link($id) . '#feedback';
                if ($isOwner) {
                    notify_roles(['admin', 'staff'], 'comment', 'New comment from faculty', full_name($user) . " commented on “{$sub['title']}”.", $link);
                    foreach (db_all("SELECT DISTINCT r.user_id FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id WHERE ra.submission_id = :s AND ra.status <> 'cancelled'", ['s' => $id]) as $r) {
                        notify((int) $r['user_id'], 'comment', 'New comment from faculty', "The author commented on “{$sub['title']}”.", $link);
                    }
                } else {
                    notify((int) $sub['faculty_id'], 'comment', 'New feedback on your material', ($isReviewer ? 'A reviewer' : full_name($user)) . " commented on “{$sub['title']}”.", $link);
                }
                log_activity('comment.added', 'submission', $id);
                flash('success', 'Comment posted.');
                redirect_back('app/submission.php?id=' . $id . '#feedback');
            default:
                abort(400, 'Unknown action.');
        }
    } catch (WorkflowException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('app/submission.php', ['id' => $id]);
}

/* ---------------------------------------------------------------- data */
$revisions = db_all('SELECT v.*, u.first_name, u.last_name FROM revisions v JOIN users u ON u.id = v.submitted_by WHERE v.submission_id = :s ORDER BY v.version_no DESC', ['s' => $id]);
$filesByRev = [];
foreach (db_all('SELECT f.* FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE r.submission_id = :s ORDER BY f.file_role, f.id', ['s' => $id]) as $f) {
    $filesByRev[$f['revision_id']][] = $f;
}
$latest = $revisions[0] ?? null;
if ($archiveOnly) {
    // Archive visitors only see the final archived version.
    $finalRev = (int) db_val('SELECT revision_id FROM archived_materials WHERE submission_id = :s', ['s' => $id]);
    $revisions = array_values(array_filter($revisions, fn($r) => (int) $r['id'] === $finalRev));
}

$assignments = $isStaff ? db_all("SELECT ra.*, u.first_name, u.last_name, v.version_no, rv.status AS review_status, rv.recommendation
        FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id JOIN users u ON u.id = r.user_id
        JOIN revisions v ON v.id = ra.revision_id LEFT JOIN reviews rv ON rv.assignment_id = ra.id
        WHERE ra.submission_id = :s ORDER BY ra.assigned_at DESC", ['s' => $id]) : [];

$myAssignment = $isReviewer ? db_one("SELECT ra.* FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id
        WHERE ra.submission_id = :s AND r.user_id = :u AND ra.status IN ('assigned','in_progress') ORDER BY ra.id DESC LIMIT 1", ['s' => $id, 'u' => $user['id']]) : null;

// Reviews: staff see all; faculty see submitted ones (anonymised); reviewers see their own
$reviewSql = "SELECT rv.*, v.version_no, u.first_name, u.last_name, u.id AS reviewer_user_id FROM reviews rv
    JOIN revisions v ON v.id = rv.revision_id JOIN reviewers r ON r.id = rv.reviewer_id JOIN users u ON u.id = r.user_id
    WHERE rv.submission_id = :s AND rv.status = 'submitted'";
$reviews = [];
if ($isStaff || $isOwner) {
    $reviews = db_all($reviewSql . ' ORDER BY rv.submitted_at DESC', ['s' => $id]);
} elseif ($isReviewer) {
    $reviews = db_all($reviewSql . ' AND u.id = :u ORDER BY rv.submitted_at DESC', ['s' => $id, 'u' => $user['id']]);
}
$scores = [];
if ($reviews) {
    $ids = implode(',', array_map('intval', array_column($reviews, 'id')));
    foreach (db_all("SELECT rs.*, c.name, c.max_score FROM review_scores rs JOIN evaluation_criteria c ON c.id = rs.criterion_id WHERE rs.review_id IN ($ids) ORDER BY c.sort_order") as $s) {
        $scores[$s['review_id']][] = $s;
    }
}
$reviewerAlias = [];
foreach (array_reverse($reviews) as $r) {
    $reviewerAlias[$r['reviewer_user_id']] ??= 'Reviewer ' . chr(65 + count($reviewerAlias));
}

$comments = $archiveOnly ? [] : db_all('SELECT c.*, u.first_name, u.last_name, u.id AS uid, r.name AS role, v.version_no FROM review_comments c
    JOIN users u ON u.id = c.user_id JOIN roles r ON r.id = u.role_id LEFT JOIN revisions v ON v.id = c.revision_id
    WHERE c.submission_id = :s ORDER BY c.created_at', ['s' => $id]);
$history = $archiveOnly ? [] : db_all('SELECT h.*, u.first_name, u.last_name, ro.name AS changer_role FROM submission_status_history h
    LEFT JOIN users u ON u.id = h.changed_by LEFT JOIN roles ro ON ro.id = u.role_id
    WHERE h.submission_id = :s ORDER BY h.created_at DESC', ['s' => $id]);
$approvals = $archiveOnly ? [] : db_all('SELECT a.*, u.first_name, u.last_name, v.version_no FROM approvals a JOIN users u ON u.id = a.decided_by
    JOIN revisions v ON v.id = a.revision_id WHERE a.submission_id = :s ORDER BY a.decided_at DESC', ['s' => $id]);

$availableReviewers = can('assignments.manage') ? db_all("SELECT r.id, u.first_name, u.last_name, r.expertise, r.max_load, d.code AS dept,
        (SELECT count(*) FROM reviewer_assignments x WHERE x.reviewer_id = r.id AND x.status IN ('assigned','in_progress')) AS load
    FROM reviewers r JOIN users u ON u.id = r.user_id LEFT JOIN departments d ON d.id = u.department_id
    WHERE r.is_active AND u.status = 'active' AND u.id <> :f ORDER BY load, u.last_name", ['f' => $sub['faculty_id']]) : [];

$hasSubmittedReview = (bool) db_val("SELECT 1 FROM reviews WHERE submission_id = :s AND status = 'submitted'", ['s' => $id]);
$openOnCurrent = (int) db_val("SELECT count(*) FROM reviewer_assignments WHERE revision_id = :r AND status IN ('assigned','in_progress')", ['r' => $latest['id'] ?? 0]);
$roleLabel = ['admin' => 'IMDC Admin', 'staff' => 'IMDC Staff', 'reviewer' => 'Reviewer', 'faculty' => 'Faculty'];

$pageTitle = $sub['title'];
$activeNav = $isOwner ? 'my-submissions' : ($role === 'reviewer' ? 'assigned' : ($archiveOnly ? 'archive' : 'submissions'));
$breadcrumbs = [[$archiveOnly ? 'Archived Materials' : ($isOwner ? 'My Submissions' : ($role === 'reviewer' ? 'Assigned Materials' : 'Submissions')),
    url($archiveOnly ? 'app/archive.php' : ($role === 'reviewer' ? 'app/reviews.php' : 'app/submissions.php'))], [$sub['reference_no'], null]];
$pageDesc = $sub['reference_no'] . ' · ' . $sub['material_type'] . ' · ' . $sub['course_code'] . ' – ' . $sub['course_title'];
$pageActions = status_badge($sub['status']);
if (count($revisions) > 1 && !$archiveOnly) {
    $pageActions .= '<a class="btn btn-sm btn-light" href="' . e(url('app/compare.php', ['id' => $id])) . '"><i class="bi bi-layout-split"></i>Compare versions</a>';
}
require APP_ROOT . '/includes/layout/app_top.php';
$back = '<input type="hidden" name="_back" value="' . e($_SERVER['REQUEST_URI']) . '">';
?>

<?php if (!$archiveOnly): ?>
<div class="card-x mb-4">
    <div class="card-body">
        <?= tracker_html($sub) ?>
        <div class="next-step mt-3">
            <span class="ic"><i class="bi bi-signpost-2"></i></span>
            <div><b>What happens next</b><?= e(next_action_text($sub, $isOwner ? 'faculty' : $role)) ?></div>
            <?php if ($isOwner && $sub['status'] === 'revision_required'): ?>
                <a class="btn btn-primary ms-auto" href="<?= e(url('app/revise.php', ['id' => $id])) ?>"><i class="bi bi-upload"></i>Upload revision</a>
            <?php elseif ($myAssignment): ?>
                <a class="btn btn-primary ms-auto" href="<?= e(url('app/review.php', ['assignment' => $myAssignment['id']])) ?>"><i class="bi bi-clipboard-check"></i>Open evaluation</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-8">
        <!-- Details -->
        <div class="card-x mb-4">
            <div class="card-head"><h2>Material details</h2>
                <?php if ($isOwner && $sub['status'] === 'draft'): ?><a class="btn btn-sm btn-light" href="<?= e(url('app/submission-new.php', ['id' => $id])) ?>"><i class="bi bi-pencil"></i>Edit draft</a><?php endif; ?>
            </div>
            <div class="card-body">
                <p class="mb-4" style="white-space:pre-line"><?= e($sub['description']) ?></p>
                <dl class="dl-x">
                    <dt>Faculty</dt><dd><?= e(full_name($sub, 'faculty_')) ?> <span class="text-muted">· <?= e($sub['faculty_email']) ?></span></dd>
                    <dt>Department</dt><dd><?= e($sub['department_name']) ?></dd>
                    <dt>Material type</dt><dd><?= e($sub['material_type']) ?></dd>
                    <dt>Subject / course</dt><dd><?= e($sub['course_code']) ?> – <?= e($sub['course_title']) ?></dd>
                    <dt>Academic year</dt><dd><?= e($sub['academic_year']) ?>, <?= e($sub['semester']) ?></dd>
                    <dt>Submitted</dt><dd><?= e(fmt_datetime($sub['submitted_at'])) ?></dd>
                    <?php if ($sub['archive_code']): ?><dt>Archive code</dt><dd><span class="chip"><i class="bi bi-archive"></i><?= e($sub['archive_code']) ?></span> <span class="text-muted small">· <?= e(ucfirst($sub['visibility'])) ?> access</span></dd><?php endif; ?>
                    <?php if ($sub['check_notes'] && !$archiveOnly): ?><dt>Check notes</dt><dd><?= e($sub['check_notes']) ?></dd><?php endif; ?>
                </dl>
            </div>
        </div>

        <!-- Versions & files -->
        <div class="card-x mb-4" id="versions">
            <div class="card-head"><div><h2><?= $archiveOnly ? 'Final version' : 'Versions &amp; files' ?></h2><p class="sub"><?= count($revisions) ?> version<?= count($revisions) > 1 ? 's' : '' ?> on record</p></div>
                <?php if (count($revisions) > 1 && !$archiveOnly): ?><a class="btn btn-sm btn-light" href="<?= e(url('app/compare.php', ['id' => $id])) ?>"><i class="bi bi-layout-split"></i>Compare</a><?php endif; ?></div>
            <div class="card-body">
                <?php foreach ($revisions as $i => $v): ?>
                    <div class="version-card<?= $i === 0 ? ' latest' : '' ?>">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="vtag">v<?= (int) $v['version_no'] ?></span>
                            <b><?= $v['version_no'] == 1 ? 'Original submission' : 'Revision ' . ((int) $v['version_no'] - 1) ?></b>
                            <?php if ($v['status'] === 'final'): ?><span class="status-badge tone-success"><i class="bi bi-patch-check"></i>Final</span>
                            <?php elseif ($i === 0): ?><span class="status-badge tone-primary">Current</span>
                            <?php else: ?><span class="status-badge tone-secondary">Superseded</span><?php endif; ?>
                            <span class="ms-auto small text-muted"><?= e(fmt_datetime($v['submitted_at'])) ?> · <?= e(full_name($v)) ?></span>
                        </div>
                        <?php if ($v['change_notes'] && $v['version_no'] > 1): ?><p class="small mb-2"><b>Change notes:</b> <?= e($v['change_notes']) ?></p><?php endif; ?>
                        <?php foreach ($filesByRev[$v['id']] ?? [] as $f) echo file_row($f); ?>
                        <?php if (empty($filesByRev[$v['id']])): ?><p class="text-muted small mb-0">No files attached yet.</p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($reviews): ?>
        <!-- Reviews -->
        <div class="card-x mb-4" id="reviews">
            <div class="card-head"><div><h2>Review results</h2><p class="sub"><?= $isOwner && !$isStaff ? 'Reviewer identities are kept anonymous' : 'Submitted evaluations' ?></p></div></div>
            <div class="card-body">
                <?php foreach ($reviews as $r): $tone = ['approve' => 'success', 'minor_revisions' => 'info', 'major_revisions' => 'warning', 'reject' => 'danger'][$r['recommendation']] ?? 'secondary'; ?>
                    <div class="review-box">
                        <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
                            <span class="avatar light"><?= $isStaff || $isReviewer ? e(initials($r['first_name'], $r['last_name'])) : e(substr($reviewerAlias[$r['reviewer_user_id']], -1)) ?></span>
                            <div><b><?= e($isStaff || $isReviewer ? full_name($r) : $reviewerAlias[$r['reviewer_user_id']]) ?></b><div class="small text-muted">Version <?= (int) $r['version_no'] ?> · <?= e(fmt_datetime($r['submitted_at'])) ?></div></div>
                            <span class="ms-auto status-badge tone-<?= $tone ?>"><?= e(recommendation_label($r['recommendation'])) ?></span>
                            <span class="score-pill"><?= e(number_format((float) $r['overall_score'], 0)) ?><small>/100</small></span>
                        </div>
                        <?php if ($r['completeness_ok'] === false): ?><div class="alert alert-warning py-2 small mb-2"><i class="bi bi-exclamation-triangle"></i><div>Reviewer flagged the submission as incomplete.</div></div><?php endif; ?>
                        <p class="mb-2" style="white-space:pre-line"><?= e($r['summary']) ?></p>
                        <?php if ($r['recommendations']): ?><div class="p-3 rounded-3 mb-2" style="background:var(--warning-bg)"><b class="small d-block mb-1"><i class="bi bi-list-check me-1"></i>Recommended revisions</b><div class="small" style="white-space:pre-line"><?= e($r['recommendations']) ?></div></div><?php endif; ?>
                        <?php if (!empty($scores[$r['id']])): ?>
                            <details><summary class="small fw-semibold" style="cursor:pointer;color:var(--purple-600)">Criteria scores</summary>
                                <div class="table-responsive mt-2"><table class="table table-x table-sm"><tbody>
                                    <?php foreach ($scores[$r['id']] as $sc): ?>
                                        <tr><td><?= e($sc['name']) ?><?php if ($sc['remarks']): ?><small class="d-block text-muted"><?= e($sc['remarks']) ?></small><?php endif; ?></td><td class="text-end text-nowrap fw-bold"><?= (int) $sc['score'] ?> / <?= (int) $sc['max_score'] ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody></table></div>
                            </details>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!$archiveOnly): ?>
        <!-- Feedback thread -->
        <div class="card-x" id="feedback">
            <div class="card-head"><div><h2>Feedback &amp; comments</h2><p class="sub">Conversation between the faculty member, reviewers and IMDC</p></div></div>
            <div class="card-body">
                <?php if (!$comments): ?><p class="text-muted small">No comments yet.</p><?php endif; ?>
                <?php foreach ($comments as $c):
                    $anon = $isOwner && !$isStaff && $c['role'] === 'reviewer';
                    $name = $anon ? ($reviewerAlias[$c['uid']] ?? 'Reviewer') : full_name($c); ?>
                    <div class="comment">
                        <span class="avatar sm<?= $c['role'] === 'faculty' ? '' : ' light' ?>"><?= e($anon ? 'R' : initials($c['first_name'], $c['last_name'])) ?></span>
                        <div class="body"><div class="who"><?= e($name) ?> <span class="chip ms-1"><?= e($roleLabel[$c['role']] ?? $c['role']) ?></span><small><?= e(time_ago($c['created_at'])) ?><?= $c['version_no'] ? ' · on v' . (int) $c['version_no'] : '' ?></small></div>
                            <p><?= e($c['comment']) ?></p></div>
                    </div>
                <?php endforeach; ?>
                <?php if (can('comments.add') && $sub['status'] !== 'draft'): ?>
                    <form method="post" class="mt-3" data-validate><?= csrf_field() . $back ?>
                        <input type="hidden" name="action" value="comment">
                        <div class="field"><label class="form-label visually-hidden" for="comment">Add a comment</label>
                            <textarea class="form-control" id="comment" name="comment" rows="3" required minlength="2" maxlength="3000" placeholder="Write a comment or question…" data-label="Comment"></textarea></div>
                        <div class="text-end mt-2"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-send"></i>Post comment</button></div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ===================== RIGHT COLUMN: ACTIONS ===================== -->
    <div class="col-xl-4">
        <?php if (!$archiveOnly && AIService::enabled() && $sub['status'] !== 'draft' || ($isOwner && AIService::enabled())):
            $aiMain = db_one("SELECT f.id FROM submission_files f JOIN revisions v ON v.id = f.revision_id WHERE v.submission_id = :s AND v.version_no = :n AND f.file_role = 'main' AND (lower(f.original_name) LIKE '%.pdf' OR lower(f.original_name) LIKE '%.docx') LIMIT 1", ['s' => $id, 'n' => $sub['current_version']]);
            $aiLinks = [];
            if ($aiMain && AIService::canUse('analysis', $user)) $aiLinks[] = ['app/ai/analyze.php', ['file' => $aiMain['id']], 'file-earmark-text', $role === 'reviewer' ? 'AI document summary' : 'Analyze with AI'];
            if ($aiMain && $isOwner && AIService::canUse('writing', $user)) $aiLinks[] = ['app/ai/writing.php', ['file' => $aiMain['id']], 'spellcheck', 'AI writing assistant'];
            if ($isReviewer && !empty($myAssignment) && AIService::canUse('evaluation', $user)) $aiLinks[] = ['app/ai/evaluate.php', ['assignment' => $myAssignment['id']], 'clipboard-data', 'AI preliminary evaluation'];
            if (AIService::canUse('revision', $user) && ((int) $sub['current_version'] > 1 || ($isOwner && $sub['status'] === 'revision_required'))) $aiLinks[] = ['app/ai/revision.php', ['submission' => $id], 'arrow-left-right', $isOwner ? 'AI revision assistant' : 'AI revision comparison'];
            $tplReports = TemplateComparisonService::history($user, $id, 5);
            if ($aiLinks || $tplReports): ?>
            <div class="card-x mb-4"><div class="card-head"><div><h2><i class="bi bi-stars me-1 text-primary"></i>IMFlow AI</h2><p class="sub">Suggestions only · people decide</p></div></div><div class="card-body d-grid gap-2">
                <?php foreach ($aiLinks as [$aiHref, $aiQ, $aiIc, $aiLbl]): ?><a class="btn btn-light text-start" href="<?= e(url($aiHref, $aiQ)) ?>"><i class="bi bi-<?= e($aiIc) ?>"></i><?= e($aiLbl) ?></a><?php endforeach; ?>
                <?php if ($tplReports): ?>
                <div class="mt-2"><b class="small d-block mb-1"><i class="bi bi-clipboard2-check me-1"></i>BISU template reports</b>
                    <?php foreach ($tplReports as $tr): ?>
                    <a class="d-flex justify-content-between small py-1" href="<?= e(url('app/ai/report.php', ['id' => $tr['public_id']])) ?>"><span><?= e(($tr['template_name'] ?? 'Template') . ' v' . ($tr['version_label'] ?? '?')) ?><?= $tr['is_demo'] ? ' (demo)' : '' ?></span><span class="text-muted"><?= e(time_ago($tr['created_at'])) ?></span></a>
                    <?php endforeach; ?>
                    <span class="d-block small text-muted">Preliminary checks only. Official evaluation stays with IMDC reviewers.</span></div>
                <?php endif; ?>
            </div></div>
        <?php endif; endif; ?>
        <?php if ($isOwner && $sub['status'] === 'draft'): ?>
            <div class="card-x mb-4"><div class="card-head"><h2>Draft actions</h2></div><div class="card-body d-grid gap-2">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="submit">
                    <button class="btn btn-primary w-100" data-confirm="Submit this material to IMDC? It will be locked until IMDC returns it."><i class="bi bi-send"></i>Submit to IMDC</button></form>
                <a class="btn btn-light" href="<?= e(url('app/submission-new.php', ['id' => $id])) ?>"><i class="bi bi-pencil"></i>Edit draft</a>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_draft">
                    <button class="btn btn-link text-danger w-100" data-confirm="Delete this draft and its files permanently? This cannot be undone."><i class="bi bi-trash"></i>Delete draft</button></form>
            </div></div>
        <?php endif; ?>

        <?php if (can('submissions.check') && in_array($sub['status'], ['submitted', 'resubmitted'], true)): ?>
            <div class="card-x mb-4"><div class="card-head"><div><h2>Completeness check</h2><p class="sub">Step 2 · IMDC staff</p></div></div><div class="card-body">
                <p class="small text-muted">Open the check to confirm the files and details are complete before review.</p>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="start_check">
                    <button class="btn btn-primary w-100"><i class="bi bi-search"></i>Start completeness check</button></form>
                <?php if ($sub['status'] === 'resubmitted'): ?><p class="small text-muted mt-3 mb-0">For a minor revision you can also re-assign a reviewer or record a decision directly below.</p><?php endif; ?>
            </div></div>
        <?php endif; ?>

        <?php if (can('submissions.check') && $sub['status'] === 'initial_checking'): ?>
            <div class="card-x mb-4"><div class="card-head"><div><h2>Completeness check</h2><p class="sub">Record the result</p></div></div><div class="card-body">
                <form method="post" data-validate><?= csrf_field() ?><input type="hidden" name="action" value="finish_check">
                    <ul class="small text-muted ps-3">
                        <li>Main file opens and is the complete material</li><li>Course, AY and semester are correct</li><li>Required supporting documents are attached</li><li>Follows the IMDC template</li>
                    </ul>
                    <div class="rec-options mb-3" style="grid-template-columns:1fr">
                        <input type="radio" name="result" id="rc1" value="complete" required checked><label for="rc1"><i class="bi bi-check-circle text-success"></i>Complete — ready for reviewer</label>
                        <input type="radio" name="result" id="rc2" value="incomplete"><label for="rc2"><i class="bi bi-arrow-return-left text-warning"></i>Incomplete — return to faculty</label>
                    </div>
                    <div class="field mb-3"><label class="form-label" for="notes">Notes <span class="text-muted fw-normal">(required when returning)</span></label>
                        <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000" placeholder="e.g. Please attach the course syllabus."></textarea></div>
                    <button class="btn btn-primary w-100" type="submit" data-loading="Saving…">Save check result</button>
                </form>
            </div></div>
        <?php endif; ?>

        <?php if (can('assignments.manage') && in_array($sub['status'], ['awaiting_assignment', 'resubmitted', 'under_review'], true)): ?>
            <div class="card-x mb-4" id="assign"><div class="card-head"><div><h2>Reviewer assignment</h2><p class="sub">Current version v<?= (int) $sub['current_version'] ?></p></div></div><div class="card-body">
                <?php if (!$availableReviewers): ?>
                    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i><div>No active reviewers. <a href="<?= e(url('app/admin/reviewers.php')) ?>">Add reviewers</a> first.</div></div>
                <?php else: ?>
                    <form method="post" data-validate><?= csrf_field() ?><input type="hidden" name="action" value="assign">
                        <div class="field mb-3"><label class="form-label" for="reviewer_id">Reviewer<span class="req">*</span></label>
                            <select class="form-select" id="reviewer_id" name="reviewer_id" required>
                                <option value="">Select reviewer…</option>
                                <?php foreach ($availableReviewers as $r): $full = $r['load'] >= $r['max_load']; ?>
                                    <option value="<?= (int) $r['id'] ?>"><?= e(full_name($r)) ?> (<?= e($r['dept'] ?? '—') ?>) — <?= (int) $r['load'] ?>/<?= (int) $r['max_load'] ?> open<?= $full ? ' · at capacity' : '' ?></option>
                                <?php endforeach; ?>
                            </select></div>
                        <div class="field mb-3"><label class="form-label" for="due_date">Due date</label>
                            <input class="form-control" type="date" id="due_date" name="due_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+' . (int) setting('review_due_days', 14) . ' days')) ?>"></div>
                        <div class="field mb-3"><label class="form-label" for="anotes">Note to reviewer</label>
                            <textarea class="form-control" id="anotes" name="notes" rows="2" maxlength="1000" placeholder="Optional focus areas"></textarea></div>
                        <button class="btn btn-primary w-100" type="submit" data-loading="Assigning…"><i class="bi bi-person-plus"></i>Assign reviewer</button>
                    </form>
                <?php endif; ?>
            </div></div>
        <?php endif; ?>

        <?php if ($assignments): ?>
            <div class="card-x mb-4"><div class="card-head"><h2>Assignments</h2></div><div class="card-body">
                <?php foreach ($assignments as $a):
                    $tone = ['assigned' => 'purple', 'in_progress' => 'info', 'completed' => 'success', 'cancelled' => 'secondary'][$a['status']]; ?>
                    <div class="d-flex align-items-center gap-2 py-2 border-bottom">
                        <span class="avatar sm light"><?= e(initials($a['first_name'], $a['last_name'])) ?></span>
                        <div class="flex-grow-1 small"><b><?= e(full_name($a)) ?></b> · v<?= (int) $a['version_no'] ?><br>
                            <span class="text-muted">Due <?= e(fmt_date($a['due_date'])) ?><?= $a['recommendation'] ? ' · ' . e(recommendation_label($a['recommendation'])) : '' ?></span></div>
                        <span class="status-badge tone-<?= $tone ?>"><?= e(ucwords(str_replace('_', ' ', $a['status']))) ?></span>
                        <?php if (in_array($a['status'], ['assigned', 'in_progress'], true) && can('assignments.manage')): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_assignment"><input type="hidden" name="assignment_id" value="<?= (int) $a['id'] ?>">
                                <button class="btn btn-sm btn-link text-danger p-0" title="Cancel assignment" aria-label="Cancel assignment" data-confirm="Cancel this reviewer's assignment?"><i class="bi bi-x-circle"></i></button></form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div></div>
        <?php endif; ?>

        <?php if (can('approvals.decide') && in_array($sub['status'], ['under_review', 'resubmitted'], true)): ?>
            <div class="card-x mb-4" id="decision"><div class="card-head"><div><h2>Final decision</h2><p class="sub">Authorized personnel only</p></div></div><div class="card-body">
                <?php if (!$hasSubmittedReview): ?>
                    <p class="small text-muted mb-0"><i class="bi bi-hourglass-split me-1"></i>Available once at least one review has been submitted.</p>
                <?php else: ?>
                    <?php if ($openOnCurrent): ?><div class="alert alert-info small py-2"><i class="bi bi-info-circle"></i><div><?= $openOnCurrent ?> review(s) on the current version are still open. Deciding now cancels them.</div></div><?php endif; ?>
                    <form method="post" data-validate><?= csrf_field() ?><input type="hidden" name="action" value="decide">
                        <div class="rec-options mb-3" style="grid-template-columns:1fr">
                            <input type="radio" name="decision" id="d1" value="approved" required><label for="d1"><i class="bi bi-patch-check text-success"></i>Approved</label>
                            <input type="radio" name="decision" id="d2" value="approved_minor"><label for="d2"><i class="bi bi-check2-circle text-info"></i>Approved with Minor Revisions</label>
                            <input type="radio" name="decision" id="d3" value="major_revisions"><label for="d3"><i class="bi bi-arrow-repeat text-warning"></i>Requires Major Revisions</label>
                            <input type="radio" name="decision" id="d4" value="rejected"><label for="d4"><i class="bi bi-x-octagon text-danger"></i>Rejected</label>
                        </div>
                        <div class="field mb-3"><label class="form-label" for="remarks">Remarks</label>
                            <textarea class="form-control" id="remarks" name="remarks" rows="3" maxlength="3000" placeholder="Required unless approved. Shared with the faculty member."></textarea></div>
                        <button class="btn btn-primary w-100" type="submit" data-confirm="Record this final decision? The faculty member will be notified immediately."><i class="bi bi-check2-square"></i>Record decision</button>
                    </form>
                <?php endif; ?>
            </div></div>
        <?php endif; ?>

        <?php if (can('archive.manage') && $sub['status'] === 'approved'): ?>
            <div class="card-x mb-4"><div class="card-head"><div><h2>Archive material</h2><p class="sub">Store the approved final version</p></div></div><div class="card-body">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="archive">
                    <label class="form-label" for="visibility">Who can view the archived copy?</label>
                    <select class="form-select mb-3" id="visibility" name="visibility">
                        <option value="campus">All campus users</option>
                        <option value="department">Same department only</option>
                        <option value="restricted">Restricted (author &amp; IMDC only)</option>
                    </select>
                    <button class="btn btn-primary w-100" data-confirm="Archive this approved material? The final version will be locked."><i class="bi bi-archive"></i>Archive now</button>
                </form>
            </div></div>
        <?php endif; ?>

        <?php if ($approvals): ?>
            <div class="card-x mb-4"><div class="card-head"><h2>Decisions</h2></div><div class="card-body">
                <?php foreach ($approvals as $a): [$label, $tone] = decision_meta($a['decision']); ?>
                    <div class="mb-3"><span class="status-badge tone-<?= $tone ?>"><?= e($label) ?></span>
                        <div class="small text-muted mt-1">v<?= (int) $a['version_no'] ?> · <?= e(full_name($a)) ?> · <?= e(fmt_datetime($a['decided_at'])) ?></div>
                        <?php if ($a['remarks']): ?><p class="small mb-0 mt-1"><?= e($a['remarks']) ?></p><?php endif; ?></div>
                <?php endforeach; ?>
            </div></div>
        <?php endif; ?>

        <?php if ($history): ?>
            <div class="card-x"><div class="card-head"><h2>Status history</h2></div><div class="card-body">
                <ul class="timeline">
                    <?php foreach ($history as $h): $m = status_meta($h['to_status']); ?>
                        <li><span class="dot tone-<?= e($m['tone']) ?>"><i class="bi bi-<?= e($m['icon']) ?>"></i></span>
                            <b><?= e($m['label']) ?></b>
                            <?php if ($h['remarks']): ?><p><?= e($h['remarks']) ?></p><?php endif; ?>
                            <small><?= e(fmt_datetime($h['created_at'])) ?><?= $h['first_name'] ? ' · ' . e(($isOwner && !$isStaff && $h['changer_role'] === 'reviewer') ? 'Reviewer' : full_name($h)) : '' ?></small></li>
                    <?php endforeach; ?>
                </ul>
            </div></div>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
