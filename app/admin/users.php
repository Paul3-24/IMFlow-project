<?php
/**
 * Faculty / user management: verify registrations, activate, deactivate.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_perm('users.view');

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $ids = array_filter(array_map('intval', (array) ($_POST['ids'] ?? [int_param('id')])));
    $done = 0;
    foreach ($ids as $tid) {
        $t = db_one('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id', ['id' => $tid]);
        if (!$t || $tid === (int) $user['id']) {
            continue;
        }
        switch ($action) {
            case 'verify':
                if (!can('users.verify') || $t['status'] !== 'pending') break;
                db_exec("UPDATE users SET status = 'active', verified_at = now(), verified_by = :v WHERE id = :id", ['v' => $user['id'], 'id' => $tid]);
                notify($tid, 'account', 'Account verified', 'Welcome to IMFlow! Your faculty account has been verified. You can now submit instructional materials.', url('app/dashboard.php'));
                send_mail($t['email'], 'Your IMFlow account is active', "Hello {$t['first_name']},\n\nIMDC has verified your faculty account. You can now sign in:\n" . absolute_url('login.php'));
                log_activity('user.verified', 'user', $tid);
                $done++;
                break;
            case 'reject':
                if (!can('users.verify') || $t['status'] !== 'pending') break;
                db_exec("UPDATE users SET status = 'rejected' WHERE id = :id", ['id' => $tid]);
                send_mail($t['email'], 'IMFlow registration update', "Hello {$t['first_name']},\n\nIMDC could not verify your registration. Please contact the IMDC office for assistance.");
                log_activity('user.rejected', 'user', $tid);
                $done++;
                break;
            case 'deactivate':
                if (!can('users.manage') || $t['status'] !== 'active') break;
                db_exec("UPDATE users SET status = 'inactive', remember_selector = NULL, remember_hash = NULL WHERE id = :id", ['id' => $tid]);
                log_activity('user.updated', 'user', $tid, ['status' => 'inactive']);
                $done++;
                break;
            case 'activate':
                if (!can('users.manage') || !in_array($t['status'], ['inactive', 'rejected'], true)) break;
                db_exec("UPDATE users SET status = 'active' WHERE id = :id", ['id' => $tid]);
                log_activity('user.updated', 'user', $tid, ['status' => 'active']);
                $done++;
                break;
        }
    }
    flash($done ? 'success' : 'warning', $done ? "Updated {$done} account(s)." : 'No accounts were changed.');
    redirect_back('app/admin/users.php');
}

$roleF = (string) ($_GET['role'] ?? '');
$statusF = (string) ($_GET['status'] ?? '');
$where = [];
$params = [];
if (in_array($roleF, ['faculty', 'reviewer', 'staff', 'admin'], true)) { $where[] = 'r.name = :role'; $params['role'] = $roleF; }
if (in_array($statusF, ['pending', 'active', 'inactive', 'rejected'], true)) { $where[] = 'u.status = :st'; $params['st'] = $statusF; }
if ($d = int_param('department_id')) { $where[] = 'u.department_id = :d'; $params['d'] = $d; }
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') { $where[] = "((u.first_name || ' ' || u.last_name) ILIKE :q OR u.email ILIKE :q OR fp.faculty_id ILIKE :q)"; $params['q'] = "%$q%"; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$from = ' FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN faculty_profiles fp ON fp.user_id = u.id';
$p = paginate((int) db_val('SELECT count(*)' . $from . $w, $params), 20);
$rows = db_all('SELECT u.*, r.name AS role, r.label AS role_label, d.code AS dept, fp.faculty_id,
        (SELECT count(*) FROM instructional_materials m WHERE m.faculty_id = u.id) AS materials' . $from . $w .
    " ORDER BY CASE u.status WHEN 'pending' THEN 0 ELSE 1 END, u.created_at DESC LIMIT {$p['per']} OFFSET {$p['offset']}", $params);
$statusCounts = array_column(db_all('SELECT u.status, count(*) AS n FROM users u JOIN roles r ON r.id = u.role_id' . ($roleF ? ' WHERE r.name = :role' : '') . ' GROUP BY u.status', $roleF ? ['role' => $roleF] : []), 'n', 'status');
$departments = db_all('SELECT id, code FROM departments ORDER BY code');

$pageTitle = $roleF === 'faculty' ? 'Faculty Management' : 'User Accounts';
$pageDesc = 'Verify faculty registrations and manage account access.';
$activeNav = $roleF === 'reviewer' ? 'reviewer-mgmt' : 'faculty';
$breadcrumbs = [[$pageTitle, null]];
$pageActions = can('users.manage') ? '<a class="btn btn-primary" href="' . e(url('app/admin/user-edit.php', $roleF ? ['role' => $roleF] : [])) . '"><i class="bi bi-person-plus"></i>Add user</a>' : '';
if (can('reports.view')) $pageActions .= '<a class="btn btn-light" href="' . e(url('app/admin/export.php', ['report' => 'faculty', 'format' => 'xlsx'])) . '"><i class="bi bi-file-earmark-excel"></i>Export</a>';
require APP_ROOT . '/includes/layout/app_top.php';
$statusTone = ['pending' => 'warning', 'active' => 'success', 'inactive' => 'secondary', 'rejected' => 'danger'];
?>
<?php if (($statusCounts['pending'] ?? 0) && $statusF !== 'pending'): ?>
    <div class="alert alert-warning"><i class="bi bi-person-exclamation"></i><div><b><?= (int) $statusCounts['pending'] ?> registration(s)</b> are waiting for verification. <a href="?<?= e(http_build_query(['role' => $roleF ?: null, 'status' => 'pending'])) ?>" class="fw-semibold">Review now</a></div></div>
<?php endif; ?>
<div class="card-x">
    <nav class="tabs-x">
        <?php foreach (['' => 'All', 'pending' => 'Pending verification', 'active' => 'Active', 'inactive' => 'Inactive', 'rejected' => 'Rejected'] as $k => $l):
            $n = $k === '' ? array_sum($statusCounts) : ($statusCounts[$k] ?? 0); ?>
            <a class="<?= $statusF === $k ? 'on' : '' ?>" href="?<?= e(http_build_query(array_filter(['role' => $roleF, 'status' => $k, 'q' => $q]))) ?>"><?= $l ?><span class="n"><?= (int) $n ?></span></a>
        <?php endforeach; ?>
    </nav>
    <form class="filters" method="get" data-autosubmit>
        <?php if ($statusF): ?><input type="hidden" name="status" value="<?= e($statusF) ?>"><?php endif; ?>
        <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control w-100" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email or faculty ID…" aria-label="Search users"></div>
        <select class="form-select" name="role" aria-label="Role"><option value="">All roles</option><?php foreach (['faculty' => 'Faculty', 'reviewer' => 'Reviewers', 'staff' => 'IMDC Staff', 'admin' => 'Administrators'] as $k => $l): ?><option value="<?= $k ?>" <?= $roleF === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <select class="form-select" name="department_id" aria-label="Department"><option value="">All departments</option><?php foreach ($departments as $dd): ?><option value="<?= (int) $dd['id'] ?>" <?= int_param('department_id') === (int) $dd['id'] ? 'selected' : '' ?>><?= e($dd['code']) ?></option><?php endforeach; ?></select>
        <button class="btn btn-light"><i class="bi bi-funnel"></i>Filter</button>
    </form>
    <?php if (!$rows): ?><?= empty_state('No users found', 'Try adjusting the filters.', 'people') ?><?php else: ?>
    <form method="post" id="bulk"><?= csrf_field() ?><input type="hidden" name="_back" value="<?= e($_SERVER['REQUEST_URI']) ?>">
        <?php if ($statusF === 'pending' && can('users.verify')): ?>
            <div class="d-flex gap-2 px-3 py-2 border-bottom align-items-center small"><span class="text-muted">With selected:</span>
                <button class="btn btn-sm btn-primary" name="action" value="verify"><i class="bi bi-check2"></i>Verify</button>
                <button class="btn btn-sm btn-light text-danger" name="action" value="reject" data-confirm="Reject the selected registrations?"><i class="bi bi-x"></i>Reject</button></div>
        <?php endif; ?>
        <div class="table-responsive"><table class="table table-x">
            <thead><tr><?php if ($statusF === 'pending'): ?><th style="width:36px"><span class="visually-hidden">Select</span></th><?php endif; ?><th>Name</th><th>Role</th><th>Department</th><th>Faculty ID</th><th>Materials</th><th>Status</th><th>Registered</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <?php if ($statusF === 'pending'): ?><td><input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" aria-label="Select <?= e(full_name($r)) ?>"></td><?php endif; ?>
                    <td><div class="d-flex align-items-center gap-2"><?= avatar($r, '', 'sm light') ?><div><b><?= e(full_name($r)) ?></b><br><small class="text-muted"><?= e($r['email']) ?></small></div></div></td>
                    <td><span class="chip"><?= e($r['role_label']) ?></span></td>
                    <td><?= e($r['dept'] ?? '—') ?></td>
                    <td class="small"><?= e($r['faculty_id'] ?? '—') ?></td>
                    <td><?= (int) $r['materials'] ?></td>
                    <td><span class="status-badge tone-<?= $statusTone[$r['status']] ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                    <td class="small text-muted text-nowrap"><?= e(fmt_date($r['created_at'])) ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ((int) $r['id'] !== (int) $user['id']): ?>
                            <?php if ($r['status'] === 'pending' && can('users.verify')): ?>
                                <button class="btn btn-sm btn-primary" form="f<?= (int) $r['id'] ?>" name="action" value="verify">Verify</button>
                                <button class="btn btn-sm btn-light text-danger" form="f<?= (int) $r['id'] ?>" name="action" value="reject" data-confirm="Reject <?= e(full_name($r)) ?>'s registration?">Reject</button>
                            <?php elseif ($r['status'] === 'active' && can('users.manage')): ?>
                                <button class="btn btn-sm btn-light" form="f<?= (int) $r['id'] ?>" name="action" value="deactivate" data-confirm="Deactivate <?= e(full_name($r)) ?>? They will no longer be able to sign in.">Deactivate</button>
                            <?php elseif (in_array($r['status'], ['inactive', 'rejected'], true) && can('users.manage')): ?>
                                <button class="btn btn-sm btn-light" form="f<?= (int) $r['id'] ?>" name="action" value="activate">Activate</button>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (can('users.manage')): ?><a class="btn btn-sm btn-light" href="<?= e(url('app/admin/user-edit.php', ['id' => $r['id']])) ?>" aria-label="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </form>
    <?php foreach ($rows as $r): ?><form method="post" id="f<?= (int) $r['id'] ?>" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="_back" value="<?= e($_SERVER['REQUEST_URI']) ?>"></form><?php endforeach; ?>
    <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
