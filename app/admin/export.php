<?php
/**
 * Report export: ?report=<key>&format=pdf|xlsx|csv (+ report filters)
 */
require __DIR__ . '/../../includes/bootstrap.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/export_writers.php';
$user = require_perm('reports.view');

$key = (string) ($_GET['report'] ?? '');
if (!array_key_exists($key, REPORTS)) {
    abort(400, 'Unknown report.');
}
$format = in_array($_GET['format'] ?? '', ['pdf', 'xlsx', 'csv'], true) ? $_GET['format'] : 'xlsx';
$f = report_filters();
$report = report_data($key, $f);

$parts = [];
if ($f['department_id']) $parts[] = db_val('SELECT name FROM departments WHERE id = :d', ['d' => $f['department_id']]);
if ($f['ay']) $parts[] = 'AY ' . $f['ay'];
if ($f['from'] || $f['to']) $parts[] = ($f['from'] ?: '…') . ' to ' . ($f['to'] ?: date('Y-m-d'));
$subtitle = setting('campus_name', 'BISU Candijay Campus') . ' · IMDC' . ($parts ? ' · ' . implode(' · ', $parts) : '') . ' · Generated ' . date('M j, Y g:i A') . ' by ' . full_name($user);

log_activity('report.exported', 'report', null, ['report' => $key, 'format' => $format]);
$filename = 'IMFlow_' . preg_replace('/[^A-Za-z0-9]+/', '_', $report['title']) . '_' . date('Ymd');
match ($format) {
    'pdf' => export_pdf($filename, $report, $subtitle),
    'csv' => export_csv($filename, $report),
    default => export_xlsx($filename, $report, $subtitle),
};
