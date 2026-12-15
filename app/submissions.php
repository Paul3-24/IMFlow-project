<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
if ($user['role'] === 'reviewer') {
    redirect('app/reviews.php', array_filter(['q' => $_GET['q'] ?? null]));
}
$isFaculty = $user['role'] === 'faculty';

$where = [];
$params = [];
if ($isFaculty) {
    $where[] = 'm.faculty_id = :me';
    $params['me'] = $user['id'];
} else {
    $where[] = "s.status <> 'draft'";
}
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = "(m.title ILIKE :q OR m.course_code ILIKE :q OR m.course_title ILIKE :q OR s.reference_no ILIKE :q
                 OR (u.first_name || ' ' || u.last_name) ILIKE :q)";
    $params['q'] = '%' . $q . '%';
}
$status = (string) ($_GET['status'] ?? '');
if (isset(STATUS_META[$status])) {
    $where[] = 's.status = :st';
    $params['st'] = $status;
}
$group = (string) ($_GET['group'] ?? '');
if ($group === 'pending') {
    $where[] = "s.status IN ('draft','submitted','initial_checking','awaiting_assignment','resubmitted')";
} elseif ($group === 'approved') {
    $where[] = "s.status IN ('approved','archived')";
}
if (($_GET['queue'] ?? '') === 'action' && !$isFaculty) {
    $where[] = "s.status IN ('submitted','resubmitted','initial_checking','awaiting_assignment','approved')";
}
foreach (['department_id' => 'm.department_id', 'type' => 'm.material_type_id'] as $k => $col) {
    if ($v = int_param($k)) {
        $where[] = "$col = :$k";
        $params[$k] = $v;
    }
}
if (preg_match('/^\d{4}-\d{4}$/', (string) ($_GET['ay'] ?? ''))) {
    $where[] = 'm.academic_year = :ay';
    $params['ay'] = $_GET['ay'];
}
$sorts = ['updated' => 's.updated_at DESC', 'oldest' => 's.updated_at ASC', 'title' => 'm.title ASC', 'submitted' => 's.submitted_at DESC NULLS LAST'];
$sort = $sorts[$_GET['sort'] ?? 'updated'] ?? $sorts['updated'];

$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$base = ' FROM submissions s JOIN instructional_materials m ON m.id = s.material_id JOIN users u ON u.id = m.faculty_id ';
$total = (int) db_val('SELECT count(*)' . $base . $sqlWhere, $params);
$p = paginate($total, 15);
$rows = db_all(submission_select_sql() . $sqlWhere . " ORDER BY $sort LIMIT {$p['per']} OFFSET {$p['offset']}", $params);

// Status tab counts
$tabWhere = $isFaculty ? 'WHERE m.faculty_id = :me' : "WHERE s.status <> 'draft'";
$tabCounts = [];
foreach (db_all("SELECT s.status, count(*) AS n FROM submissions s JOIN instructional_materials m ON m.id = s.material_id $tabWhere GROUP BY s.status",
    $isFaculty ? ['me' => $user['id']] : []) as $r) {
    $tabCounts[$r['status']] = (int) $r['n'];
}
$departments = db_all('SELECT id, code, name FROM departments ORDER BY name');
$types = db_all('SELECT id, name FROM material_types ORDER BY name');

$pageTitle = $isFaculty ? 'My Submissions' : 'Submissions';
$pageDesc = $isFaculty ? 'Track every instructional material you have submitted to IMDC.' : 'All submitted instructional materials across departments.';
$activeNav = $isFaculty ? 'my-submissions' : 'submissions';
$breadcrumbs = [[$pageTitle, null]];
$pageActions = $isFaculty ? '<a class="btn btn-primary" href="' . e(url('app/submission-new.php')) . '"><i class="bi bi-plus-lg"></i>New submission</a>' : '';
if (!$isFaculty && can('reports.view')) {
    $pageActions .= '<a class="btn btn-light" href="' . e(url('app/admin/export.php', ['report' => 'submissions', 'format' => 'xlsx'] + array_intersect_key($_GET, array_flip(['status', 'department_id', 'ay', 'q'])))) . '"><i class="bi bi-file-earmark-excel"></i>Export</a>';
}
require APP_ROOT . '/includes/layout/app_top.php';

$tabs = $isFaculty
    ? ['' => 'All', 'draft' => 'Drafts', 'under_review' => 'Under review', 'revision_required' => 'Revision required', 'approved' => 'Approved', 'archived' => 'Archived']
    : ['' => 'All', 'submitted' => 'Submitted', 'initial_checking' => 'Checking', 'awaiting_assignment' => 'Awaiting assignment', 'under_review' => 'Under review', 'resubmitted' => 'Resubmitted', 'revision_required' => 'Revision', 'approved' => 'Approved', 'rejected' => 'Rejected', 'archived' => 'Archived'];
