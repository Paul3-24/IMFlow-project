<?php
/**
 * Secure file delivery. Files are never served directly from the web root.
 */
require __DIR__ . '/../includes/bootstrap.php';
require APP_ROOT . '/includes/file_access.php';
$user = require_login();
[$f, $sub] = authorize_file(int_param('file'), $user);

try {
    $path = stored_file_path($f);
} catch (RuntimeException $e) {
    abort(404, 'The file is missing from storage. Please contact IMDC.');
}

$inline = !empty($_GET['inline']) && $f['mime_type'] === 'application/pdf';
log_activity('file.downloaded', 'submission', (int) $sub['id'], ['file_id' => (int) $f['id'], 'inline' => $inline]);

$name = $f['original_name'];
$ascii = preg_replace('/[^A-Za-z0-9._\- ]/', '_', $name);
while (ob_get_level()) {
    ob_end_clean();
}
header('Content-Type: ' . $f['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
if ($inline) {
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'self'");
}
readfile($path);
exit;
