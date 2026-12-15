<?php
/**
 * In-browser preview: embedded PDF viewer, or extracted text for DOCX.
 */
require __DIR__ . '/../includes/bootstrap.php';
require APP_ROOT . '/includes/file_access.php';
$user = require_login();
[$f, $sub] = authorize_file(int_param('file'), $user);
$ext = strtolower(pathinfo($f['original_name'], PATHINFO_EXTENSION));
$paras = null;
if ($ext === 'docx') {
    try {
        $paras = docx_paragraphs(stored_file_path($f), 1500);
    } catch (RuntimeException $e) {
        $paras = null;
    }
}

$pageTitle = 'Preview';
$pageDesc = $f['original_name'] . ' · v' . $f['version_no'] . ' · ' . human_size($f['file_size']);
$activeNav = $user['role'] === 'faculty' ? 'my-submissions' : ($user['role'] === 'reviewer' ? 'assigned' : 'submissions');
$breadcrumbs = [[$sub['reference_no'], submission_link((int) $sub['id'])], ['Preview', null]];
$pageActions = '<a class="btn btn-light" href="' . e(submission_link((int) $sub['id'])) . '"><i class="bi bi-arrow-left"></i>Back</a>'
    . '<a class="btn btn-primary" href="' . e(url('app/download.php', ['file' => $f['id']])) . '"><i class="bi bi-download"></i>Download</a>';
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="card-x"><div class="card-body">
    <?php if ($ext === 'pdf'): ?>
        <iframe class="pdf-frame" src="<?= e(url('app/download.php', ['file' => $f['id'], 'inline' => 1])) ?>" title="<?= e($f['original_name']) ?>"></iframe>
    <?php elseif ($paras !== null): ?>
        <div class="alert alert-info small"><i class="bi bi-info-circle"></i><div>Text-only preview of the Word document. Download the file to see its full formatting, images and tables.</div></div>
        <div class="doc-preview">
            <?php if (!$paras): ?><p class="text-muted">No text could be extracted from this document.</p><?php endif; ?>
            <?php foreach ($paras as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
        </div>
    <?php else: ?>
        <?= empty_state('Preview not available', 'This file type cannot be previewed in the browser. Download it to open it.', 'file-earmark') ?>
    <?php endif; ?>
</div></div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
