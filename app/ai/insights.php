<?php
/**
 * AI Workflow Insights, AI Submission Analytics and Common Document Issues
 * (administrators and IMDC staff). Statistics are live SQL; the AI writes only
 * the briefing, which is number-checked against those statistics.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('admin', 'staff');
$blocked = ai_unavailable('insights', $user);
$days = in_array(int_param('days', 90), [30, 90, 180, 365], true) ? int_param('days', 90) : 90;

$brief = null;
if (!empty($_GET['id'])) {
    try {
        $brief = DocumentAnalysisService::loadByPublicId((string) $_GET['id'], $user);
    } catch (AIException $e) {
        abort(404, $e->getMessage());
    }
} else {
    $pid = db_val("SELECT public_id::text FROM ai_analysis_results WHERE analysis_type = 'workflow_insights' AND status = 'completed' AND user_id = :u ORDER BY created_at DESC LIMIT 1", ['u' => $user['id']]);
    if ($pid) $brief = DocumentAnalysisService::loadByPublicId($pid, $user);
}
$facts = InsightsService::facts($days);
$r = $brief['result'] ?? null;

$pageTitle = 'AI Workflow Insights';
$pageDesc = 'Live workflow statistics with an AI-written briefing for IMDC.';
$activeNav = 'ai';
$useCharts = true;
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], ['Workflow Insights', null]];
require APP_ROOT . '/includes/layout/app_top.php';
$s = $facts['status_counts'];
$waiting = ($s['submitted'] ?? 0) + ($s['resubmitted'] ?? 0) + ($s['initial_checking'] ?? 0) + ($s['awaiting_assignment'] ?? 0);
?>
<?= ai_notice(false) ?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><?= stat_card('Total submissions', $facts['total_submissions'], 'folder2-open', 'primary') ?></div>
    <div class="col-6 col-xl-3"><?= stat_card('Waiting for IMDC', $waiting, 'hourglass-split', 'warning', 'Check or assignment') ?></div>
    <div class="col-6 col-xl-3"><?= stat_card('Under review', $s['under_review'] ?? 0, 'eyeglasses', 'info') ?></div>
    <div class="col-6 col-xl-3"><?= stat_card('Overdue reviews', count($facts['overdue_reviews']), 'alarm', count($facts['overdue_reviews']) ? 'danger' : 'success') ?></div>
</div>

<div class="card-x mb-4">
    <div class="card-head"><div><h2><i class="bi bi-stars text-primary me-2"></i>AI briefing</h2>
        <p class="sub"><?= $brief ? 'Generated ' . e(fmt_datetime($brief['created_at'])) . ' from records of the last ' . (int) ($brief['request_meta']['days'] ?? 90) . ' days' : 'Not generated yet' ?></p></div>
        <?php if (!$blocked): ?>
        <form class="d-flex gap-2 align-items-center" data-ai-form="<?= e(url('api/ai.php', ['action' => 'insights'])) ?>">
            <select class="form-select form-select-sm" name="days" aria-label="Period" style="width:auto"><?php foreach ([30, 90, 180, 365] as $d): ?><option value="<?= $d ?>" <?= $d === $days ? 'selected' : '' ?>>Last <?= $d ?> days</option><?php endforeach; ?></select>
            <?= ai_submit_button($brief ? 'Refresh briefing' : 'Generate briefing', 'stars') ?>
        </form>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($blocked): ?><?= $blocked ?><?php endif; ?>
        <?= ai_error_box() ?>
        <?php if ($brief && $brief['status'] === 'failed'): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><?= e($brief['error_message']) ?></div></div>
        <?php elseif ($r): ?>
            <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><?= ai_label() ?>
                <?php $nc = $r['number_check'] ?? ['checked' => 0, 'unmatched' => []]; ?>
                <?php if (!$nc['unmatched']): ?><span class="status-badge tone-success"><i class="bi bi-check2-circle"></i>All <?= (int) $nc['checked'] ?> numbers match the database</span>
                <?php else: ?><span class="status-badge tone-danger"><i class="bi bi-exclamation-triangle"></i>Numbers not found in the records: <?= e(implode(', ', $nc['unmatched'])) ?> — treat them as unreliable</span><?php endif; ?>
            </div>
            <h3 class="h5"><?= e($r['headline']) ?></h3>
            <?php foreach ($r['summary'] as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
            <div class="row g-4 mt-1">
                <div class="col-lg-6"><h4 class="small-caps text-muted">Pending submissions</h4><p class="small"><?= e($r['pending_summary']) ?></p>
                    <h4 class="small-caps text-muted mt-3">Bottlenecks</h4><ul class="small ps-3"><?php foreach ($r['bottlenecks'] as $b): ?><li><b><?= e($b['stage']) ?>:</b> <?= e($b['observation']) ?></li><?php endforeach; ?><?php if (!$r['bottlenecks']): ?><li class="text-muted">None identified</li><?php endif; ?></ul></div>
                <div class="col-lg-6"><h4 class="small-caps text-muted">Monthly activity</h4><p class="small"><?= e($r['monthly_activity']) ?></p>
                    <h4 class="small-caps text-muted mt-3">Suggested next steps</h4><ul class="small ps-3"><?php foreach ($r['recommendations'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div>
            </div>
        <?php elseif (!$blocked): ?>
            <p class="text-muted mb-0">Generate a briefing to have the AI summarize the statistics below. The numbers on this page always come straight from the database.</p>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4 mb-4" id="analytics">
    <div class="col-xl-7"><div class="card-x h-100"><div class="card-head"><div><h2>AI Submission Analytics · monthly activity</h2><p class="sub">Live from the database · last 6 months</p></div></div>
        <div class="card-body"><div class="chart-box"><canvas data-chart="chart-ai-monthly" role="img" aria-label="Monthly workflow activity"></canvas></div></div>
        <?= json_data('chart-ai-monthly', ['type' => 'bar', 'data' => ['labels' => array_column($facts['monthly'], 'month'), 'datasets' => [
            ['label' => 'Submitted', 'data' => array_column($facts['monthly'], 'submitted')],
            ['label' => 'Reviews completed', 'data' => array_column($facts['monthly'], 'reviews_completed')],
            ['label' => 'Revision requests', 'data' => array_column($facts['monthly'], 'revision_requests'), 'color' => '#B7791F'],
            ['label' => 'Approved', 'data' => array_column($facts['monthly'], 'approved'), 'color' => '#1E9E6A']]]]) ?>
    </div></div>
    <div class="col-xl-5"><div class="card-x h-100"><div class="card-head"><div><h2>Time spent in each stage</h2><p class="sub">Average days, last <?= $days ?> days</p></div></div>
        <div class="table-responsive"><table class="table table-x mb-0"><thead><tr><th>Stage</th><th class="text-end">Avg days</th><th class="text-end">Now in stage</th></tr></thead><tbody>
        <?php foreach ($facts['stage_durations'] as $st): ?><tr><td><?= e($st['label']) ?></td><td class="text-end"><?= e($st['avg_days']) ?></td><td class="text-end"><?= (int) $st['currently_in_stage'] ?></td></tr><?php endforeach; ?>
        <?php if (!$facts['stage_durations']): ?><tr><td colspan="3" class="text-muted">No status history in this period.</td></tr><?php endif; ?>
        </tbody></table></div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-7"><div class="card-x h-100"><div class="card-head"><div><h2>Longest-waiting submissions</h2><p class="sub">Days since the last status change</p></div></div>
        <div class="table-responsive"><table class="table table-x mb-0"><thead><tr><th>Reference</th><th>Title</th><th>Status</th><th class="text-end">Days</th></tr></thead><tbody>
        <?php foreach ($facts['pending'] as $p): ?><tr><td class="text-nowrap"><?= e($p['reference_no']) ?></td><td class="small"><?= e(mb_strimwidth($p['title'], 0, 50, '…')) ?></td><td><?= status_badge($p['status']) ?></td><td class="text-end fw-semibold"><?= (int) $p['days_waiting'] ?></td></tr><?php endforeach; ?>
        <?php if (!$facts['pending']): ?><tr><td colspan="4" class="text-muted">Nothing pending.</td></tr><?php endif; ?>
        </tbody></table></div></div></div>
    <div class="col-xl-5"><div class="card-x h-100"><div class="card-head"><div><h2>Common reasons for revision requests</h2><p class="sub">Themes by AI; counts by IMFlow from the cited reviews</p></div></div>
        <div class="card-body small">
            <?php if ($r && $r['revision_themes']): ?>
                <?php foreach ($r['revision_themes'] as $t): ?><div class="d-flex justify-content-between gap-2 py-2 border-bottom"><div><b><?= e($t['theme']) ?></b><?php if ($t['example']): ?><div class="text-muted"><?= e($t['example']) ?></div><?php endif; ?></div><span class="chip"><?= (int) $t['count'] ?> review<?= $t['count'] > 1 ? 's' : '' ?></span></div><?php endforeach; ?>
            <?php else: ?><p class="text-muted mb-0"><?= count($facts['revision_reviews']) ?> review(s) requested revisions in this period. Generate a briefing to group them into themes.</p><?php endif; ?>
        </div></div></div>
</div>

<div class="row g-4" id="issues">
    <div class="col-lg-6"><div class="card-x h-100"><div class="card-head"><div><h2>Common document issues</h2><p class="sub">Categories of AI findings, last <?= $days ?> days</p></div></div>
        <div class="card-body"><?php if ($facts['ai_issue_categories']): $max = max(array_column($facts['ai_issue_categories'], 'n')); ?>
            <?php foreach ($facts['ai_issue_categories'] as $c): ?><div class="mb-2"><div class="d-flex justify-content-between small"><span><?= e(AI_CATEGORY_LABELS[$c['category']] ?? $c['category']) ?></span><b><?= (int) $c['n'] ?></b></div>
                <div class="progress" style="height:6px"><div class="progress-bar" style="width:<?= round($c['n'] / $max * 100) ?>%"></div></div></div><?php endforeach; ?>
        <?php else: ?><p class="text-muted small mb-0">No AI document analyses in this period.</p><?php endif; ?></div></div></div>
    <div class="col-lg-6"><div class="card-x h-100"><div class="card-head"><div><h2>Lowest-scoring criteria</h2><p class="sub">Average official reviewer score, % of maximum</p></div></div>
        <div class="table-responsive"><table class="table table-x mb-0"><thead><tr><th>Criterion</th><th class="text-end">Average</th><th class="text-end">Scores</th></tr></thead><tbody>
        <?php foreach ($facts['weak_criteria'] as $w): ?><tr><td><?= e($w['name']) ?></td><td class="text-end"><?= e($w['avg_percent']) ?>%</td><td class="text-end"><?= (int) $w['scores'] ?></td></tr><?php endforeach; ?>
        <?php if (!$facts['weak_criteria']): ?><tr><td colspan="3" class="text-muted">No submitted reviews in this period.</td></tr><?php endif; ?>
        </tbody></table></div></div></div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
