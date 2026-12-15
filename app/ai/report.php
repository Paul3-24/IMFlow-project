<?php
/**
 * BISU template comparison report. Read-only; owner, admins, and (for reports
 * on a submission) IMDC staff, assigned reviewers and the material's author.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
try {
    $an = TemplateComparisonService::load((string) ($_GET['id'] ?? ''), $user);
} catch (AIException $e) {
    abort(404, $e->getMessage());
}
$r = $an['result'];
$doc = $r['document'] ?? [];
$v = $an['version'];
$S = TemplateComparisonService::class;
$badge = fn(string $k) => '<span class="status-badge tone-' . $S::STATUS_TONES[$k] . '"><i class="bi bi-' . $S::STATUS_ICONS[$k] . '"></i>' . $S::STATUSES[$k] . '</span>';
$method = ['rule' => ['Measured by IMFlow', 'rulers'], 'ai' => ['AI review', 'stars'], 'rule+ai' => ['IMFlow rules + AI', 'intersect'], 'none' => ['Manual check', 'person-check']];
$template = array_filter($an['findings'], fn($f) => $f['is_template_requirement']);
$general = array_filter($an['findings'], fn($f) => !$f['is_template_requirement']);
$groups = [];
foreach ($template as $f) $groups[$f['category']][] = $f;
$own = (int) $an['user_id'] === (int) $user['id'];
$isDemo = (bool) ($doc['template_is_demo'] ?? ($v['is_demo'] ?? false));

$pageTitle = 'BISU Template Comparison Report';
$pageDesc = $doc['title'] ?? $an['source_label'];
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], ['AI Document Analyzer', url('app/ai/analyze.php')], ['Report', null]];
$pageActions = '';
if ($an['submission_id']) $pageActions .= '<a class="btn btn-light btn-sm" href="' . e(submission_link((int) $an['submission_id'])) . '"><i class="bi bi-box-arrow-up-right"></i>Submission</a>';
if ($an['status'] === 'completed') {
    $pageActions .= '<button class="btn btn-light btn-sm" type="button" data-print><i class="bi bi-printer"></i>Print / Save as PDF</button>'
        . '<a class="btn btn-primary btn-sm" href="' . e(url('app/ai/report-download.php', ['id' => $an['public_id']])) . '"><i class="bi bi-download"></i>Download report (DOCX)</a>';
}
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="report-print-head">IMFlow · BISU Candijay Campus IMDC · BISU Template Comparison Report · generated <?= e(fmt_datetime($an['completed_at'] ?? $an['created_at'])) ?></div>
<div class="ai-result-meta mb-3">
    <?= ai_label('AI-assisted report') ?>
    <span><i class="bi bi-cpu"></i><?= $an['provider'] === 'rules' ? 'IMFlow rules only (no AI)' : e((config('ai.providers')[$an['provider']]['label'] ?? $an['provider']) . ($an['provider'] !== 'mock' ? ' · ' . $an['model'] : '')) ?></span>
    <span><i class="bi bi-clock"></i><?= e(fmt_datetime($an['created_at'])) ?></span>
    <?php if (!$own): ?><span class="text-warning"><i class="bi bi-eye"></i>Requested by <?= e($an['requested_by']) ?> (read-only)</span><?php endif; ?>
</div>

<?php if ($an['status'] === 'failed'): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><b>This analysis failed.</b> <?= e($an['error_message']) ?> <a href="<?= e(url('app/ai/analyze.php')) ?>">Try again</a>.</div></div>
<?php elseif ($an['status'] === 'pending'): ?>
    <div class="alert alert-info"><i class="bi bi-hourglass-split"></i><div>This analysis is still running or was interrupted. Refresh in a moment.</div></div>
<?php else: ?>

<?php if ($isDemo): ?>
<div class="alert alert-warning"><i class="bi bi-cone-striped"></i><div><b>Demonstration template.</b> This report used placeholder requirements that are <b>not official BISU standards</b>. It does not show compliance with BISU or IMDC requirements.</div></div>
<?php endif; ?>
<div class="alert alert-info"><i class="bi bi-info-circle-fill"></i><div>This is an AI-assisted preliminary report to help you improve your material. It is <b>not</b> an approval, rejection or official evaluation. IMDC reviewers remain responsible for the official review.</div></div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card-x h-100"><div class="card-head"><h2>Document information</h2></div>
            <dl class="report-dl card-body">
                <dt>Document title</dt><dd><?= e($doc['title'] ?? '—') ?></dd>
                <dt>Faculty member</dt><dd><?= e($doc['faculty'] ?? '—') ?></dd>
                <dt>Material type</dt><dd><?= e($doc['material_type'] ?? '—') ?></dd>
                <dt>Filename</dt><dd class="text-break"><?= e($doc['filename'] ?? '—') ?></dd>
                <dt>Submission version</dt><dd><?= e($doc['submission_version'] ?? '—') ?><?= !empty($doc['reference_no']) ? ' · ' . e($doc['reference_no']) : '' ?></dd>
                <dt>BISU template</dt><dd><?= e($doc['template'] ?? '—') ?><?= $isDemo ? ' <span class="status-badge tone-warning">Demo</span>' : '' ?></dd>
                <dt>Template version</dt><dd><?= e($doc['template_version'] ?? '—') ?><?= !empty($doc['guideline_reference']) ? ' · ' . e($doc['guideline_reference']) : '' ?></dd>
                <dt>Analysis date</dt><dd><?= e(fmt_datetime($an['completed_at'] ?? $an['created_at'])) ?></dd>
            </dl>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card-x h-100"><div class="card-head"><h2>Analysis summary</h2></div><div class="card-body">
            <div class="report-overall tone-<?= e($r['overall']['tone'] ?? 'secondary') ?>">
                <span class="small text-uppercase fw-semibold">Overall result (preliminary)</span>
                <b><?= e($r['overall']['label'] ?? '—') ?></b><span><?= e($r['overall']['text'] ?? '') ?></span>
            </div>
            <div class="report-counts">
                <?php foreach ($S::STATUSES as $k => $label): ?>
                <button type="button" class="report-count tone-<?= $S::STATUS_TONES[$k] ?>" data-finding-filter="<?= $k ?>"><b><?= (int) ($r['counts'][$k] ?? 0) ?></b><span><?= $k === 'missing' ? 'Missing requirements' : ($k === 'passed' ? 'Requirements passed' : ($k === 'needs_improvement' ? 'Need improvement' : 'Could not be verified')) ?></span></button>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($r['summary'])): ?><p class="mt-3 mb-0"><?= ai_label() ?> <?= e($r['summary']) ?></p><?php endif; ?>
            <?php foreach ($r['notes'] ?? [] as $n): ?><p class="small text-muted mt-2 mb-0"><i class="bi bi-info-circle me-1"></i><?= e($n) ?></p><?php endforeach; ?>
        </div></div>
    </div>
</div>

<?php if (!empty($r['profile'])): ?>
<div class="card-x mt-4"><div class="card-head"><div><h2>Measured from the file</h2><p class="sub">Read directly from the <?= e($r['profile']['format'] ?? '') ?> by IMFlow, without AI</p></div></div>
    <div class="card-body"><div class="profile-grid">
        <?php foreach (['pages' => 'Pages', 'words' => 'Words', 'paper' => 'Paper', 'margins' => 'Margins', 'font' => 'Main body font', 'size' => 'Main body size', 'spacing' => 'Line spacing', 'alignment' => 'Alignment', 'headings' => 'Headings found', 'tables' => 'Tables', 'images' => 'Images', 'page_numbers' => 'Page numbers'] as $k => $label):
            if (!isset($r['profile'][$k])) continue; ?>
            <div><span><?= e($label) ?></span><b><?= e((string) $r['profile'][$k]) ?></b></div>
        <?php endforeach; ?>
    </div></div></div>
<?php endif; ?>

<div class="card-x mt-4">
    <div class="card-head flex-wrap gap-2"><div><h2>Detailed findings</h2><p class="sub"><?= count($template) ?> requirement(s) of <?= e($doc['template'] ?? 'the template') ?></p></div>
        <div class="btn-group btn-group-sm flex-wrap no-print" role="group" aria-label="Filter findings">
            <button type="button" class="btn btn-light active" data-finding-filter="all">All</button>
            <?php foreach ($S::STATUSES as $k => $label): ?><button type="button" class="btn btn-light" data-finding-filter="<?= $k ?>"><?= e($label) ?></button><?php endforeach; ?>
        </div>
    </div>
    <div class="card-body">
    <?php foreach (TemplateService::CATEGORIES as $cat => $catLabel): if (empty($groups[$cat])) continue; ?>
        <section class="finding-group" data-finding-group>
            <h3><?= e($catLabel) ?></h3>
            <?php foreach ($groups[$cat] as $f): [$mLabel, $mIcon] = $method[$f['method']] ?? $method['none']; ?>
            <article class="finding is-<?= e($f['status']) ?>" data-finding="<?= e($f['status']) ?>">
                <div class="finding-head">
                    <div><b><?= e($f['requirement_name']) ?></b> <span class="chip"><i class="bi bi-<?= $mIcon ?> me-1"></i><?= e($mLabel) ?></span><?= $f['location'] ? ' <span class="small text-muted">' . e($f['location']) . '</span>' : '' ?></div>
                    <?= $badge($f['status']) ?>
                </div>
                <dl class="finding-dl">
                    <dt>Expected BISU standard</dt><dd><?= e($f['expected']) ?></dd>
                    <dt>Actual document finding</dt><dd><?= e($f['actual'] ?: '—') ?></dd>
                    <?php if ($f['explanation']): ?><dt>Explanation</dt><dd><?= e($f['explanation']) ?></dd><?php endif; ?>
                    <?php if ($f['evidence']): ?><dt>Evidence (quoted)</dt><dd class="finding-quote">“<?= e($f['evidence']) ?>”</dd><?php endif; ?>
                    <?php if ($f['suggestion'] && $f['status'] !== 'passed'): ?><dt>Suggested improvement</dt><dd class="finding-sugg"><?= e($f['suggestion']) ?></dd><?php endif; ?>
                </dl>
            </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
    </div>
</div>

<?php if ($general): ?>
<div class="card-x mt-4"><div class="card-head"><div><h2>General writing quality</h2><p class="sub">AI review of the writing. These are not BISU template requirements and are not counted above.</p></div><?= ai_label() ?></div>
    <div class="card-body">
    <?php foreach ($general as $f): ?>
        <article class="finding is-<?= e($f['status']) ?>">
            <div class="finding-head"><b><?= e($f['requirement_name']) ?></b><?= $badge($f['status']) ?></div>
            <dl class="finding-dl">
                <?php if ($f['actual']): ?><dt>Observation</dt><dd><?= e($f['actual']) ?></dd><?php endif; ?>
                <?php if ($f['explanation']): ?><dt>Explanation</dt><dd><?= e($f['explanation']) ?></dd><?php endif; ?>
                <?php if ($f['evidence']): ?><dt>Examples</dt><dd class="finding-quote"><?= nl2br(e($f['evidence'])) ?></dd><?php endif; ?>
                <?php if ($f['suggestion'] && $f['status'] !== 'passed'): ?><dt>Suggestion</dt><dd class="finding-sugg"><?= e($f['suggestion']) ?></dd><?php endif; ?>
            </dl>
        </article>
    <?php endforeach; ?>
    </div></div>
<?php endif; ?>

<?php if (!empty($r['recommendations'])): ?>
<div class="card-x mt-4"><div class="card-head"><div><h2>AI recommendations</h2><p class="sub">Next steps to improve the material, most important first</p></div><?= ai_label() ?></div>
    <div class="card-body"><ol class="report-recs">
        <?php foreach ($r['recommendations'] as $rec): ?>
            <li><?= ai_severity_badge($rec['priority'] ?? 'medium') ?> <?= e($rec['text']) ?></li>
        <?php endforeach; ?>
    </ol></div></div>
<?php endif; ?>

<p class="small text-muted mt-4">Formatting results come from measurements of the file. Content and writing results come from the AI and must be checked by a person. “Unable to verify” is never counted as passed. Template version <?= e($doc['template_version'] ?? '') ?> is kept with this report, so later template changes do not alter it.</p>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
