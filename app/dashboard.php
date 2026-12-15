<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$role = $user['role'];
$uid = (int) $user['id'];

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$useCharts = true;
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

/* ---------------------------------------------------------------- FACULTY */
if ($role === 'faculty') {
    $counts = db_one("SELECT count(*) AS total,
            count(*) FILTER (WHERE s.status IN ('draft','submitted','initial_checking','awaiting_assignment','resubmitted')) AS pending,
            count(*) FILTER (WHERE s.status = 'under_review') AS review,
            count(*) FILTER (WHERE s.status = 'revision_required') AS revision,
            count(*) FILTER (WHERE s.status IN ('approved','archived')) AS approved,
            count(*) FILTER (WHERE s.status = 'draft') AS drafts
        FROM submissions s JOIN instructional_materials m ON m.id = s.material_id WHERE m.faculty_id = :u", ['u' => $uid]);
    $attention = db_all(submission_select_sql() . " WHERE m.faculty_id = :u AND s.status IN ('revision_required','draft') ORDER BY s.updated_at DESC LIMIT 5", ['u' => $uid]);
    $active = db_all(submission_select_sql() . " WHERE m.faculty_id = :u AND s.status NOT IN ('archived','rejected') ORDER BY s.updated_at DESC LIMIT 6", ['u' => $uid]);
    $activity = db_all("SELECT h.*, m.title, s.id AS sid, u.first_name, u.last_name FROM submission_status_history h
        JOIN submissions s ON s.id = h.submission_id JOIN instructional_materials m ON m.id = s.material_id
        LEFT JOIN users u ON u.id = h.changed_by WHERE m.faculty_id = :u ORDER BY h.created_at DESC LIMIT 8", ['u' => $uid]);
    $byStatus = db_all("SELECT s.status, count(*) AS n FROM submissions s JOIN instructional_materials m ON m.id = s.material_id
        WHERE m.faculty_id = :u GROUP BY s.status", ['u' => $uid]);
    $pageActions = '<a class="btn btn-primary" href="' . e(url('app/submission-new.php')) . '"><i class="bi bi-plus-lg"></i>New submission</a>';
}

/* --------------------------------------------------------------- REVIEWER */
if ($role === 'reviewer') {
    $rv = reviewer_record($uid);
    $rid = (int) ($rv['id'] ?? 0);
    $counts = db_one("SELECT count(*) FILTER (WHERE ra.status <> 'cancelled') AS assigned,
            count(*) FILTER (WHERE ra.status IN ('assigned','in_progress')) AS pending,
            count(*) FILTER (WHERE ra.status = 'completed') AS completed,
            count(*) FILTER (WHERE ra.status IN ('assigned','in_progress') AND ra.due_date < current_date) AS overdue
        FROM reviewer_assignments ra WHERE ra.reviewer_id = :r", ['r' => $rid]);
    $counts['revisions'] = (int) db_val("SELECT count(*) FROM reviews WHERE reviewer_id = :r AND status = 'submitted' AND recommendation IN ('minor_revisions','major_revisions')", ['r' => $rid]);
    $pending = db_all("SELECT ra.*, m.title, m.course_code, d.code AS dept, v.version_no, mt.name AS mtype, rv.status AS review_status
        FROM reviewer_assignments ra JOIN submissions s ON s.id = ra.submission_id JOIN instructional_materials m ON m.id = s.material_id
        JOIN departments d ON d.id = m.department_id JOIN material_types mt ON mt.id = m.material_type_id
        JOIN revisions v ON v.id = ra.revision_id LEFT JOIN reviews rv ON rv.assignment_id = ra.id
        WHERE ra.reviewer_id = :r AND ra.status IN ('assigned','in_progress') ORDER BY ra.due_date NULLS LAST LIMIT 8", ['r' => $rid]);
    $recent = db_all("SELECT rv.*, m.title, v.version_no FROM reviews rv JOIN submissions s ON s.id = rv.submission_id
        JOIN instructional_materials m ON m.id = s.material_id JOIN revisions v ON v.id = rv.revision_id
        WHERE rv.reviewer_id = :r AND rv.status = 'submitted' ORDER BY rv.submitted_at DESC LIMIT 6", ['r' => $rid]);
    $recDist = db_all("SELECT recommendation, count(*) AS n FROM reviews WHERE reviewer_id = :r AND status = 'submitted' GROUP BY recommendation", ['r' => $rid]);
}

/* ---------------------------------------------------------- ADMIN / STAFF */
if (in_array($role, ['admin', 'staff'], true)) {
    $counts = db_one("SELECT
        (SELECT count(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'faculty' AND u.status = 'active') AS faculty,
        (SELECT count(*) FROM users WHERE status = 'pending') AS pending_users,
        (SELECT count(*) FROM submissions WHERE status <> 'draft') AS total,
        (SELECT count(*) FROM submissions WHERE status = 'under_review') AS reviewing,
        (SELECT count(*) FROM submissions WHERE status IN ('submitted','resubmitted','initial_checking')) AS to_check,
        (SELECT count(*) FROM submissions WHERE status = 'awaiting_assignment') AS to_assign,
        (SELECT count(*) FROM submissions WHERE status = 'approved') AS approved,
        (SELECT count(*) FROM submissions WHERE status = 'revision_required') AS returned,
        (SELECT count(*) FROM submissions WHERE status = 'archived') AS archived");
    $queue = db_all(submission_select_sql() . " WHERE s.status IN ('submitted','resubmitted','initial_checking','awaiting_assignment','approved')
        ORDER BY CASE s.status WHEN 'resubmitted' THEN 0 WHEN 'submitted' THEN 1 WHEN 'initial_checking' THEN 2 WHEN 'awaiting_assignment' THEN 3 ELSE 4 END, s.updated_at LIMIT 7");
    $ready = db_all(submission_select_sql() . " WHERE s.status IN ('under_review','resubmitted')
        AND EXISTS (SELECT 1 FROM reviews r WHERE r.submission_id = s.id AND r.status = 'submitted')
        AND NOT EXISTS (SELECT 1 FROM reviewer_assignments ra JOIN revisions v ON v.id = ra.revision_id
                        WHERE ra.submission_id = s.id AND v.version_no = s.current_version AND ra.status IN ('assigned','in_progress'))
        ORDER BY s.updated_at LIMIT 5");
    $activity = db_all("SELECT l.*, u.first_name, u.last_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
        WHERE l.action NOT IN ('auth.login','auth.logout','file.downloaded','security.csrf_failed','auth.login_failed')
        ORDER BY l.created_at DESC LIMIT 8");
    $monthly = db_all("SELECT to_char(d, 'Mon YY') AS label,
            (SELECT count(*) FROM submissions s WHERE date_trunc('month', s.submitted_at) = d) AS submitted,
            (SELECT count(*) FROM approvals a WHERE a.decision = 'approved' AND date_trunc('month', a.decided_at) = d) AS approved
        FROM generate_series(date_trunc('month', now()) - interval '11 months', date_trunc('month', now()), interval '1 month') d ORDER BY d");
    $byStatus = db_all("SELECT status, count(*) AS n FROM submissions WHERE status <> 'draft' GROUP BY status");
    $byDept = db_all("SELECT d.code, count(s.id) FILTER (WHERE s.status <> 'draft') AS total,
            count(s.id) FILTER (WHERE s.status IN ('approved','archived')) AS approved
        FROM departments d LEFT JOIN instructional_materials m ON m.department_id = d.id LEFT JOIN submissions s ON s.material_id = m.id
        WHERE d.is_active GROUP BY d.code ORDER BY d.code");
}

require APP_ROOT . '/includes/layout/app_top.php';
?>

<div class="welcome mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2><?= e($greeting) ?>, <?= e($user['first_name']) ?>.</h2>
            <p><?php
                if ($role === 'faculty') {
                    echo $counts['revision'] ? 'You have ' . (int) $counts['revision'] . ' material(s) waiting for your revision.' : 'Here is where your instructional materials stand today.';
                } elseif ($role === 'reviewer') {
                    echo $counts['pending'] ? 'You have ' . (int) $counts['pending'] . ' review(s) waiting' . ($counts['overdue'] ? ', ' . (int) $counts['overdue'] . ' overdue.' : '.') : 'No pending reviews. Nice work!';
                } else {
                    echo (int) ($counts['to_check'] + $counts['to_assign']) . ' submission(s) need IMDC action' . (count($ready) && $role === 'admin' ? ' and ' . count($ready) . ' are ready for a decision.' : '.');
                }
            ?></p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($role === 'faculty'): ?>
                <a class="btn btn-primary" href="<?= e(url('app/submission-new.php')) ?>"><i class="bi bi-plus-lg"></i>New submission</a>
            <?php elseif ($role === 'reviewer'): ?>
                <a class="btn btn-primary" href="<?= e(url('app/reviews.php', ['tab' => 'pending'])) ?>"><i class="bi bi-hourglass-split"></i>Open pending reviews</a>
            <?php else: ?>
                <a class="btn btn-primary" href="<?= e(url('app/submissions.php', ['queue' => 'action'])) ?>"><i class="bi bi-lightning-charge"></i>Open action queue</a>
                <?php if ($counts['pending_users']): ?><a class="btn btn-ghost-light" href="<?= e(url('app/admin/users.php', ['role' => 'faculty', 'status' => 'pending'])) ?>"><i class="bi bi-person-check"></i><?= (int) $counts['pending_users'] ?> to verify</a><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($role === 'faculty'): ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl"><?= stat_card('Total submissions', $counts['total'], 'folder2-open', 'primary', $counts['drafts'] ? $counts['drafts'] . ' draft(s)' : 'All time', url('app/submissions.php')) ?></div>
        <div class="col-6 col-xl"><?= stat_card('Pending', $counts['pending'], 'hourglass-split', 'purple', 'Waiting on IMDC', url('app/submissions.php', ['group' => 'pending'])) ?></div>
        <div class="col-6 col-xl"><?= stat_card('Under review', $counts['review'], 'eyeglasses', 'info', 'With reviewers', url('app/submissions.php', ['status' => 'under_review'])) ?></div>
        <div class="col-6 col-xl"><?= stat_card('For revision', $counts['revision'], 'arrow-repeat', 'warning', 'Needs your action', url('app/submissions.php', ['status' => 'revision_required'])) ?></div>
        <div class="col-12 col-xl"><?= stat_card('Approved', $counts['approved'], 'patch-check', 'success', 'Including archived', url('app/submissions.php', ['group' => 'approved'])) ?></div>
    </div>
    <?= ai_dashboard_section($user) ?>

    <div class="row g-4">
        <div class="col-xl-8">
            <?php if ($attention): ?>
                <div class="card-x mb-4">
                    <div class="card-head"><div><h2><i class="bi bi-exclamation-circle text-warning me-1"></i>Needs your attention</h2><p class="sub">Drafts to finish and materials returned for revision</p></div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive"><table class="table table-x">
                            <tbody>
                            <?php foreach ($attention as $s): ?>
                                <tr>
                                    <td class="title-cell"><a href="<?= e(submission_link((int) $s['id'])) ?>"><?= e($s['title']) ?></a><small><?= e($s['reference_no']) ?> · <?= e($s['course_code']) ?> · v<?= (int) $s['current_version'] ?></small></td>
                                    <td><?= status_badge($s['status']) ?></td>
                                    <td class="text-end">
                                        <?php if ($s['status'] === 'revision_required'): ?>
                                            <a class="btn btn-sm btn-primary" href="<?= e(url('app/revise.php', ['id' => $s['id']])) ?>"><i class="bi bi-upload"></i>Upload revision</a>
                                        <?php else: ?>
                                            <a class="btn btn-sm btn-light" href="<?= e(submission_link((int) $s['id'])) ?>">Continue draft</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card-x">
                <div class="card-head"><div><h2>Submission progress</h2><p class="sub">Where each active material is in the IMDC workflow</p></div><a class="btn btn-sm btn-light" href="<?= e(url('app/submissions.php')) ?>">View all</a></div>
                <div class="card-body">
                    <?php if (!$active): ?>
                        <?= empty_state('No active submissions', 'Start your first instructional material submission — you can save it as a draft.', 'folder-plus',
                            '<a class="btn btn-primary" href="' . e(url('app/submission-new.php')) . '"><i class="bi bi-plus-lg"></i>New submission</a>') ?>
                    <?php endif; ?>
                    <?php foreach ($active as $i => $s): ?>
                        <div class="<?= $i ? 'border-top pt-3 mt-3' : '' ?>">
                            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start mb-1">
                                <div><a class="fw-bold text-body" href="<?= e(submission_link((int) $s['id'])) ?>"><?= e($s['title']) ?></a>
                                    <div class="small text-muted"><?= e($s['material_type']) ?> · <?= e($s['course_code']) ?> · updated <?= e(time_ago($s['updated_at'])) ?></div></div>
                                <?= status_badge($s['status']) ?>
                            </div>
                            <?= tracker_html($s) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card-x mb-4">
                <div class="card-head"><h2>My materials by status</h2></div>
                <div class="card-body">
                    <?php if (!$byStatus): ?><p class="text-muted small mb-0">Your chart appears after your first submission.</p><?php else: ?>
                        <div class="chart-box sm"><canvas data-chart="chart-status" aria-label="Submissions by status" role="img"></canvas></div>
                        <?= json_data('chart-status', ['type' => 'doughnut', 'data' => ['labels' => array_map(fn($r) => status_meta($r['status'])['label'], $byStatus), 'datasets' => [['data' => array_map('intval', array_column($byStatus, 'n'))]]]]) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-x">
                <div class="card-head"><h2>Recent activity</h2></div>
                <div class="card-body">
                    <?php if (!$activity): ?><p class="text-muted small mb-0">No activity yet.</p><?php endif; ?>
                    <ul class="timeline">
                        <?php foreach ($activity as $a): $m = status_meta($a['to_status']); ?>
                            <li><span class="dot tone-<?= e($m['tone']) ?>"><i class="bi bi-<?= e($m['icon']) ?>"></i></span>
                                <b><?= e($m['label']) ?></b> <a class="small" href="<?= e(submission_link((int) $a['sid'])) ?>">· <?= e(mb_strimwidth($a['title'], 0, 40, '…')) ?></a>
                                <?php if ($a['remarks']): ?><p><?= e(mb_strimwidth($a['remarks'], 0, 90, '…')) ?></p><?php endif; ?>
                                <small><?= e(time_ago($a['created_at'])) ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($role === 'reviewer'): ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl"><?= stat_card('Assigned materials', $counts['assigned'], 'inboxes', 'primary', 'All time', url('app/reviews.php')) ?></div>
        <div class="col-6 col-xl"><?= stat_card('Pending reviews', $counts['pending'], 'hourglass-split', 'purple', $counts['overdue'] ? $counts['overdue'] . ' overdue' : 'On schedule', url('app/reviews.php', ['tab' => 'pending'])) ?></div>
        <div class="col-6 col-xl"><?= stat_card('Completed reviews', $counts['completed'], 'check2-square', 'success', 'Submitted', url('app/reviews.php', ['tab' => 'completed'])) ?></div>
        <div class="col-6 col-xl"><?= stat_card('Revision requests', $counts['revisions'], 'arrow-repeat', 'warning', 'Minor or major') ?></div>
    </div>
    <?= ai_dashboard_section($user) ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-x">
                <div class="card-head"><div><h2>Pending reviews</h2><p class="sub">Sorted by due date</p></div><a class="btn btn-sm btn-light" href="<?= e(url('app/reviews.php', ['tab' => 'pending'])) ?>">View all</a></div>
                <div class="card-body p-0">
                    <?php if (!$pending): ?>
                        <?= empty_state('You are all caught up', 'New assignments from IMDC will appear here and in your notifications.', 'cup-hot') ?>
                    <?php else: ?>
                        <div class="table-responsive"><table class="table table-x">
                            <thead><tr><th>Material</th><th>Version</th><th>Due</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($pending as $p): $over = $p['due_date'] && strtotime($p['due_date']) < strtotime('today'); ?>
                                <tr>
                                    <td class="title-cell"><a href="<?= e(url('app/review.php', ['assignment' => $p['id']])) ?>"><?= e($p['title']) ?></a><small><?= e($p['mtype']) ?> · <?= e($p['course_code']) ?> · <?= e($p['dept']) ?></small></td>
                                    <td><span class="vtag">v<?= (int) $p['version_no'] ?></span></td>
                                    <td class="<?= $over ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($p['due_date'])) ?><?= $over ? '<br><small>Overdue</small>' : '' ?></td>
                                    <td><?= $p['review_status'] === 'draft' ? '<span class="status-badge tone-info"><i class="bi bi-pencil"></i>Draft saved</span>' : '<span class="status-badge tone-purple"><i class="bi bi-hourglass"></i>Not started</span>' ?></td>
                                    <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= e(url('app/review.php', ['assignment' => $p['id']])) ?>"><?= $p['review_status'] === 'draft' ? 'Continue' : 'Start review' ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card-x mb-4">
                <div class="card-head"><h2>My recommendations</h2></div>
                <div class="card-body">
                    <?php if (!$recDist): ?><p class="text-muted small mb-0">Appears after your first completed review.</p><?php else: ?>
                        <div class="chart-box sm"><canvas data-chart="chart-rec" role="img" aria-label="Recommendations"></canvas></div>
                        <?= json_data('chart-rec', ['type' => 'doughnut', 'data' => ['labels' => array_map(fn($r) => recommendation_label($r['recommendation']), $recDist), 'datasets' => [['data' => array_map('intval', array_column($recDist, 'n'))]]]]) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-x">
                <div class="card-head"><h2>Recent review activity</h2></div>
                <div class="card-body">
                    <?php if (!$recent): ?><p class="text-muted small mb-0">No completed reviews yet.</p><?php endif; ?>
                    <ul class="timeline">
                        <?php foreach ($recent as $r): ?>
                            <li><span class="dot tone-success"><i class="bi bi-check2"></i></span><b><?= e(recommendation_label($r['recommendation'])) ?></b> · <?= e(number_format((float) $r['overall_score'], 0)) ?>/100
                                <p><?= e(mb_strimwidth($r['title'], 0, 60, '…')) ?> (v<?= (int) $r['version_no'] ?>)</p><small><?= e(time_ago($r['submitted_at'])) ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>

<?php else: /* admin & staff */ ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-4"><?= stat_card('Registered faculty', $counts['faculty'], 'people', 'primary', $counts['pending_users'] ? $counts['pending_users'] . ' awaiting verification' : 'All verified', url('app/admin/users.php', ['role' => 'faculty'])) ?></div>
        <div class="col-6 col-lg-4"><?= stat_card('Total submissions', $counts['total'], 'folder2-open', 'dark', 'Excluding drafts', url('app/submissions.php')) ?></div>
        <div class="col-6 col-lg-4"><?= stat_card('Pending reviews', $counts['reviewing'], 'eyeglasses', 'info', ($counts['to_check'] + $counts['to_assign']) . ' to check/assign', url('app/submissions.php', ['status' => 'under_review'])) ?></div>
        <div class="col-6 col-lg-4"><?= stat_card('Approved', $counts['approved'], 'patch-check', 'success', 'Awaiting archive', url('app/submissions.php', ['status' => 'approved'])) ?></div>
        <div class="col-6 col-lg-4"><?= stat_card('Returned', $counts['returned'], 'arrow-repeat', 'warning', 'For revision', url('app/submissions.php', ['status' => 'revision_required'])) ?></div>
        <div class="col-6 col-lg-4"><?= stat_card('Archived', $counts['archived'], 'archive', 'purple', 'In IM archive', url('app/archive.php')) ?></div>
    </div>
    <?= ai_dashboard_section($user) ?>

    <div class="row g-4 mb-4">
        <div class="col-xl-8">
            <div class="card-x h-100">
                <div class="card-head"><div><h2>Submission statistics</h2><p class="sub">Submitted vs approved, last 12 months</p></div>
                    <?php if (can('reports.view')): ?><a class="btn btn-sm btn-light" href="<?= e(url('app/admin/reports.php')) ?>"><i class="bi bi-bar-chart-line"></i>Reports</a><?php endif; ?></div>
                <div class="card-body"><div class="chart-box"><canvas data-chart="chart-monthly" role="img" aria-label="Monthly submissions"></canvas></div></div>
                <?= json_data('chart-monthly', ['type' => 'line', 'data' => ['labels' => array_column($monthly, 'label'), 'datasets' => [
                    ['label' => 'Submitted', 'data' => array_map('intval', array_column($monthly, 'submitted')), 'color' => '#7955D9'],
                    ['label' => 'Approved', 'data' => array_map('intval', array_column($monthly, 'approved')), 'color' => '#1E9E6A', 'fill' => false],
                ]]]) ?>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card-x h-100">
                <div class="card-head"><h2>By status</h2></div>
                <div class="card-body">
                    <?php if (!$byStatus): ?><p class="text-muted small">No submissions yet.</p><?php else: ?>
                        <div class="chart-box sm"><canvas data-chart="chart-status" role="img" aria-label="Submissions by status"></canvas></div>
                        <?= json_data('chart-status', ['type' => 'doughnut', 'options' => ['plugins' => ['legend' => ['display' => false]]], 'data' => ['labels' => array_map(fn($r) => status_meta($r['status'])['label'], $byStatus), 'datasets' => [['data' => array_map('intval', array_column($byStatus, 'n'))]]]]) ?>
                        <ul class="legend-list mt-3">
                            <?php $pal = ['#7955D9', '#0B1738', '#2F74D0', '#1E9E6A', '#B7791F', '#D64545', '#9675EB', '#6B7A99', '#3FB7C6', '#C9A7F5'];
                            foreach ($byStatus as $i => $r): ?>
                                <li><i style="background:<?= $pal[$i % 10] ?>"></i><?= e(status_meta($r['status'])['label']) ?><b><?= (int) $r['n'] ?></b></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <?php if ($role === 'admin' && $ready): ?>
                <div class="card-x mb-4">
                    <div class="card-head"><div><h2><i class="bi bi-patch-check text-success me-1"></i>Ready for final decision</h2><p class="sub">All assigned reviews are in</p></div><a class="btn btn-sm btn-light" href="<?= e(url('app/approvals.php')) ?>">Approvals</a></div>
                    <div class="card-body p-0"><div class="table-responsive"><table class="table table-x"><tbody>
                        <?php foreach ($ready as $s): ?>
                            <tr><td class="title-cell"><a href="<?= e(submission_link((int) $s['id'])) ?>"><?= e($s['title']) ?></a><small><?= e(full_name($s, 'faculty_')) ?> · <?= e($s['department_code']) ?> · v<?= (int) $s['current_version'] ?></small></td>
                                <td><?= status_badge($s['status']) ?></td>
                                <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= e(submission_link((int) $s['id'])) ?>#decision">Decide</a></td></tr>
                        <?php endforeach; ?>
                    </tbody></table></div></div>
                </div>
            <?php endif; ?>
            <div class="card-x mb-4">
                <div class="card-head"><div><h2>Workflow queue</h2><p class="sub">Submissions waiting on IMDC action</p></div><a class="btn btn-sm btn-light" href="<?= e(url('app/submissions.php', ['queue' => 'action'])) ?>">View all</a></div>
                <div class="card-body p-0">
                    <?php if (!$queue): ?><?= empty_state('Queue is clear', 'New and resubmitted materials will show up here.', 'check2-all') ?><?php else: ?>
                    <div class="table-responsive"><table class="table table-x">
                        <thead><tr><th>Material</th><th>Faculty</th><th>Status</th><th>Waiting</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($queue as $s): ?>
                            <tr>
                                <td class="title-cell"><a href="<?= e(submission_link((int) $s['id'])) ?>"><?= e($s['title']) ?></a><small><?= e($s['reference_no']) ?> · <?= e($s['material_type']) ?> · v<?= (int) $s['current_version'] ?></small></td>
                                <td><?= e(full_name($s, 'faculty_')) ?><br><small class="text-muted"><?= e($s['department_code']) ?></small></td>
                                <td><?= status_badge($s['status']) ?></td>
                                <td class="text-muted small"><?= e(time_ago($s['updated_at'])) ?></td>
                                <td class="text-end"><a class="btn btn-sm btn-light" href="<?= e(submission_link((int) $s['id'])) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-x">
                <div class="card-head"><div><h2>Department performance</h2><p class="sub">Submitted vs approved by department</p></div></div>
                <div class="card-body"><div class="chart-box sm"><canvas data-chart="chart-dept" role="img" aria-label="Department performance"></canvas></div></div>
                <?= json_data('chart-dept', ['type' => 'bar', 'data' => ['labels' => array_column($byDept, 'code'), 'datasets' => [
                    ['label' => 'Submitted', 'data' => array_map('intval', array_column($byDept, 'total')), 'color' => '#0B1738'],
                    ['label' => 'Approved', 'data' => array_map('intval', array_column($byDept, 'approved')), 'color' => '#9675EB'],
                ]]]) ?>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card-x">
                <div class="card-head"><h2>Recent system activity</h2><?php if (can('audit.view')): ?><a class="btn btn-sm btn-light" href="<?= e(url('app/admin/audit-logs.php')) ?>">Audit logs</a><?php endif; ?></div>
                <div class="card-body">
                    <?php if (!$activity): ?><p class="text-muted small mb-0">No activity yet.</p><?php endif; ?>
                    <ul class="timeline">
                        <?php foreach ($activity as $a): ?>
                            <li><span class="dot tone-primary"><i class="bi bi-activity"></i></span>
                                <b><?= e($a['first_name'] ? full_name($a) : 'System') ?></b>
                                <p><?= e(activity_label($a['action'])) ?><?php
                                    $d = $a['details'] ? json_decode($a['details'], true) : [];
                                    if ($a['action'] === 'submission.status' && $d) echo ' → ' . e(status_meta($d['to'] ?? '')['label']);
                                    if ($a['entity_type'] === 'submission' && $a['entity_id']) echo ' · <a href="' . e(submission_link((int) $a['entity_id'])) . '">#' . (int) $a['entity_id'] . '</a>';
                                ?></p><small><?= e(time_ago($a['created_at'])) ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require APP_ROOT . '/includes/layout/app_bottom.php';
