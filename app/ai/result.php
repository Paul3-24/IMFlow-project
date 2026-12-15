<?php
/**
 * View one AI result (document analysis, writing assistant or preliminary evaluation)
 * and accept / edit / reject its suggestions.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
try {
    $an = DocumentAnalysisService::loadByPublicId((string) ($_GET['id'] ?? ''), $user);
} catch (AIException $e) {
    abort(404, $e->getMessage());
}
if ($an['analysis_type'] === 'workflow_insights') {
    redirect('app/ai/insights.php', ['id' => $_GET['id']]);
}
$own = (int) $an['user_id'] === (int) $user['id'];
$sugs = db_all('SELECT * FROM ai_suggestions WHERE analysis_id = :a ORDER BY sort_order, id', ['a' => $an['id']]);
$counts = ai_status_counts($sugs);
$r = $an['result'];
$sub = $an['submission_id'] ? load_submission((int) $an['submission_id']) : null;
[$typeLabel, $typeIcon] = AI_TYPE_META[$an['analysis_type']];
$assignment = $an['assignment_id'] ? db_one('SELECT ra.*, r.user_id AS reviewer_user_id FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id WHERE ra.id = :id', ['id' => $an['assignment_id']]) : null;
$canFillReview = $assignment && (int) $assignment['reviewer_user_id'] === (int) $user['id'] && in_array($assignment['status'], ['assigned', 'in_progress'], true) && $sub && $sub['status'] === 'under_review';

$pageTitle = $typeLabel;
$pageDesc = $an['source_label'];
$activeNav = 'ai';
$back = match ($an['analysis_type']) { 'writing_assistant' => 'app/ai/writing.php', 'preliminary_evaluation' => 'app/ai/evaluate.php', default => 'app/ai/analyze.php' };
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], [$typeLabel, url($back)], ['Result', null]];
$pageActions = '';
if ($sub) $pageActions .= '<a class="btn btn-light btn-sm" href="' . e(submission_link((int) $sub['id'])) . '"><i class="bi bi-box-arrow-up-right"></i>' . e($sub['reference_no']) . '</a>';
if ($an['analysis_type'] === 'writing_assistant' && $an['status'] === 'completed' && $own) {
    $pageActions .= '<a class="btn btn-primary btn-sm" href="' . e(url('app/ai/edited-copy.php', ['id' => $an['public_id']])) . '" data-edited-copy><i class="bi bi-download"></i>Download edited copy</a>';
}
require APP_ROOT . '/includes/layout/app_top.php';
$sevOrder = fn($x) => ['high' => 0, 'medium' => 1, 'low' => 2][$x['severity'] ?? $x['priority'] ?? 'medium'] ?? 1;
?>
<div class="ai-result-meta mb-3">
    <?= ai_label() ?>
    <span><i class="bi bi-cpu"></i><?= e(config('ai.providers')[$an['provider']]['label'] ?? $an['provider']) ?><?= $an['provider'] !== 'mock' ? ' · ' . e($an['model']) : '' ?></span>
    <span><i class="bi bi-clock"></i><?= e(fmt_datetime($an['created_at'])) ?></span>
    <?php if ($an['duration_ms']): ?><span><i class="bi bi-stopwatch"></i><?= number_format($an['duration_ms'] / 1000, 1) ?> s</span><?php endif; ?>
    <?php if (!empty($an['request_meta']['extraction'])): ?><span><i class="bi bi-file-text"></i>Text via <?= e($an['request_meta']['extraction']) ?></span><?php endif; ?>
    <?php if (!$own): ?><span class="text-warning"><i class="bi bi-eye"></i>Viewing another user's result (read-only)</span><?php endif; ?>
</div>

<?php if ($an['status'] === 'failed'): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><b>This AI request failed.</b> <?= e($an['error_message']) ?></div></div>
<?php elseif ($an['status'] === 'pending'): ?>
    <div class="alert alert-info"><i class="bi bi-hourglass-split"></i><div>This request is still running or was interrupted. Refresh in a moment, or run it again.</div></div>
<?php else: ?>
    <?php if ($an['was_truncated'] || !empty($r['truncated'])): ?>
        <div class="alert alert-warning"><i class="bi bi-scissors"></i><div>The document was longer than the AI limit, so only the first <?= number_format((int) $an['sent_chars']) ?> of <?= number_format((int) $an['source_chars']) ?> characters were analyzed.</div></div>
    <?php endif; ?>
    <?php if (!empty($an['request_meta']['redactions']) && array_sum($an['request_meta']['redactions'])): ?>
        <p class="small text-muted"><i class="bi bi-incognito me-1"></i>Masked before sending: <?= e(implode(', ', array_filter(array_map(fn($k, $v) => $v ? "$v $k" . ($v > 1 ? 's' : '') : '', array_keys($an['request_meta']['redactions']), $an['request_meta']['redactions'])))) ?>.</p>
    <?php endif; ?>

<?php /* ------------------------------------------------ DOCUMENT ANALYSIS */ ?>
<?php if ($an['analysis_type'] === 'document_analysis'): ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-x mb-4"><div class="card-head"><div><h2>Summary</h2><p class="sub"><?= (int) ($r['paragraph_count'] ?? 0) ?> paragraphs analyzed</p></div><?= ai_label() ?></div>
                <div class="card-body"><p style="white-space:pre-line"><?= e($r['summary'] ?? '') ?></p>
                    <?php if (!empty($r['key_topics'])): ?><div class="d-flex flex-wrap gap-2"><?php foreach ($r['key_topics'] as $t): ?><span class="chip"><?= e($t) ?></span><?php endforeach; ?></div><?php endif; ?>
                </div></div>

            <div class="card-x mb-4"><div class="card-head"><div><h2>Organization</h2></div></div><div class="card-body">
                <p><?= e($r['organization']['assessment'] ?? '') ?></p>
                <div class="row g-3">
                    <div class="col-md-6"><b class="small-caps text-success">Strengths</b><ul class="small ps-3 mt-1 mb-0"><?php foreach ($r['organization']['strengths'] ?? [] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?><?php if (empty($r['organization']['strengths'])): ?><li class="text-muted">None noted</li><?php endif; ?></ul></div>
                    <div class="col-md-6"><b class="small-caps text-warning">Issues</b><ul class="small ps-3 mt-1 mb-0"><?php foreach ($r['organization']['issues'] ?? [] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?><?php if (empty($r['organization']['issues'])): ?><li class="text-muted">None noted</li><?php endif; ?></ul></div>
                </div></div></div>

            <div class="card-x"><div class="card-head"><div><h2>Findings &amp; recommendations</h2><p class="sub">Mark each as accepted (you will act on it) or rejected (not applicable). This helps you keep track; it changes nothing else.</p></div></div>
                <div class="card-body">
                    <div class="ai-filter mb-3" data-ai-filter>
                        <?php $cats = array_count_values(array_column($sugs, 'category')); ?>
                        <button type="button" class="chip on" data-filter="">All (<?= count($sugs) ?>)</button>
                        <?php foreach ($cats as $c => $n): ?><button type="button" class="chip" data-filter="<?= e($c) ?>"><?= e(AI_CATEGORY_LABELS[$c] ?? $c) ?> (<?= $n ?>)</button><?php endforeach; ?>
                    </div>
                    <?php if (!$sugs): ?><p class="text-muted mb-0">The AI found nothing to flag.</p><?php endif; ?>
                    <?php foreach ($sugs as $s): ?><div data-cat="<?= e($s['category']) ?>"><?= ai_suggestion_card($s, $own, 'Accept') ?></div><?php endforeach; ?>
                </div></div>
        </div>
        <div class="col-xl-4">
            <div class="card-x mb-4"><div class="card-head"><h2>Sections</h2></div><div class="card-body small">
                <b class="small-caps text-success">Found</b>
                <ul class="list-unstyled mt-1"><?php foreach ($r['sections_found'] ?? [] as $s): ?><li><i class="bi bi-check-circle text-success me-1"></i><?= e($s['section']) ?> <span class="text-muted"><?= e($s['location']) ?></span></li><?php endforeach; ?></ul>
                <b class="small-caps text-danger">Missing or incomplete</b>
                <ul class="list-unstyled mt-1 mb-0"><?php foreach ($r['missing_sections'] ?? [] as $s): ?><li class="mb-1"><i class="bi bi-exclamation-circle text-danger me-1"></i><b><?= e(AIService::str($s['section'] ?? '')) ?></b> <span class="text-muted">— <?= e(AIService::str($s['reason'] ?? '')) ?></span></li><?php endforeach; ?>
                <?php if (empty($r['missing_sections'])): ?><li class="text-muted">None detected</li><?php endif; ?></ul>
            </div></div>
            <div class="card-x"><div class="card-head"><h2>Your review of these findings</h2></div><div class="card-body small" data-sugg-summary>
                <?= $counts['accepted'] + $counts['modified'] ?> accepted · <?= $counts['rejected'] ?> rejected · <?= $counts['pending'] ?> not reviewed yet
            </div></div>
        </div>
    </div>

<?php /* ------------------------------------------------ WRITING ASSISTANT */ ?>
<?php elseif ($an['analysis_type'] === 'writing_assistant'): ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-x mb-4"><div class="card-head"><div><h2>Overview</h2></div><?= ai_label() ?></div><div class="card-body"><p class="mb-0"><?= e($r['overview'] ?? '') ?></p>
                <?php if (!empty($r['unverifiable_dropped'])): ?><p class="small text-muted mt-2 mb-0"><?= (int) $r['unverifiable_dropped'] ?> suggestion(s) were left out because the quoted text could not be found in the document.</p><?php endif; ?></div></div>
            <div class="card-x"><div class="card-head"><div><h2>Suggestions</h2><p class="sub">Accept, edit or reject each one. Your original document is not changed.</p></div></div>
                <div class="card-body">
                    <div class="ai-filter mb-3" data-ai-filter>
                        <?php $cats = array_count_values(array_column($sugs, 'category')); ?>
                        <button type="button" class="chip on" data-filter="">All (<?= count($sugs) ?>)</button>
                        <?php foreach ($cats as $c => $n): ?><button type="button" class="chip" data-filter="<?= e($c) ?>"><?= e(AI_CATEGORY_LABELS[$c] ?? $c) ?> (<?= $n ?>)</button><?php endforeach; ?>
                    </div>
                    <?php if (!$sugs): ?><?= empty_state('No suggestions', 'The AI did not find anything to change.', 'check2-circle') ?><?php endif; ?>
                    <?php foreach ($sugs as $s): ?>
                        <div data-cat="<?= e($s['category']) ?>">
                            <?php if ($s['paragraph_index'] !== null && isset($r['paragraphs'][$s['paragraph_index']])): ?>
                                <details class="ai-context"><summary>P<?= (int) $s['paragraph_index'] + 1 ?> context</summary><p><?= e(mb_strimwidth($r['paragraphs'][$s['paragraph_index']], 0, 900, '…')) ?></p></details>
                            <?php endif; ?>
                            <?= ai_suggestion_card($s, $own, $s['suggested_text'] !== null ? 'Accept edit' : 'Noted') ?>
                        </div>
                    <?php endforeach; ?>
                </div></div>
        </div>
        <div class="col-xl-4">
            <div class="card-x position-sticky" style="top:calc(var(--topbar-h) + 1rem)"><div class="card-head"><h2>Edited copy</h2></div><div class="card-body small">
                <p data-sugg-summary><b><?= $counts['accepted'] + $counts['modified'] ?></b> accepted · <b><?= $counts['rejected'] ?></b> rejected · <b><?= $counts['pending'] ?></b> to review</p>
                <p class="text-muted">The download is a new Word file containing the analyzed text with only your accepted edits applied. Formatting, images and tables from the original are not carried over, so use it as a working copy.</p>
                <?php if ($own): ?><a class="btn btn-primary w-100" href="<?= e(url('app/ai/edited-copy.php', ['id' => $an['public_id']])) ?>"><i class="bi bi-download"></i>Download edited copy (.docx)</a><?php endif; ?>
                <?php if ($sub && (int) $sub['faculty_id'] === (int) $user['id'] && $sub['status'] === 'revision_required'): ?>
                    <a class="btn btn-light w-100 mt-2" href="<?= e(url('app/revise.php', ['id' => $sub['id']])) ?>"><i class="bi bi-upload"></i>Go to revise &amp; resubmit</a>
                <?php endif; ?>
            </div></div>
        </div>
    </div>

<?php /* ------------------------------------------- PRELIMINARY EVALUATION */ ?>
<?php else: ?>
    <div class="alert alert-info"><i class="bi bi-person-check"></i><div><b>Preliminary only.</b> <?= e($r['notice'] ?? '') ?> Accept or edit the feedback you agree with, reject the rest, then copy the accepted text into your review draft.</div></div>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-x mb-4"><div class="card-head"><div><h2>Overall</h2></div><?= ai_label('preliminary') ?></div><div class="card-body"><p class="mb-0" style="white-space:pre-line"><?= e($r['overall_summary'] ?? '') ?></p></div></div>
            <?php $byCrit = []; foreach ($sugs as $s) { if ($s['category'] === 'criterion_feedback') $byCrit[(int) $s['criterion_id']] = $s; } ?>
            <?php foreach ($r['criteria'] ?? [] as $c): $s = $byCrit[$c['criterion_id']] ?? null; ?>
                <div class="card-x mb-3"><div class="card-head"><div><h2><?= e($c['name']) ?></h2></div>
                    <?php if ($c['suggested_score'] !== null): ?><span class="score-hint" title="Advisory only — never copied into your review">AI suggests <b><?= (int) $c['suggested_score'] ?></b>/<?= (int) $c['max_score'] ?></span><?php endif; ?></div>
                    <div class="card-body">
                        <div class="row g-3 mb-2 small">
                            <div class="col-md-6"><b class="small-caps text-success">Strengths</b><ul class="ps-3 mt-1 mb-0"><?php foreach ($c['strengths'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?><?php if (!$c['strengths']): ?><li class="text-muted">None noted</li><?php endif; ?></ul></div>
                            <div class="col-md-6"><b class="small-caps text-warning">Potential weaknesses</b><ul class="ps-3 mt-1 mb-0"><?php foreach ($c['weaknesses'] as $w): ?><li><?= e($w['issue']) ?><?= $w['location'] ? ' <span class="text-muted">(' . e($w['location']) . ')</span>' : '' ?><?php if ($w['explanation']): ?><div class="text-muted"><?= e($w['explanation']) ?></div><?php endif; ?></li><?php endforeach; ?><?php if (!$c['weaknesses']): ?><li class="text-muted">None noted</li><?php endif; ?></ul></div>
                        </div>
                        <?php if ($s): ?><?= ai_suggestion_card($s, $own, 'Accept feedback') ?><?php endif; ?>
                    </div></div>
            <?php endforeach; ?>
            <div class="card-x"><div class="card-head"><div><h2>Overall comment, revisions and sections to improve</h2></div></div><div class="card-body">
                <?php foreach ($sugs as $s): if ($s['category'] === 'criterion_feedback') continue; ?><?= ai_suggestion_card($s, $own, 'Accept') ?><?php endforeach; ?>
            </div></div>
        </div>
        <div class="col-xl-4">
            <div class="card-x position-sticky" style="top:calc(var(--topbar-h) + 1rem)"><div class="card-head"><h2>Use in my review</h2></div><div class="card-body small">
                <p data-sugg-summary><b><?= $counts['accepted'] + $counts['modified'] ?></b> accepted · <b><?= $counts['rejected'] ?></b> rejected · <b><?= $counts['pending'] ?></b> to review</p>
                <p class="text-muted">Copies accepted text into your review draft: criterion feedback into each criterion's remarks, the overall comment into the evaluation summary, and revisions into the recommended revisions. <b>Scores are never copied</b> — choose them yourself on the review form.</p>
                <?php if ($canFillReview): ?>
                    <button class="btn btn-primary w-100" type="button" data-ai-apply-review="<?= (int) $an['id'] ?>"><i class="bi bi-box-arrow-in-down"></i>Copy accepted into my review draft</button>
                    <?= ai_error_box() ?>
                <?php elseif ($assignment): ?>
                    <p class="text-muted fst-italic mb-0">This review is closed or not yours, so nothing can be copied.</p>
                <?php endif; ?>
                <?php if ($assignment): ?><a class="btn btn-light w-100 mt-2" href="<?= e(url('app/review.php', ['assignment' => $assignment['id']])) ?>"><i class="bi bi-clipboard-check"></i>Open the review form</a><?php endif; ?>
            </div></div>
        </div>
    </div>
<?php endif; ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
