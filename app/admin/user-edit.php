<?php
/**
 * Administrator: create or edit any user account.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$admin = require_perm('users.manage');
$id = int_param('id');
$u = $id ? db_one('SELECT u.*, r.name AS role, fp.faculty_id, fp.position FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN faculty_profiles fp ON fp.user_id = u.id WHERE u.id = :id', ['id' => $id]) : null;
if ($id && !$u) abort(404, 'User not found.');
$roles = db_all('SELECT * FROM roles ORDER BY id');
$departments = db_all('SELECT id, name FROM departments WHERE is_active ORDER BY name');
$errors = [];

if (is_post()) {
    verify_csrf();
    $in = [
        'first_name' => trim((string) ($_POST['first_name'] ?? '')),
        'last_name' => trim((string) ($_POST['last_name'] ?? '')),
        'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
        'username' => trim((string) ($_POST['username'] ?? '')) ?: null,
        'role' => (string) ($_POST['role'] ?? ''),
        'department_id' => int_param('department_id') ?: null,
        'status' => (string) ($_POST['status'] ?? 'active'),
        'faculty_id' => strtoupper(trim((string) ($_POST['faculty_id'] ?? ''))),
        'position' => trim((string) ($_POST['position'] ?? '')),
    ];
    $pw = (string) ($_POST['password'] ?? '');
    foreach (['first_name', 'last_name'] as $k) if ($in[$k] === '' || mb_strlen($in[$k]) > 80) $errors[$k] = 'Required (max 80 characters).';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email.';
    elseif (db_val('SELECT 1 FROM users WHERE lower(email) = :e AND id <> :id', ['e' => $in['email'], 'id' => $id])) $errors['email'] = 'Email already in use.';
    if ($in['username'] !== null) {
        if (!preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $in['username'])) $errors['username'] = '3–60 letters, numbers, dots, dashes or underscores.';
        elseif (db_val('SELECT 1 FROM users WHERE lower(username) = lower(:n) AND id <> :id', ['n' => $in['username'], 'id' => $id])) $errors['username'] = 'Username already taken.';
    }
    $roleRow = current(array_filter($roles, fn($r) => $r['name'] === $in['role']));
    if (!$roleRow) $errors['role'] = 'Choose a role.';
    if (!in_array($in['status'], ['pending', 'active', 'inactive', 'rejected'], true)) $errors['status'] = 'Choose a status.';
    if (in_array($in['role'], ['faculty', 'reviewer'], true) && !$in['department_id']) $errors['department_id'] = 'Faculty and reviewers need a department.';
    if ($in['role'] === 'faculty') {
        if (!preg_match('/^[A-Z0-9\-]{3,40}$/', $in['faculty_id'])) $errors['faculty_id'] = 'Faculty ID is required (3–40 letters, numbers, hyphens).';
        elseif (db_val('SELECT 1 FROM faculty_profiles WHERE upper(faculty_id) = :f AND user_id <> :id', ['f' => $in['faculty_id'], 'id' => $id])) $errors['faculty_id'] = 'Faculty ID already registered.';
    }
    if (!$u || $pw !== '') {
        if ($p = password_problems($pw)) $errors['password'] = 'Password needs ' . implode(', ', $p) . '.';
    }
    if ($u && (int) $u['id'] === (int) $admin['id'] && ($in['role'] !== 'admin' || $in['status'] !== 'active')) {
        $errors['role'] = 'You cannot remove your own administrator access.';
    }
    if (!$errors) {
        $uid = db_tx(function () use ($u, $in, $pw, $roleRow) {
            $params = ['r' => $roleRow['id'], 'd' => $in['department_id'], 'f' => $in['first_name'], 'l' => $in['last_name'], 'e' => $in['email'], 'n' => $in['username'], 's' => $in['status']];
            if ($u) {
                db_exec('UPDATE users SET role_id = :r, department_id = :d, first_name = :f, last_name = :l, email = :e, username = :n, status = :s,
                         verified_at = CASE WHEN :s2 = \'active\' AND verified_at IS NULL THEN now() ELSE verified_at END WHERE id = :id',
                    $params + ['id' => $u['id'], 's2' => $in['status']]);
                if ($pw !== '') db_exec('UPDATE users SET password_hash = :h, remember_hash = NULL, remember_selector = NULL WHERE id = :id', ['h' => password_hash($pw, PASSWORD_DEFAULT), 'id' => $u['id']]);
                $uid = (int) $u['id'];
                log_activity('user.updated', 'user', $uid, ['role' => $in['role'], 'status' => $in['status']]);
            } else {
                $uid = (int) db_val('INSERT INTO users (role_id, department_id, first_name, last_name, email, username, status, password_hash, verified_at, verified_by)
                    VALUES (:r, :d, :f, :l, :e, :n, :s, :h, now(), :v) RETURNING id', $params + ['h' => password_hash($pw, PASSWORD_DEFAULT), 'v' => current_user_id()]);
                log_activity('user.created', 'user', $uid, ['role' => $in['role']]);
            }
            if ($in['role'] === 'faculty' || db_val('SELECT 1 FROM faculty_profiles WHERE user_id = :u', ['u' => $uid])) {
                if ($in['faculty_id'] !== '') {
                    db_exec('INSERT INTO faculty_profiles (user_id, faculty_id, position) VALUES (:u, :f, :p)
                             ON CONFLICT (user_id) DO UPDATE SET faculty_id = EXCLUDED.faculty_id, position = EXCLUDED.position',
                        ['u' => $uid, 'f' => $in['faculty_id'], 'p' => $in['position'] ?: null]);
                }
            }
            if ($in['role'] === 'reviewer') {
                db_exec('INSERT INTO reviewers (user_id) VALUES (:u) ON CONFLICT (user_id) DO UPDATE SET is_active = TRUE', ['u' => $uid]);
            } else {
                db_exec('UPDATE reviewers SET is_active = FALSE WHERE user_id = :u', ['u' => $uid]);
            }
            return $uid;
        });
        flash('success', $u ? 'User updated.' : 'User created. Share the temporary password securely and ask them to change it.');
        redirect('app/admin/users.php', ['role' => $in['role']]);
    }
}

$val = fn($k, $d = '') => e($_POST[$k] ?? ($u[$k] ?? $d));
$pageTitle = $u ? 'Edit user' : 'Add user';
$activeNav = 'faculty';
$breadcrumbs = [['User Accounts', url('app/admin/users.php')], [$pageTitle, null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<form class="card-x" method="post" data-validate style="max-width:860px"><?= csrf_field() ?>
    <div class="card-head"><div><h2><?= $u ? e(full_name($u)) : 'New account' ?></h2><p class="sub">Accounts created here are verified immediately</p></div></div>
    <div class="card-body"><div class="row g-3">
        <div class="col-md-6 field"><label class="form-label" for="first_name">First name<span class="req">*</span></label><input class="form-control<?= field_class($errors, 'first_name') ?>" id="first_name" name="first_name" required maxlength="80" value="<?= $val('first_name') ?>"><?= field_error($errors, 'first_name') ?></div>
        <div class="col-md-6 field"><label class="form-label" for="last_name">Last name<span class="req">*</span></label><input class="form-control<?= field_class($errors, 'last_name') ?>" id="last_name" name="last_name" required maxlength="80" value="<?= $val('last_name') ?>"><?= field_error($errors, 'last_name') ?></div>
        <div class="col-md-7 field"><label class="form-label" for="email">Email<span class="req">*</span></label><input class="form-control<?= field_class($errors, 'email') ?>" type="email" id="email" name="email" required value="<?= $val('email') ?>"><?= field_error($errors, 'email') ?></div>
        <div class="col-md-5 field"><label class="form-label" for="username">Username <span class="text-muted fw-normal">(optional)</span></label><input class="form-control<?= field_class($errors, 'username') ?>" id="username" name="username" maxlength="60" value="<?= $val('username') ?>"><?= field_error($errors, 'username') ?></div>
        <div class="col-md-4 field"><label class="form-label" for="role">Role<span class="req">*</span></label><select class="form-select<?= field_class($errors, 'role') ?>" id="role" name="role" required>
            <?php foreach ($roles as $r): ?><option value="<?= e($r['name']) ?>" <?= ($_POST['role'] ?? $u['role'] ?? ($_GET['role'] ?? 'faculty')) === $r['name'] ? 'selected' : '' ?>><?= e($r['label']) ?></option><?php endforeach; ?></select><?= field_error($errors, 'role') ?></div>
        <div class="col-md-5 field"><label class="form-label" for="department_id">Department</label><select class="form-select<?= field_class($errors, 'department_id') ?>" id="department_id" name="department_id"><option value="">— None —</option>
            <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) ($_POST['department_id'] ?? $u['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select><?= field_error($errors, 'department_id') ?></div>
        <div class="col-md-3 field"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status">
            <?php foreach (['active', 'pending', 'inactive', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= ($_POST['status'] ?? $u['status'] ?? 'active') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6 field"><label class="form-label" for="faculty_id">Faculty ID <span class="text-muted fw-normal">(faculty only)</span></label><input class="form-control<?= field_class($errors, 'faculty_id') ?>" id="faculty_id" name="faculty_id" maxlength="40" value="<?= $val('faculty_id') ?>"><?= field_error($errors, 'faculty_id') ?></div>
        <div class="col-md-6 field"><label class="form-label" for="position">Position</label><input class="form-control" id="position" name="position" maxlength="100" value="<?= $val('position') ?>"></div>
        <div class="col-md-6 field"><label class="form-label" for="password"><?= $u ? 'Reset password <span class="text-muted fw-normal">(leave blank to keep)</span>' : 'Temporary password<span class="req">*</span>' ?></label>
            <div class="input-icon has-toggle"><i class="bi bi-key"></i><input class="form-control<?= field_class($errors, 'password') ?>" type="password" id="password" name="password" <?= $u ? '' : 'required' ?> autocomplete="new-password" minlength="8"><button class="pw-toggle" type="button" data-pw-toggle="password" aria-label="Show password"><i class="bi bi-eye"></i></button></div><?= field_error($errors, 'password') ?></div>
    </div></div>
    <div class="card-head border-top justify-content-end" style="border-bottom:0"><a class="btn btn-light" href="<?= e(url('app/admin/users.php')) ?>">Cancel</a><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i><?= $u ? 'Save changes' : 'Create user' ?></button></div>
</form>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
