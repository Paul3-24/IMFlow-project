<?php
/**
 * Reviewer management: reviewer pool, workload, expertise and availability.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_perm('assignments.manage');

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'update') {
        $rid = int_param('reviewer_id');
        $load = max(1, min(50, int_param('max_load', 5)));
        db_exec('UPDATE reviewers SET max_load = :m, expertise = :e, is_active = :a WHERE id = :id',
            ['m' => $load, 'e' => mb_substr(trim((string) ($_POST['expertise'] ?? '')), 0, 255) ?: null, 'a' => !empty($_POST['is_active']), 'id' => $rid]);
        log_activity('reviewer.updated', 'reviewer', $rid);
        flash('success', 'Reviewer updated.');
    } elseif ($action === 'add' && can('users.manage')) {
        // Grant reviewer duty to an existing active user (e.g. a senior faculty member keeps their account; role becomes reviewer)
        $uid = int_param('user_id');
        $t = db_one("SELECT u.* FROM users u WHERE u.id = :id AND u.status = 'active'", ['id' => $uid]);
        if ($t) {
            db_exec("UPDATE users SET role_id = (SELECT id FROM roles WHERE name = 'reviewer') WHERE id = :id", ['id' => $uid]);
            db_exec('INSERT INTO reviewers (user_id, expertise) VALUES (:u, :e) ON CONFLICT (user_id) DO UPDATE SET is_active = TRUE',
                ['u' => $uid, 'e' => mb_substr(trim((string) ($_POST['expertise'] ?? '')), 0, 255) ?: null]);
            notify($uid, 'account', 'You are now an IMDC reviewer', 'IMDC added you to the reviewer pool. Assigned materials will appear in your dashboard.', url('app/dashboard.php'));
            log_activity('reviewer.updated', 'user', $uid, ['added' => true]);
            flash('success', full_name($t) . ' was added as a reviewer.');
        }
    }
    redirect('app/admin/reviewers.php');
}

$rows = db_all("SELECT r.*, u.first_name, u.last_name, u.email, u.status AS user_status, d.code AS dept,
        count(ra.id) FILTER (WHERE ra.status IN ('assigned','in_progress')) AS open,
        count(ra.id) FILTER (WHERE ra.status IN ('assigned','in_progress') AND ra.due_date < current_date) AS overdue,
        count(ra.id) FILTER (WHERE ra.status = 'completed') AS done,
        round(avg(EXTRACT(EPOCH FROM (ra.completed_at - ra.assigned_at)) / 86400) FILTER (WHERE ra.status = 'completed'), 1) AS avg_days
    FROM reviewers r JOIN users u ON u.id = r.user_id LEFT JOIN departments d ON d.id = u.department_id
    LEFT JOIN reviewer_assignments ra ON ra.reviewer_id = r.id
    GROUP BY r.id, u.id, d.code ORDER BY r.is_active DESC, u.last_name");
$candidates = can('users.manage') ? db_all("SELECT u.id, u.first_name, u.last_name, r.label FROM users u JOIN roles r ON r.id = u.role_id
    WHERE u.status = 'active' AND r.name IN ('faculty') ORDER BY u.last_name") : [];

$pageTitle = 'Reviewer Management';
$pageDesc = 'Reviewer pool, workload and availability.';
$activeNav = 'reviewer-mgmt';
$breadcrumbs = [['Reviewer Management', null]];
$pageActions = can('users.manage') ? '<a class="btn btn-primary" href="' . e(url('app/admin/user-edit.php', ['role' => 'reviewer'])) . '"><i class="bi bi-person-plus"></i>New reviewer account</a>' : '';
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="row g-4">
    <div class="<?= $candidates ? 'col-xl-8' : 'col-12' ?>">
        <div class="card-x">
            <div class="card-head"><div><h2>Reviewers</h2><p class="sub"><?= count(array_filter($rows, fn($r) => $r['is_active'])) ?> active</p></div></div>
            <div class="card-body p-0">
                <?php if (!$rows): ?><?= empty_state('No reviewers yet', 'Add reviewer accounts so IMDC can assign materials.', 'person-badge') ?><?php else: ?>
                <div class="table-responsive"><table class="table table-x">
                    <thead><tr><th>Reviewer</th><th>Workload</th><th>Completed</th><th>Avg. turnaround</th><th>Settings</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): $pct = min(100, round($r['open'] / max(1, $r['max_load']) * 100)); ?>
                        <tr>
                            <td><div class="d-flex align-items-center gap-2"><?= avatar($r, '', 'sm light') ?><div><b><?= e(full_name($r)) ?></b> <?= $r['is_active'] && $r['user_status'] === 'active' ? '' : '<span class="status-badge tone-secondary">Inactive</span>' ?><br><small class="text-muted"><?= e($r['dept'] ?? '—') ?> · <?= e($r['expertise'] ?: 'No expertise listed') ?></small></div></div></td>
                            <td style="min-width:140px"><div class="small mb-1"><?= (int) $r['open'] ?> / <?= (int) $r['max_load'] ?> open<?= $r['overdue'] ? ' · <span class="text-danger">' . (int) $r['overdue'] . ' overdue</span>' : '' ?></div><div class="mini-progress <?= $pct >= 100 ? 'fail' : ($pct >= 75 ? 'warn' : '') ?>"><span style="width:<?= $pct ?>%"></span></div></td>
                            <td><?= (int) $r['done'] ?></td>
                            <td><?= $r['avg_days'] !== null ? e($r['avg_days']) . ' days' : '—' ?></td>
                            <td>
                                <form method="post" class="d-flex flex-wrap gap-2 align-items-center"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="reviewer_id" value="<?= (int) $r['id'] ?>">
                                    <input class="form-control form-control-sm" style="width:72px" type="number" min="1" max="50" name="max_load" value="<?= (int) $r['max_load'] ?>" aria-label="Max open reviews" title="Max open reviews">
                                    <input class="form-control form-control-sm" style="width:170px" name="expertise" value="<?= e($r['expertise']) ?>" placeholder="Expertise" aria-label="Expertise">
                                    <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $r['is_active'] ? 'checked' : '' ?> aria-label="Active" title="Available for assignment"></div>
                                    <button class="btn btn-sm btn-light">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($candidates): ?>
    <div class="col-xl-4">
        <form class="card-x" method="post" data-validate><?= csrf_field() ?><input type="hidden" name="action" value="add">
            <div class="card-head"><div><h2>Add from faculty</h2><p class="sub">Turns an existing faculty account into a reviewer account</p></div></div>
            <div class="card-body">
                <div class="field mb-3"><label class="form-label" for="user_id">Faculty member<span class="req">*</span></label><select class="form-select" id="user_id" name="user_id" required><option value="">Select…</option>
                    <?php foreach ($candidates as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e(full_name($c)) ?></option><?php endforeach; ?></select></div>
                <div class="field mb-3"><label class="form-label" for="expertise">Expertise</label><input class="form-control" id="expertise" name="expertise" maxlength="255" placeholder="e.g. Mathematics education"></div>
                <button class="btn btn-primary w-100" data-confirm="Change this account's role to Reviewer? Their existing submissions stay on record."><i class="bi bi-person-badge"></i>Add as reviewer</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
