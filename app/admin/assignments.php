<?php
/**
 * Review management: every reviewer assignment across the campus.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_perm('assignments.manage');

$tab = $_GET['tab'] ?? 'open';
$where = [];
$params = [];
switch ($tab) {
    case 'overdue': $where[] = "ra.status IN ('assigned','in_progress') AND ra.due_date < current_date"; break;
    case 'completed': $where[] = "ra.status = 'completed'"; break;
    case 'cancelled': $where[] = "ra.status = 'cancelled'"; break;
    case 'all': break;
    default: $tab = 'open'; $where[] = "ra.status IN ('assigned','in_progress')";
}
if ($rid = int_param('reviewer')) { $where[] = 'ra.reviewer_id = :r'; $params['r'] = $rid; }
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') { $where[] = '(m.title ILIKE :q OR s.reference_no ILIKE :q)'; $params['q'] = "%$q%"; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$from = ' FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id JOIN users u ON u.id = r.user_id
    JOIN submissions s ON s.id = ra.submission_id JOIN instructional_materials m ON m.id = s.material_id
    JOIN revisions v ON v.id = ra.revision_id LEFT JOIN reviews rw ON rw.assignment_id = ra.id';
$p = paginate((int) db_val('SELECT count(*)' . $from . $w, $params), 20);
$rows = db_all('SELECT ra.*, u.first_name, u.last_name, m.title, s.reference_no, s.status AS sub_status, v.version_no,
        rw.recommendation, rw.overall_score, rw.status AS review_status' . $from . $w .
    " ORDER BY CASE WHEN ra.status IN ('assigned','in_progress') THEN 0 ELSE 1 END, ra.due_date NULLS LAST, ra.assigned_at DESC LIMIT {$p['per']} OFFSET {$p['offset']}", $params);
$c = db_one("SELECT count(*) FILTER (WHERE status IN ('assigned','in_progress')) AS open,
    count(*) FILTER (WHERE status IN ('assigned','in_progress') AND due_date < current_date) AS overdue,
    count(*) FILTER (WHERE status = 'completed') AS completed, count(*) FILTER (WHERE status = 'cancelled') AS cancelled, count(*) AS all_count
    FROM reviewer_assignments");
$c["all"] = $c["all_count"];
$reviewers = db_all('SELECT r.id, u.first_name, u.last_name FROM reviewers r JOIN users u ON u.id = r.user_id ORDER BY u.last_name');

$pageTitle = 'Review Management';
$pageDesc = 'Track every reviewer assignment, due date and outcome.';
$activeNav = 'review-mgmt';
$breadcrumbs = [['Review Management', null]];
$pageActions = '<a class="btn btn-light" href="' . e(url('app/submissions.php', ['status' => 'awaiting_assignment'])) . '"><i class="bi bi-person-plus"></i>Awaiting assignment</a>';
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="card-x">
    <nav class="tabs-x">
        <?php foreach (['open' => 'Open', 'overdue' => 'Overdue', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $l): ?>
            <a class="<?= $tab === $k ? 'on' : '' ?>" href="?<?= e(http_build_query(array_filter(['tab' => $k, 'reviewer' => int_param('reviewer') ?: null, 'q' => $q]))) ?>"><?= $l ?><span class="n"><?= (int) $c[$k] ?></span></a>
        <?php endforeach; ?>
    </nav>
    <form class="filters" method="get" data-autosubmit><input type="hidden" name="tab" value="<?= e($tab) ?>">
        <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control w-100" type="search" name="q" value="<?= e($q) ?>" placeholder="Search title or reference…" aria-label="Search"></div>
        <select class="form-select" name="reviewer" aria-label="Reviewer"><option value="">All reviewers</option><?php foreach ($reviewers as $r): ?><option value="<?= (int) $r['id'] ?>" <?= int_param('reviewer') === (int) $r['id'] ? 'selected' : '' ?>><?= e(full_name($r)) ?></option><?php endforeach; ?></select>
        <button class="btn btn-light"><i class="bi bi-funnel"></i>Filter</button>
    </form>
    <?php if (!$rows): ?><?= empty_state('No assignments here', 'Assign reviewers from a submission page once it passes the completeness check.', 'clipboard-check') ?><?php else: ?>
    <div class="table-responsive"><table class="table table-x">
        <thead><tr><th>Material</th><th>Reviewer</th><th>Version</th><th>Assigned</th><th>Due</th><th>Status</th><th>Result</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $open = in_array($r['status'], ['assigned', 'in_progress'], true); $over = $open && $r['due_date'] && strtotime($r['due_date']) < strtotime('today');
            $tone = ['assigned' => 'purple', 'in_progress' => 'info', 'completed' => 'success', 'cancelled' => 'secondary'][$r['status']]; ?>
            <tr>
                <td class="title-cell"><a href="<?= e(submission_link((int) $r['submission_id'])) ?>"><?= e($r['title']) ?></a><small><?= e($r['reference_no']) ?></small></td>
                <td class="text-nowrap"><?= e(full_name($r)) ?></td>
                <td><span class="vtag">v<?= (int) $r['version_no'] ?></span></td>
                <td class="small text-muted text-nowrap"><?= e(fmt_date($r['assigned_at'])) ?></td>
                <td class="small text-nowrap <?= $over ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($r['due_date'])) ?><?= $over ? '<br>overdue' : '' ?></td>
                <td><span class="status-badge tone-<?= $tone ?>"><?= e(ucwords(str_replace('_', ' ', $r['status']))) ?></span></td>
                <td class="small"><?= $r['review_status'] === 'submitted' ? e(recommendation_label($r['recommendation'])) . ' · ' . e(number_format((float) $r['overall_score'], 0)) : ($r['review_status'] === 'draft' ? '<span class="text-muted">Draft</span>' : '—') ?></td>
                <td class="text-end"><a class="btn btn-sm btn-light" href="<?= e(url('app/review.php', ['assignment' => $r['id']])) ?>" title="View evaluation" aria-label="View evaluation"><i class="bi bi-eye"></i></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
