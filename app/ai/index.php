<?php
/**
 * IMFlow AI Assistant hub: the tools available to the user's role and their recent AI activity.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
$recent = db_all("SELECT public_id, analysis_type, source_label, status, provider, created_at,
                         (SELECT count(*) FROM ai_suggestions s WHERE s.analysis_id = a.id) AS n
                    FROM ai_analysis_results a WHERE user_id = :u ORDER BY created_at DESC LIMIT 10", ['u' => $user['id']]);
$comparisons = db_all("SELECT c.id, c.status, c.verification_status, c.created_at, s.reference_no, vf.version_no AS from_no, vt.version_no AS to_no
                         FROM ai_revision_comparisons c JOIN submissions s ON s.id = c.submission_id JOIN revisions vf ON vf.id = c.from_revision_id
                    LEFT JOIN revisions vt ON vt.id = c.to_revision_id WHERE c.requested_by = :u ORDER BY c.created_at DESC LIMIT 5", ['u' => $user['id']]);
$usage = AIService::usageCounts((int) $user['id']);

$pageTitle = 'IMFlow AI Assistant';
$pageDesc = 'AI suggestions for preparing, reviewing and managing instructional materials.';
$activeNav = 'ai';
$breadcrumbs = [['IMFlow AI', null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?= ai_notice() ?>
<?= ai_dashboard_section($user) ?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card-x h-100"><div class="card-head"><div><h2>My recent AI results</h2><p class="sub">Only you (and administrators) can open these</p></div></div>
            <?php if (!$recent && !$comparisons): ?>
                <div class="card-body"><?= empty_state('No AI results yet', 'Run one of the tools above to see results here.', 'stars') ?></div>
            <?php else: ?>
            <div class="table-responsive"><table class="table table-x mb-0">
                <thead><tr><th>Tool</th><th>Source</th><th>Status</th><th>When</th></tr></thead><tbody>
                <?php foreach ($recent as $r): [$label, $icon] = AI_TYPE_META[$r['analysis_type']]; ?>
                    <tr><td><a href="<?= e(url('app/ai/result.php', ['id' => $r['public_id']])) ?>"><i class="bi bi-<?= e($icon) ?> me-1"></i><?= e($label) ?></a></td>
                        <td class="small"><?= e(mb_strimwidth($r['source_label'], 0, 60, '…')) ?><?php if ($r['n']): ?> <span class="chip"><?= (int) $r['n'] ?> suggestions</span><?php endif; ?></td>
                        <td><span class="status-badge tone-<?= $r['status'] === 'completed' ? 'success' : ($r['status'] === 'failed' ? 'danger' : 'secondary') ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                        <td class="small text-muted"><?= e(time_ago($r['created_at'])) ?></td></tr>
                <?php endforeach; ?>
                <?php foreach ($comparisons as $c): ?>
                    <tr><td><a href="<?= e(url('app/ai/revision.php', ['id' => $c['id']])) ?>"><i class="bi bi-arrow-left-right me-1"></i>AI Revision Assistant</a></td>
                        <td class="small"><?= e($c['reference_no']) ?> · v<?= (int) $c['from_no'] ?> → <?= $c['to_no'] ? 'v' . (int) $c['to_no'] : 'draft' ?></td>
                        <td><span class="status-badge tone-<?= $c['status'] === 'completed' ? 'success' : ($c['status'] === 'failed' ? 'danger' : 'secondary') ?>"><?= e(ucfirst($c['status'])) ?></span></td>
                        <td class="small text-muted"><?= e(time_ago($c['created_at'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card-x mb-4"><div class="card-head"><h2>My AI usage</h2></div><div class="card-body">
            <div class="d-flex justify-content-between small mb-1"><span>This hour</span><b><?= $usage['hour'] ?> / <?= $usage['hour_limit'] ?></b></div>
            <div class="progress mb-3" style="height:6px"><div class="progress-bar" style="width:<?= min(100, round($usage['hour'] / $usage['hour_limit'] * 100)) ?>%"></div></div>
            <div class="d-flex justify-content-between small mb-1"><span>Today</span><b><?= $usage['day'] ?> / <?= $usage['day_limit'] ?></b></div>
            <div class="progress" style="height:6px"><div class="progress-bar" style="width:<?= min(100, round($usage['day'] / $usage['day_limit'] * 100)) ?>%"></div></div>
        </div></div>
        <div class="card-x"><div class="card-head"><h2>How IMFlow uses AI</h2></div><div class="card-body small">
            <ul class="ps-3 mb-0 d-grid gap-2">
                <li>Every AI result is labelled <?= ai_label() ?> and saved with the provider and model used.</li>
                <li>AI never approves, rejects or scores a material. Reviewers choose all scores; the administrator records decisions.</li>
                <li>The writing assistant never changes your uploaded file. Edits you accept go into a separate copy you download.</li>
                <li>API keys stay on the server. Material content goes to an external provider only with the institution's authorization.</li>
            </ul>
        </div></div>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
