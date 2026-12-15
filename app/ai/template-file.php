<?php
/**
 * Download the official file attached to a BISU template version.
 * IMDC staff, reviewers and administrators: any version.
 * Faculty: only the published version of an active template (the one the analyzer uses).
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$v = TemplateService::version(int_param('version'));
if (!$v || empty($v['file_stored_name'])) abort(404, 'Template file not found.');
if (!TemplateService::canViewAll($user) && !($v['status'] === 'published' && $v['is_active'])) abort(404, 'Template file not found.');
try {
    $path = TemplateService::storedPath($v['file_stored_name']);
} catch (AIException $e) {
    abort(404, 'The template file is missing from storage. Please contact the IMDC.');
}
log_activity('template.file_downloaded', 'bisu_template', (int) $v['template_id'], ['version' => $v['version_label']]);
$name = $v['file_original_name'] ?: 'template';
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . ($v['file_mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._\- ]/', '_', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