?>
<div class="card-x">
    <nav class="tabs-x" aria-label="Filter by status">
        <?php foreach ($tabs as $k => $label):
            $n = $k === '' ? array_sum($tabCounts) : ($tabCounts[$k] ?? 0);
            $qs = array_merge(array_diff_key($_GET, ['page' => 1, 'status' => 1, 'group' => 1, 'queue' => 1]), $k ? ['status' => $k] : []); ?>
            <a href="?<?= e(http_build_query($qs)) ?>" class="<?= $status === $k && !$group && empty($_GET['queue']) ? 'on' : '' ?>"><?= e($label) ?><span class="n"><?= $n ?></span></a>
        <?php endforeach; ?>
    </nav>
    <form class="filters" method="get" data-autosubmit>
        <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control w-100" type="search" name="q" value="<?= e($q) ?>" placeholder="Search title, course, reference<?= $isFaculty ? '' : ', faculty' ?>…" aria-label="Search"></div>
        <?php if (!$isFaculty): ?>
            <select class="form-select" name="department_id" aria-label="Department"><option value="">All departments</option>
                <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= int_param('department_id') === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <select class="form-select" name="type" aria-label="Material type"><option value="">All types</option>
            <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= int_param('type') === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
        <select class="form-select" name="ay" aria-label="Academic year"><option value="">All academic years</option>
            <?php foreach (academic_year_options() as $ay): ?><option <?= ($_GET['ay'] ?? '') === $ay ? 'selected' : '' ?>><?= e($ay) ?></option><?php endforeach; ?></select>
        <select class="form-select" name="sort" aria-label="Sort"><option value="updated">Recently updated</option><option value="submitted" <?= ($_GET['sort'] ?? '') === 'submitted' ? 'selected' : '' ?>>Recently submitted</option><option value="oldest" <?= ($_GET['sort'] ?? '') === 'oldest' ? 'selected' : '' ?>>Oldest first</option><option value="title" <?= ($_GET['sort'] ?? '') === 'title' ? 'selected' : '' ?>>Title A–Z</option></select>
        <button class="btn btn-light" type="submit"><i class="bi bi-funnel"></i>Filter</button>
        <?php if ($q || int_param('department_id') || int_param('type') || !empty($_GET['ay']) || $group || !empty($_GET['queue'])): ?><a class="btn btn-link" href="?<?= $status ? 'status=' . e($status) : '' ?>">Clear</a><?php endif; ?>
    </form>
    <?php if (!$rows): ?>
        <?= empty_state($q || $status ? 'No matching submissions' : 'No submissions yet',
            $isFaculty ? 'Create your first instructional material submission to get started.' : 'Submissions from faculty will appear here.', 'folder2-open',
            $isFaculty ? '<a class="btn btn-primary" href="' . e(url('app/submission-new.php')) . '"><i class="bi bi-plus-lg"></i>New submission</a>' : '') ?>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-x">
                <thead><tr><th>Material</th><?php if (!$isFaculty): ?><th>Faculty</th><?php endif; ?><th>Type</th><th>AY / Sem</th><th>Status</th><th>Progress</th><th>Updated</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $s): ?>
                    <tr>
                        <td class="title-cell"><a href="<?= e(submission_link((int) $s['id'])) ?>"><?= e($s['title']) ?></a><small><?= e($s['reference_no']) ?> · <?= e($s['course_code']) ?> · v<?= (int) $s['current_version'] ?></small></td>
                        <?php if (!$isFaculty): ?><td class="text-nowrap"><?= e(full_name($s, 'faculty_')) ?><br><small class="text-muted"><?= e($s['department_code']) ?></small></td><?php endif; ?>
                        <td><span class="chip"><?= e($s['material_type']) ?></span></td>
                        <td class="text-nowrap small"><?= e($s['academic_year']) ?><br><span class="text-muted"><?= e($s['semester']) ?></span></td>
                        <td><?= status_badge($s['status']) ?></td>
                        <td><?= mini_progress($s) ?></td>
                        <td class="text-muted small text-nowrap"><?= e(time_ago($s['updated_at'])) ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-light" href="<?= e(submission_link((int) $s['id'])) ?>" aria-label="Open <?= e($s['title']) ?>"><i class="bi bi-chevron-right"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
