<?php
/**
 * Administrator: materials awaiting a final decision, and decision history.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_perm('approvals.decide');

$ready = db_all("SELECT q.*, r.done, r.avg_score, r.recs, o.open
    FROM (" . submission_select_sql() . " WHERE s.status IN ('under_review','resubmitted')) q,
    LATERAL (SELECT count(*) FILTER (WHERE rv.status = 'submitted') AS done,
                    round(avg(rv.overall_score) FILTER (WHERE rv.status = 'submitted'), 0) AS avg_score,
                    string_agg(rv.recommendation, ',') FILTER (WHERE rv.status = 'submitted') AS recs
               FROM reviews rv WHERE rv.submission_id = q.id) r,
    LATERAL (SELECT count(*) AS open FROM reviewer_assignments ra JOIN revisions v ON v.id = ra.revision_id
              WHERE ra.submission_id = q.id AND v.version_no = q.current_version AND ra.status IN ('assigned','in_progress')) o
    WHERE r.done > 0
    ORDER BY o.open, q.updated_at");
$history = db_all("SELECT a.*, m.title, s.reference_no, s.id AS sid, v.version_no, u.first_name, u.last_name, f.first_name AS ff, f.last_name AS fl
    FROM approvals a JOIN submissions s ON s.id = a.submission_id JOIN instructional_materials m ON m.id = s.material_id
    JOIN revisions v ON v.id = a.revision_id JOIN users u ON u.id = a.decided_by JOIN users f ON f.id = m.faculty_id
    ORDER BY a.decided_at DESC LIMIT 25");
$summary = db_all('SELECT decision, count(*) AS n FROM approvals GROUP BY decision');
$sumMap = array_column($summary, 'n', 'decision');

$pageTitle = 'Approvals';
$pageDesc = 'Record final decisions once reviewers have submitted their evaluations.';
$activeNav = 'approvals';
$breadcrumbs = [['Approvals', null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="row g-3 mb-4">
    <?php foreach (['approved' => 'patch-check', 'approved_minor' => 'check2-circle', 'major_revisions' => 'arrow-repeat', 'rejected' => 'x-octagon'] as $k => $ic): [$l, $t] = decision_meta($k); ?>
        <div class="col-6 col-xl-3"><?= stat_card($l, (int) ($sumMap[$k] ?? 0), $ic, $t, 'All time') ?></div>
    <?php endforeach; ?>
</div>
<div class="card-x mb-4">
    <div class="card-head"><div><h2>Awaiting decision</h2><p class="sub"><?= count($ready) ?> material(s) with at least one submitted review</p></div></div>
    <div class="card-body p-0">
        <?php if (!$ready): ?><?= empty_state('Nothing waiting', 'Materials appear here after reviewers submit their evaluations.', 'patch-check') ?><?php else: ?>
        <div class="table-responsive"><table class="table table-x">
            <thead><tr><th>Material</th><th>Faculty</th><th>Version</th><th>Reviews</th><th>Avg score</th><th>Recommendations</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ready as $s): ?>
                <tr>
                    <td class="title-cell"><a href="<?= e(submission_link((int) $s['id'])) ?>#decision"><?= e($s['title']) ?></a><small><?= e($s['reference_no']) ?> · <?= e($s['material_type']) ?></small></td>
                    <td class="text-nowrap"><?= e(full_name($s, 'faculty_')) ?><br><small class="text-muted"><?= e($s['department_code']) ?></small></td>
                    <td><span class="vtag">v<?= (int) $s['current_version'] ?></span> <?= $s['status'] === 'resubmitted' ? status_badge('resubmitted') : '' ?></td>
                    <td><?= (int) $s['done'] ?> done<?= $s['open'] ? '<br><small class="text-warning">' . (int) $s['open'] . ' still open</small>' : '' ?></td>
                    <td><span class="score-pill" style="font-size:1.1rem"><?= e((string) $s['avg_score']) ?><small>/100</small></span></td>
                    <td><?php foreach (array_count_values(explode(',', (string) $s['recs'])) as $rec => $n): ?><span class="chip me-1 mb-1"><?= e(recommendation_label($rec)) ?><?= $n > 1 ? ' ×' . $n : '' ?></span><?php endforeach; ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= e(submission_link((int) $s['id'])) ?>#decision">Review &amp; decide</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>
<div class="card-x">
    <div class="card-head"><h2>Recent decisions</h2></div>
    <div class="card-body p-0">
        <?php if (!$history): ?><p class="text-muted p-4 mb-0">No decisions recorded yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-x">
            <thead><tr><th>Material</th><th>Decision</th><th>Version</th><th>Decided by</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): [$l, $t] = decision_meta($h['decision']); ?>
                <tr><td class="title-cell"><a href="<?= e(submission_link((int) $h['sid'])) ?>"><?= e($h['title']) ?></a><small><?= e($h['reference_no']) ?> · <?= e($h['ff'] . ' ' . $h['fl']) ?></small></td>
                    <td><span class="status-badge tone-<?= $t ?>"><?= e($l) ?></span></td><td>v<?= (int) $h['version_no'] ?></td>
                    <td><?= e(full_name($h)) ?></td><td class="small text-muted text-nowrap"><?= e(fmt_datetime($h['decided_at'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
