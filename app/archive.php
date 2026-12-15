<?php
/**
 * Archived instructional materials – searchable, filtered by permission.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_perm('archive.view');
$isStaff = in_array($user['role'], ['admin', 'staff'], true);

$where = ["s.status = 'archived'"];
$params = [];
if (!$isStaff) {
    $where[] = "(a.visibility = 'campus' OR m.faculty_id = :me OR (a.visibility = 'department' AND m.department_id = :dept))";
    $params['me'] = $user['id'];
    $params['dept'] = (int) $user['department_id'];
}
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = "(m.title ILIKE :q OR m.course_code ILIKE :q OR m.course_title ILIKE :q OR a.archive_code ILIKE :q OR (u.first_name || ' ' || u.last_name) ILIKE :q)";
    $params['q'] = "%$q%";
}
foreach (['department_id' => 'm.department_id', 'type' => 'm.material_type_id'] as $k => $col) {
    if ($v = int_param($k)) { $where[] = "$col = :$k"; $params[$k] = $v; }
}
if (preg_match('/^\d{4}-\d{4}$/', (string) ($_GET['ay'] ?? ''))) { $where[] = 'm.academic_year = :ay'; $params['ay'] = $_GET['ay']; }
if (($_GET['mine'] ?? '') === '1') { $where[] = 'm.faculty_id = :mine'; $params['mine'] = $user['id']; }
$sort = ['recent' => 'a.archived_at DESC', 'title' => 'm.title', 'department' => 'd.code, m.title', 'year' => 'm.academic_year DESC, m.title'][$_GET['sort'] ?? 'recent'] ?? 'a.archived_at DESC';
$w = ' WHERE ' . implode(' AND ', $where);
$total = (int) db_val('SELECT count(*) FROM submissions s JOIN instructional_materials m ON m.id = s.material_id JOIN users u ON u.id = m.faculty_id JOIN departments d ON d.id = m.department_id JOIN archived_materials a ON a.submission_id = s.id' . $w, $params);
$p = paginate($total, 12);
$rows = db_all(submission_select_sql() . $w . " ORDER BY $sort LIMIT {$p['per']} OFFSET {$p['offset']}", $params);
// main file of archived version for quick download
$mainFiles = [];
if ($rows) {
    $ids = implode(',', array_map('intval', array_column($rows, 'id')));
    foreach (db_all("SELECT a.submission_id, f.id, f.original_name, f.file_size FROM archived_materials a JOIN submission_files f ON f.revision_id = a.revision_id AND f.file_role = 'main' WHERE a.submission_id IN ($ids)") as $f) {
        $mainFiles[$f['submission_id']] = $f;
    }
}
$departments = db_all('SELECT id, code FROM departments ORDER BY code');
$types = db_all('SELECT id, name FROM material_types ORDER BY name');

$pageTitle = 'Archived Materials';
$pageDesc = 'Approved instructional materials stored by the IMDC.';
$activeNav = 'archive';
$breadcrumbs = [['Archived Materials', null]];
if (can('reports.view')) {
    $pageActions = '<a class="btn btn-light" href="' . e(url('app/admin/export.php', ['report' => 'archive', 'format' => 'xlsx'])) . '"><i class="bi bi-file-earmark-excel"></i>Export list</a>';
}
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="card-x">
    <form class="filters" method="get" data-autosubmit>
        <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control w-100" type="search" name="q" value="<?= e($q) ?>" placeholder="Search title, course, archive code, author…" aria-label="Search archive"></div>
        <select class="form-select" name="department_id" aria-label="Department"><option value="">All departments</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= int_param('department_id') === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option><?php endforeach; ?></select>
        <select class="form-select" name="type" aria-label="Material type"><option value="">All types</option><?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= int_param('type') === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
        <select class="form-select" name="ay" aria-label="Academic year"><option value="">All academic years</option><?php foreach (academic_year_options() as $ay): ?><option <?= ($_GET['ay'] ?? '') === $ay ? 'selected' : '' ?>><?= e($ay) ?></option><?php endforeach; ?></select>
        <select class="form-select" name="sort" aria-label="Sort"><?php foreach (['recent' => 'Recently archived', 'title' => 'Title', 'department' => 'Department', 'year' => 'Academic year'] as $k => $l): ?><option value="<?= $k ?>" <?= ($_GET['sort'] ?? 'recent') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <?php if ($user['role'] === 'faculty'): ?><div class="form-check align-self-center ms-1"><input class="form-check-input" type="checkbox" name="mine" value="1" id="mine" <?= ($_GET['mine'] ?? '') === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="mine">Mine only</label></div><?php endif; ?>
        <button class="btn btn-light"><i class="bi bi-funnel"></i>Filter</button>
    </form>
    <?php if (!$rows): ?>
        <?= empty_state('No archived materials found', $q ? 'Try a different search or clear the filters.' : 'Approved materials appear here once IMDC archives them.', 'archive') ?>
    <?php else: ?>
        <div class="table-responsive"><table class="table table-x">
            <thead><tr><th>Material</th><th>Archive code</th><th>Department</th><th>Type</th><th>AY / Sem</th><th>Author</th><th>Access</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $s): $mf = $mainFiles[$s['id']] ?? null; ?>
                <tr>
                    <td class="title-cell"><a href="<?= e(submission_link((int) $s['id'])) ?>"><?= e($s['title']) ?></a><small><?= e($s['course_code']) ?> – <?= e($s['course_title']) ?> · archived <?= e(fmt_date($s['archived_at'])) ?></small></td>
                    <td><span class="chip"><?= e($s['archive_code']) ?></span></td>
                    <td><?= e($s['department_code']) ?></td>
                    <td class="small"><?= e($s['material_type']) ?></td>
                    <td class="small text-nowrap"><?= e($s['academic_year']) ?><br><span class="text-muted"><?= e($s['semester']) ?></span></td>
                    <td class="small text-nowrap"><?= e(full_name($s, 'faculty_')) ?></td>
                    <td><span class="status-badge tone-<?= ['campus' => 'success', 'department' => 'info', 'restricted' => 'secondary'][$s['visibility']] ?>"><i class="bi bi-<?= ['campus' => 'globe2', 'department' => 'building', 'restricted' => 'lock'][$s['visibility']] ?>"></i><?= e(ucfirst($s['visibility'])) ?></span></td>
                    <td class="text-end text-nowrap"><?php if ($mf): ?><a class="btn btn-sm btn-light" href="<?= e(url('app/download.php', ['file' => $mf['id']])) ?>" title="Download <?= e($mf['original_name']) ?>" aria-label="Download"><i class="bi bi-download"></i></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
