<?php
/**
 * Download a BISU template comparison report as a Word document (.docx).
 * Same access rules as the report page.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
try {
    $an = TemplateComparisonService::load((string) ($_GET['id'] ?? ''), $user);
    if ($an['status'] !== 'completed') throw new AIException('Report not available.', 404);
} catch (AIException $e) {
    abort(404, $e->getMessage());
}
$S = TemplateComparisonService::class;
$r = $an['result'];
$d = $r['document'] ?? [];
$demo = !empty($d['template_is_demo']);
$items = [];
if ($demo) $items[] = 'DEMONSTRATION TEMPLATE: this report used placeholder requirements that are not official BISU standards. It does not show compliance with BISU or IMDC requirements.';
$items[] = 'This AI-assisted preliminary report is guidance for improving the material. It is not an approval, rejection or official evaluation; IMDC reviewers remain responsible for the official review.';
$items[] = '## Document information';
$items[] = ['header' => false, 'table' => [
    ['Document title', $d['title'] ?? '—'], ['Faculty member', $d['faculty'] ?? '—'], ['Material type', $d['material_type'] ?? '—'],
    ['Filename', $d['filename'] ?? '—'], ['Submission version', ($d['submission_version'] ?? '—') . (!empty($d['reference_no']) ? ' · ' . $d['reference_no'] : '')],
    ['BISU template', ($d['template'] ?? '—') . ($demo ? ' (demonstration data)' : '')], ['Template version', ($d['template_version'] ?? '—') . (!empty($d['guideline_reference']) ? ' · ' . $d['guideline_reference'] : '')],
    ['Analysis date', fmt_datetime($an['completed_at'] ?? $an['created_at'])],
    ['Analyzed with', $an['provider'] === 'rules' ? 'IMFlow formatting rules only (no AI)' : (config('ai.providers')[$an['provider']]['label'] ?? $an['provider']) . ' · ' . $an['model'] . ' + IMFlow formatting rules'],
]];
$items[] = '## Analysis summary';
$items[] = 'Overall result (preliminary): ' . ($r['overall']['label'] ?? '—') . '. ' . ($r['overall']['text'] ?? '');
$items[] = ['header' => true, 'table' => [['Passed', 'Missing', 'Needs improvement', 'Unable to verify'],
    [(string) ($r['counts']['passed'] ?? 0), (string) ($r['counts']['missing'] ?? 0), (string) ($r['counts']['needs_improvement'] ?? 0), (string) ($r['counts']['unable_to_verify'] ?? 0)]]];
if (!empty($r['summary'])) $items[] = 'AI summary: ' . $r['summary'];
foreach ($r['notes'] ?? [] as $n) $items[] = 'Note: ' . $n;
if (!empty($r['profile'])) {
    $items[] = '## Measured from the file';
    $rows = [];
    foreach (['pages' => 'Pages', 'words' => 'Words', 'paper' => 'Paper', 'margins' => 'Margins', 'font' => 'Main body font', 'size' => 'Main body size', 'spacing' => 'Line spacing', 'alignment' => 'Alignment', 'page_numbers' => 'Page numbers'] as $k => $l) {
        if (isset($r['profile'][$k])) $rows[] = [$l, (string) $r['profile'][$k]];
    }
    $items[] = ['header' => false, 'table' => $rows];
}
$items[] = '## Detailed findings';
$byCat = [];
foreach ($an['findings'] as $f) if ($f['is_template_requirement']) $byCat[$f['category']][] = $f;
foreach (TemplateService::CATEGORIES as $cat => $label) {
    if (empty($byCat[$cat])) continue;
    $items[] = '### ' . $label;
    $rows = [['Requirement', 'Expected BISU standard', 'Actual document finding', 'Status', 'Explanation and suggested improvement']];
    foreach ($byCat[$cat] as $f) {
        $rows[] = [$f['requirement_name'], $f['expected'], ($f['actual'] ?: '—') . ($f['evidence'] ? "\nEvidence: “" . $f['evidence'] . '”' : '') . ($f['location'] ? "\n(" . $f['location'] . ')' : ''),
                   $S::STATUSES[$f['status']], trim(($f['explanation'] ?? '') . ($f['suggestion'] && $f['status'] !== 'passed' ? "\nSuggestion: " . $f['suggestion'] : ''))];
    }
    $items[] = ['header' => true, 'table' => $rows];
}
$general = array_filter($an['findings'], fn($f) => !$f['is_template_requirement']);
if ($general) {
    $items[] = '## General writing quality (not BISU requirements)';
    $rows = [['Aspect', 'Status', 'Observation and suggestion']];
    foreach ($general as $f) $rows[] = [$f['requirement_name'], $S::STATUSES[$f['status']], trim(($f['actual'] ?? '') . ($f['evidence'] ? "\n" . $f['evidence'] : '') . ($f['suggestion'] && $f['status'] !== 'passed' ? "\nSuggestion: " . $f['suggestion'] : ''))];
    $items[] = ['header' => true, 'table' => $rows];
}
if (!empty($r['recommendations'])) {
    $items[] = '## AI recommendations';
    foreach ($r['recommendations'] as $i => $rec) $items[] = ($i + 1) . '. [' . ucfirst($rec['priority']) . '] ' . $rec['text'];
}
$items[] = 'Formatting results come from measurements of the file by IMFlow. Content and writing results come from the AI and must be checked by a person. "Unable to verify" is never counted as passed.';
$title = 'BISU Template Comparison Report';
$docx = DocxWriter::build($items, $title, 'IMFlow · BISU Candijay Campus IMDC · ' . ($d['title'] ?? $an['source_label']));
log_activity('ai.report_downloaded', 'ai_analysis', (int) $an['id']);
$name = 'BISU template report - ' . mb_substr(preg_replace('/[^\pL\pN\s._\-]+/u', '', $d['title'] ?? 'document'), 0, 70) . '.docx';
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . str_replace('"', '', preg_replace('/[^\x20-\x7E]/', '_', $name)) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Content-Length: ' . strlen($docx));
header('Cache-Control: no-store');
echo $docx;
