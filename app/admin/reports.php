<?php
/**
 * Reports & analytics with PDF / Excel / CSV export.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require APP_ROOT . '/includes/reports.php';
$user = require_perm('reports.view');

$key = array_key_exists($_GET['report'] ?? '', REPORTS) ? $_GET['report'] : 'summary';
$f = report_filters();
$report = report_data($key, $f);
$departments = db_all('SELECT id, code, name FROM departments ORDER BY code');

// Chart for the selected report
$chart = null;
switch ($key) {
    case 'summary':
        $rows = array_filter(array_slice($report['rows'], 0, -1), fn($r) => $r[1] > 0);
        $chart = ['type' => 'doughnut', 'data' => ['labels' => array_column($rows, 0), 'datasets' => [['data' => array_column($rows, 1)]]]];
        break;
    case 'approvals':
        $rows = array_slice($report['rows'], 0, -1);
        $chart = ['type' => 'bar', 'data' => ['labels' => array_column($rows, 0), 'datasets' => [['label' => 'Decisions', 'data' => array_column($rows, 1), 'backgroundColor' => ['#1E9E6A', '#2F74D0', '#B7791F', '#D64545']]]]];
        break;
    case 'departments':
        $chart = ['type' => 'bar', 'data' => ['labels' => array_column($report['rows'], 0), 'datasets' => [
            ['label' => 'Submitted', 'data' => array_column($report['rows'], 2), 'color' => '#0B1738'],
            ['label' => 'Approved', 'data' => array_column($report['rows'], 3), 'color' => '#7955D9'],
            ['label' => 'Rejected', 'data' => array_column($report['rows'], 4), 'color' => '#D64545']]]];
        break;
    case 'monthly':
        $chart = ['type' => 'line', 'data' => ['labels' => array_map(fn($l) => substr($l, 0, 3), array_column($report['rows'], 0)), 'datasets' => [
            ['label' => 'Submitted', 'data' => array_column($report['rows'], 1), 'color' => '#7955D9'],
            ['label' => 'Revisions', 'data' => array_column($report['rows'], 2), 'color' => '#B7791F', 'fill' => false],
            ['label' => 'Approved', 'data' => array_column($report['rows'], 4), 'color' => '#1E9E6A', 'fill' => false]]]];
        break;
    case 'yearly':
        $chart = ['type' => 'bar', 'data' => ['labels' => array_column($report['rows'], 0), 'datasets' => [
            ['label' => 'Submitted', 'data' => array_column($report['rows'], 1), 'color' => '#0B1738'],
            ['label' => 'Approved', 'data' => array_column($report['rows'], 2), 'color' => '#7955D9'],
            ['label' => 'Archived', 'data' => array_column($report['rows'], 4), 'color' => '#9675EB']]]];
        break;
}

$qs = array_filter(['report' => $key, 'from' => $f['from'], 'to' => $f['to'], 'department_id' => $f['department_id'], 'ay' => $f['ay'], 'year' => in_array($key, ['monthly'], true) ? $f['year'] : null]);
$pageTitle = 'Reports';
$pageDesc = 'Submission, approval and department statistics for IMDC planning.';
$activeNav = 'reports';
$useCharts = (bool) $chart;
$breadcrumbs = [['Reports', null]];
$pageActions = '<div class="btn-group">'
    . '<a class="btn btn-primary" href="' . e(url('app/admin/export.php', $qs + ['format' => 'pdf'])) . '"><i class="bi bi-file-earmark-pdf"></i>PDF</a>'
    . '<a class="btn btn-primary" href="' . e(url('app/admin/export.php', $qs + ['format' => 'xlsx'])) . '"><i class="bi bi-file-earmark-excel"></i>Excel</a>'
    . '<a class="btn btn-primary" href="' . e(url('app/admin/export.php', $qs + ['format' => 'csv'])) . '"><i class="bi bi-filetype-csv"></i>CSV</a></div>';
require APP_ROOT . '/includes/layout/app_top.php';
$numeric = fn($v) => is_int($v) || is_float($v);
?>
<div class="row g-4">
    <div class="col-xl-3">
        <div class="card-x mb-4 no-print">
            <div class="card-head"><h2>Reports</h2></div>
            <div class="card-body p-2">
                <?php foreach (REPORTS as $k => $l): ?>
                    <a class="sb-link <?= $k === $key ? 'active' : '' ?>" style="color:<?= $k === $key ? 'var(--purple-600)' : 'var(--text)' ?>;background:<?= $k === $key ? 'var(--purple-50)' : 'transparent' ?>" href="?<?= e(http_build_query(array_merge(array_diff_key($qs, ['report' => 1]), ['report' => $k]))) ?>">
                        <i class="bi bi-<?= ['summary' => 'pie-chart', 'approvals' => 'patch-check', 'pending' => 'hourglass-split', 'faculty' => 'person-lines-fill', 'departments' => 'building', 'monthly' => 'calendar3', 'yearly' => 'calendar-range', 'submissions' => 'list-ul', 'archive' => 'archive'][$k] ?>"></i><span><?= e($l) ?></span></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-xl-9">
        <div class="card-x">
            <form class="filters" method="get"><input type="hidden" name="report" value="<?= e($key) ?>">
                <?php if ($key === 'monthly'): ?>
                    <label class="small fw-semibold align-self-center" for="year">Year</label>
                    <select class="form-select" id="year" name="year"><?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 5; $y--): ?><option <?= $f['year'] === $y ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
                <?php elseif ($key !== 'yearly'): ?>
                    <label class="small fw-semibold align-self-center" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($f['from']) ?>">
                    <label class="small fw-semibold align-self-center" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($f['to']) ?>">
                    <select class="form-select" name="ay" aria-label="Academic year"><option value="">All academic years</option><?php foreach (academic_year_options() as $ay): ?><option <?= $f['ay'] === $ay ? 'selected' : '' ?>><?= e($ay) ?></option><?php endforeach; ?></select>
                <?php endif; ?>
                <select class="form-select" name="department_id" aria-label="Department"><option value="">All departments</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $f['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option><?php endforeach; ?></select>
                <button class="btn btn-light"><i class="bi bi-funnel"></i>Apply</button>
                <?php if ($f['from'] || $f['to'] || $f['ay'] || $f['department_id']): ?><a class="btn btn-link" href="?report=<?= e($key) ?>">Reset</a><?php endif; ?>
            </form>
            <div class="card-head"><div><h2><?= e($report['title']) ?></h2><p class="sub"><?= count($report['rows']) ?> row(s)<?= $f['department_id'] ? ' · ' . e(current(array_filter($departments, fn($d) => (int) $d['id'] === $f['department_id']))['name'] ?? '') : '' ?><?= $f['from'] || $f['to'] ? ' · ' . e(($f['from'] ?: '…') . ' to ' . ($f['to'] ?: 'today')) : '' ?></p></div></div>
            <?php if ($chart): ?>
                <div class="card-body border-bottom"><div class="chart-box"><canvas data-chart="report-chart" role="img" aria-label="<?= e($report['title']) ?> chart"></canvas></div></div>
                <?= json_data('report-chart', $chart) ?>
            <?php endif; ?>
            <?php if (!$report['rows']): ?><?= empty_state('No data', 'Nothing matches the selected filters.', 'bar-chart') ?><?php else: ?>
            <div class="table-responsive"><table class="table table-x">
                <thead><tr><?php foreach ($report['columns'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($report['rows'] as $row): $total = is_string($row[0]) && str_starts_with($row[0], 'Total'); ?>
                    <tr<?= $total ? ' class="fw-bold" style="background:#FAFBFD"' : '' ?>><?php foreach (array_values($row) as $v): ?><td class="<?= $numeric($v) ? 'text-end' : '' ?>"><?= e($v ?? '—') ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
