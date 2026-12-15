<?php
/**
 * AI Document Analyzer (faculty) / AI Document Summary (reviewers).
 *
 * With an active BISU template for the material type, the document is compared
 * against that template (formatting measured by rules, content read by the AI).
 * Without one, a general analysis runs and no BISU compliance is claimed.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$blocked = ai_unavailable('analysis', $user);
$pre = int_param('file') ?: null;
$types = db_all('SELECT id, name FROM material_types WHERE is_active ORDER BY name');
$reports = TemplateComparisonService::history($user, null, 8);
$general = db_all("SELECT public_id, source_label, status, created_at FROM ai_analysis_results
                    WHERE user_id = :u AND analysis_type = 'document_analysis' ORDER BY created_at DESC LIMIT 6", ['u' => $user['id']]);
$writingDefault = setting_bool('ai_template_writing_review');

$pageTitle = $user['role'] === 'reviewer' ? 'AI Document Summary' : 'AI Document Analyzer';
$pageDesc = 'Compare a material with the applicable BISU template, or get a general analysis of its content.';
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], [$pageTitle, null]];
if (TemplateService::canViewAll($user)) {
    $pageActions = '<a class="btn btn-light btn-sm" href="' . e(url('app/admin/templates.php')) . '"><i class="bi bi-journal-richtext"></i>BISU templates</a>';
}
require APP_ROOT . '/includes/layout/app_top.php';
$status = fn(string $k) => '<span class="status-badge tone-' . TemplateComparisonService::STATUS_TONES[$k] . '"><i class="bi bi-' . TemplateComparisonService::STATUS_ICONS[$k] . '"></i>' . TemplateComparisonService::STATUSES[$k] . '</span>';
?>
<?= ai_notice() ?>
<?php if ($blocked): ?><?= $blocked ?><?php else: ?>
<div class="row g-4">
    <div class="col-xl-8">
        <form class="card-x analyzer" data-analyzer data-ai-form="<?= e(url('api/ai.php', ['action' => 'compare'])) ?>" enctype="multipart/form-data" novalidate>
            <div class="card-head"><div><h2>Analyze a document</h2><p class="sub">PDF or DOCX · read on the IMFlow server</p></div><?= ai_label() ?></div>
            <div class="card-body">
                <section class="az-step">
                    <h3><span class="az-num">1</span>Document upload</h3>
                    <?= ai_source_picker($user, false, $pre) ?>
                    <div class="mt-3" data-upload-only hidden>
                        <label class="form-label" for="docTitle">Document title <span class="text-muted small">(optional)</span></label>
                        <input class="form-control" id="docTitle" name="title" maxlength="255" placeholder="e.g. Module 2: Data Models">
                    </div>
                </section>

                <section class="az-step">
                    <h3><span class="az-num">2</span>Material type</h3>
                    <select class="form-select" id="materialType" name="material_type_id" required aria-describedby="typeHelp">
                        <option value="">Select the material type…</option>
                        <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
                    </select>
                    <div class="form-text" id="typeHelp">For a submission file this is filled in from the submission. The BISU template is chosen automatically from the type.</div>
                </section>

                <section class="az-step">
                    <h3><span class="az-num">3</span>Applicable BISU template</h3>
                    <div data-template-box aria-live="polite"><div class="small text-muted">Choose a document and material type.</div></div>
                    <button class="btn btn-light btn-sm mt-2" type="button" data-toggle-reqs aria-expanded="false" hidden><i class="bi bi-list-check"></i><span>View template requirements</span></button>
                    <div class="mt-2" data-template-reqs hidden></div>
                </section>

                <section class="az-step">
                    <h3><span class="az-num">4</span>Analysis options</h3>
                    <div class="d-grid gap-2">
                        <div class="form-check"><input class="form-check-input" type="checkbox" id="optCompare" name="compare" value="1" checked>
                            <label class="form-check-label" for="optCompare"><b>Compare with the BISU template</b><span class="d-block small text-muted">Structure, formatting, content completeness and writing requirements of the template.</span></label></div>
                        <div class="form-check ms-4"><input class="form-check-input" type="checkbox" id="optAi" name="ai_review" value="1" checked>
                            <label class="form-check-label" for="optAi">AI review of content and writing <span class="d-block small text-muted">Sends the document text to <?= e(AIService::providerLabel()) ?>. Without it, only formatting and section headings are checked, on the IMFlow server.</span></label></div>
                        <div class="form-check ms-4"><input class="form-check-input" type="checkbox" id="optWriting" name="writing_review" value="1" <?= $writingDefault ? 'checked' : 'disabled data-locked="1"' ?>>
                            <label class="form-check-label" for="optWriting">General writing-quality review <span class="d-block small text-muted">Grammar, clarity, readability, organization and terminology (reported separately from BISU requirements).</span></label></div>
                    </div>
                    <div class="mt-3"><?= ai_consent_field() ?></div>
                </section>

                <div class="d-flex flex-wrap align-items-center gap-3">
                    <?= ai_submit_button('Analyze Document', 'search') ?>
                    <span class="small text-muted">Usually under a minute.</span>
                </div>

                <div class="az-progress mt-3" data-progress hidden aria-live="polite">
                    <h3 class="h6 mb-2">Analysis progress</h3>
                    <ol>
                        <li data-stage>Uploading and validating the file</li>
                        <li data-stage>Extracting text and document structure</li>
                        <li data-stage data-stage-rules>Measuring formatting and checking template rules</li>
                        <li data-stage data-stage-ai>Asking the AI to review content and writing</li>
                        <li data-stage>Validating results and preparing the report</li>
                    </ol>
                </div>
                <?= ai_error_box() ?>
            </div>
        </form>
    </div>
    <div class="col-xl-4">
        <div class="card-x"><div class="card-head"><h2>How findings are labelled</h2></div><div class="card-body small d-grid gap-2">
            <div><?= $status('passed') ?> <span class="d-block mt-1">Meets the requirement. The AI must quote evidence from your document for this.</span></div>
            <div><?= $status('missing') ?> <span class="d-block mt-1">The required part was not found.</span></div>
            <div><?= $status('needs_improvement') ?> <span class="d-block mt-1">Present, but not as the template expects.</span></div>
            <div><?= $status('unable_to_verify') ?> <span class="d-block mt-1">Could not be checked automatically. Check it yourself. It is never counted as passed.</span></div>
            <p class="mb-0 text-muted">Formatting (fonts, sizes, margins, spacing, page numbers) is measured from the file by IMFlow, not guessed by the AI. Reports are guidance only; reviewers make the official evaluation.</p>
        </div></div>
        <?php if ($reports): ?>
        <div class="card-x mt-4"><div class="card-head"><h2>Your template reports</h2></div><div class="list-group list-group-flush">
            <?php foreach ($reports as $h): $r = json_decode($h['result'] ?: '{}', true) ?: []; ?>
                <a class="list-group-item list-group-item-action small" href="<?= e(url('app/ai/report.php', ['id' => $h['public_id']])) ?>">
                    <b><?= e(mb_strimwidth($r['document']['title'] ?? $h['source_label'], 0, 60, '…')) ?></b>
                    <span class="d-block text-muted"><?= e($h['template_name'] ? $h['template_name'] . ' v' . $h['version_label'] : 'Template') ?> · <?= e(time_ago($h['created_at'])) ?></span>
                    <?php if ($h['status'] === 'completed'): ?><span class="status-badge tone-<?= e($r['overall']['tone'] ?? 'secondary') ?> mt-1"><?= e($r['overall']['label'] ?? 'Completed') ?></span>
                    <?php else: ?><span class="status-badge tone-<?= $h['status'] === 'failed' ? 'danger' : 'secondary' ?> mt-1"><?= e(ucfirst($h['status'])) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <?php if ($general): ?>
        <div class="card-x mt-4"><div class="card-head"><h2>General analyses</h2></div><div class="list-group list-group-flush">
            <?php foreach ($general as $h): ?>
                <a class="list-group-item list-group-item-action small" href="<?= e(url('app/ai/result.php', ['id' => $h['public_id']])) ?>"><b><?= e(mb_strimwidth($h['source_label'], 0, 60, '…')) ?></b>
                    <span class="d-block text-muted"><?= e(time_ago($h['created_at'])) ?> · <?= e($h['status']) ?></span></a>
            <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
