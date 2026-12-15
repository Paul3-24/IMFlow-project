<?php
/**
 * Download a NEW .docx containing the analyzed text with only the user's accepted
 * writing-assistant edits applied. The original upload is never modified.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
try {
    $an = DocumentAnalysisService::loadByPublicId((string) ($_GET['id'] ?? ''), $user);
    if ($an['analysis_type'] !== 'writing_assistant' || $an['status'] !== 'completed' || (int) $an['user_id'] !== (int) $user['id']) {
        throw new AIException('Edited copy not available.', 404);
    }
    [$paras, $applied] = DocumentAnalysisService::editedParagraphs($an);
    $base = preg_replace('/\.(pdf|docx).*$/i', '', preg_replace('/\s*\((v\d+|uploaded for analysis)\)$/', '', $an['source_label']));
    $base = trim(preg_replace('/[^\pL\pN\s._\-]+/u', '', $base)) ?: 'material';
    $doc = DocxWriter::build($paras, $base, "Edited copy created with the IMFlow AI Writing Assistant on " . date('M j, Y g:i A')
        . ". $applied accepted edit(s) applied. The original file was not changed. Formatting, images and tables are not included.");
} catch (AIException $e) {
    abort(404, $e->getMessage());
}
log_activity('ai.edited_copy_downloaded', 'ai_analysis', (int) $an['id'], ['applied' => $applied]);
$name = mb_substr($base, 0, 80) . ' (edited).docx';
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', preg_replace('/[^\x20-\x7E]/', '_', $name)) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Content-Length: ' . strlen($doc));
header('Cache-Control: no-store');
echo $doc;
