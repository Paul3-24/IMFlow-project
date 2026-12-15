<?php
/**
 * Reviewer: assigned materials, pending and completed reviews.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_perm('reviews.perform');
$rv = reviewer_record((int) $user['id']);
$rid = (int) ($rv['id'] ?? 0);

$tab = in_array($_GET['tab'] ?? '', ['pending', 'completed'], true) ? $_GET['tab'] : 'all';
$where = ["ra.reviewer_id = :r", "ra.status <> 'cancelled'"];
$params = ['r' => $rid];
if ($tab === 'pending') $where[] = "ra.status IN ('assigned','in_progress')";
if ($tab === 'completed') $where[] = "ra.status = 'completed'";
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = '(m.title ILIKE :q OR m.course_code ILIKE :q OR m.course_title ILIKE :q)';
    $params['q'] = "%$q%";
}
$from = ' FROM reviewer_assignments ra JOIN submissions s ON s.id = ra.submission_id JOIN instructional_materials m ON m.id = s.material_id
    JOIN departments d ON d.id = m.department_id JOIN material_types mt ON mt.id = m.material_type_id JOIN revisions v ON v.id = ra.revision_id
    LEFT JOIN reviews rw ON rw.assignment_id = ra.id WHERE ' . implode(' AND ', $where);
$p = paginate((int) db_val('SELECT count(*)' . $from, $params), 15);
$rows = db_all('SELECT ra.*, s.status AS sub_status, s.id AS sid, m.title, m.course_code, m.course_title, d.code AS dept, mt.name AS mtype, v.version_no,
        rw.status AS review_status, rw.recommendation, rw.overall_score, rw.submitted_at' . $from .
    " ORDER BY CASE WHEN ra.status IN ('assigned','in_progress') THEN 0 ELSE 1 END, ra.due_date NULLS LAST, ra.assigned_at DESC LIMIT {$p['per']} OFFSET {$p['offset']}", $params);
$counts = db_one("SELECT count(*) FILTER (WHERE status <> 'cancelled') AS a, count(*) FILTER (WHERE status IN ('assigned','in_progress')) AS p,
    count(*) FILTER (WHERE status = 'completed') AS c FROM reviewer_assignments WHERE reviewer_id = :r", ['r' => $rid]);

$titles = ['all' => 'Assigned Materials', 'pending' => 'Pending Reviews', 'completed' => 'Completed Reviews'];
$pageTitle = $titles[$tab];
$pageDesc = 'Materials IMDC assigned to you for evaluation.';
$activeNav = ['all' => 'assigned', 'pending' => 'pending', 'completed' => 'completed'][$tab];
$breadcrumbs = [[$pageTitle, null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?php if (!$rv): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i><div>Your reviewer profile is not set up yet. Ask an administrator to enable it in Reviewer Management.</div></div>
<?php endif; ?>
<div class="card-x">
    <nav class="tabs-x">
        <a href="?tab=all" class="<?= $tab === 'all' ? 'on' : '' ?>">All assigned<span class="n"><?= (int) $counts['a'] ?></span></a>
        <a href="?tab=pending" class="<?= $tab === 'pending' ? 'on' : '' ?>">Pending<span class="n"><?= (int) $counts['p'] ?></span></a>
        <a href="?tab=completed" class="<?= $tab === 'completed' ? 'on' : '' ?>">Completed<span class="n"><?= (int) $counts['c'] ?></span></a>
    </nav>
    <form class="filters" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>">
        <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control w-100" type="search" name="q" value="<?= e($q) ?>" placeholder="Search title or course…" aria-label="Search"></div>
        <button class="btn btn-light"><i class="bi bi-funnel"></i>Filter</button>
    </form>
    <?php if (!$rows): ?>
        <?= empty_state($tab === 'pending' ? 'No pending reviews' : 'Nothing here yet', 'Assignments from IMDC will appear here and in your notifications.', 'inboxes') ?>
    <?php else: ?>
        <div class="table-responsive"><table class="table table-x">
            <thead><tr><th>Material</th><th>Version</th><th>Assigned</th><th>Due</th><th>Review</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $open = in_array($r['status'], ['assigned', 'in_progress'], true); $over = $open && $r['due_date'] && strtotime($r['due_date']) < strtotime('today'); ?>
                <tr>
                    <td class="title-cell"><a href="<?= e(url('app/review.php', ['assignment' => $r['id']])) ?>"><?= e($r['title']) ?></a><small><?= e($r['mtype']) ?> · <?= e($r['course_code']) ?> · <?= e($r['dept']) ?></small></td>
                    <td><span class="vtag">v<?= (int) $r['version_no'] ?></span></td>
                    <td class="small text-muted text-nowrap"><?= e(fmt_date($r['assigned_at'])) ?></td>
                    <td class="small text-nowrap <?= $over ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($r['due_date'])) ?><?= $over ? ' · overdue' : '' ?></td>
                    <td><?php if ($r['status'] === 'completed'): ?>
                            <span class="status-badge tone-success"><i class="bi bi-check2"></i><?= e(recommendation_label($r['recommendation'])) ?> · <?= e(number_format((float) $r['overall_score'], 0)) ?></span>
                        <?php elseif ($r['review_status'] === 'draft'): ?><span class="status-badge tone-info"><i class="bi bi-pencil"></i>Draft saved</span>
                        <?php else: ?><span class="status-badge tone-purple"><i class="bi bi-hourglass"></i>Not started</span><?php endif; ?></td>
                    <td class="text-end"><a class="btn btn-sm <?= $open ? 'btn-primary' : 'btn-light' ?>" href="<?= e(url('app/review.php', ['assignment' => $r['id']])) ?>"><?= $open ? ($r['review_status'] === 'draft' ? 'Continue' : 'Start review') : 'View' ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
