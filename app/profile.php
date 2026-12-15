<?php
/**
 * My profile – personal details and password.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];
$profile = db_one('SELECT * FROM faculty_profiles WHERE user_id = :u', ['u' => $uid]);
$reviewer = reviewer_record($uid);
$errors = [];
$pwErrors = [];

if (is_post()) {
    verify_csrf();
    if (($_POST['form'] ?? '') === 'profile') {
        $first = trim((string) ($_POST['first_name'] ?? ''));
        $last = trim((string) ($_POST['last_name'] ?? ''));
        $contact = trim((string) ($_POST['contact_no'] ?? ''));
        $position = trim((string) ($_POST['position'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $expertise = trim((string) ($_POST['expertise'] ?? ''));
        foreach (['first_name' => $first, 'last_name' => $last] as $k => $v) {
            if ($v === '' || mb_strlen($v) > 80 || !preg_match("/^[\pL\s.'\-]+$/u", $v)) $errors[$k] = 'Use letters, spaces, periods, apostrophes or hyphens (max 80).';
        }
        if ($contact !== '' && !preg_match('/^[0-9+()\-\s]{7,30}$/', $contact)) $errors['contact_no'] = 'Enter a valid phone number.';
        if (mb_strlen($position) > 100) $errors['position'] = 'Position is too long.';
        if (mb_strlen($bio) > 1000) $errors['bio'] = 'Keep your bio under 1000 characters.';
        if (!$errors) {
            db_tx(function () use ($uid, $first, $last, $contact, $position, $bio, $profile, $reviewer, $expertise) {
                db_exec('UPDATE users SET first_name = :f, last_name = :l WHERE id = :id', ['f' => $first, 'l' => $last, 'id' => $uid]);
                if ($profile) {
                    db_exec('UPDATE faculty_profiles SET contact_no = :c, position = :p, bio = :b WHERE user_id = :u',
                        ['c' => $contact ?: null, 'p' => $position ?: null, 'b' => $bio ?: null, 'u' => $uid]);
                }
                if ($reviewer) {
                    db_exec('UPDATE reviewers SET expertise = :e WHERE user_id = :u', ['e' => mb_substr($expertise, 0, 255) ?: null, 'u' => $uid]);
                }
            });
            log_activity('profile.updated', 'user', $uid);
            flash('success', 'Profile updated.');
            redirect('app/profile.php');
        }
    } elseif (($_POST['form'] ?? '') === 'password') {
        $hash = db_val('SELECT password_hash FROM users WHERE id = :id', ['id' => $uid]);
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $hash)) $pwErrors['current_password'] = 'Your current password is incorrect.';
        if ($p = password_problems($new)) $pwErrors['new_password'] = 'Password needs ' . implode(', ', $p) . '.';
        elseif (password_verify($new, $hash)) $pwErrors['new_password'] = 'Choose a password different from your current one.';
        if ($new !== (string) ($_POST['confirm_password'] ?? '')) $pwErrors['confirm_password'] = 'Passwords do not match.';
        if (!$pwErrors) {
            db_exec('UPDATE users SET password_hash = :h, remember_selector = NULL, remember_hash = NULL WHERE id = :id', ['h' => password_hash($new, PASSWORD_DEFAULT), 'id' => $uid]);
            session_regenerate_id(true);
            log_activity('profile.password', 'user', $uid);
            flash('success', 'Password changed. Other "remember me" sessions were signed out.');
            redirect('app/profile.php');
        }
    }
}
$stats = $user['role'] === 'faculty' ? db_one("SELECT count(*) AS total, count(*) FILTER (WHERE s.status IN ('approved','archived')) AS approved
    FROM submissions s JOIN instructional_materials m ON m.id = s.material_id WHERE m.faculty_id = :u", ['u' => $uid]) : null;

$pageTitle = 'My Profile';
$activeNav = 'profile';
$breadcrumbs = [['My Profile', null]];
require APP_ROOT . '/includes/layout/app_top.php';
$v = fn($k, $src) => e($_POST[$k] ?? ($src[$k] ?? ''));
?>
<div class="row g-4">
    <div class="col-xl-4">
        <div class="card-x text-center"><div class="card-body py-4">
            <span class="avatar mx-auto mb-3" style="width:84px;height:84px;font-size:1.6rem;border-radius:22px"><?= e(initials($user['first_name'], $user['last_name'])) ?></span>
            <h2 class="h5 mb-1"><?= e(full_name($user)) ?></h2>
            <p class="text-muted mb-2"><?= e($user['email']) ?></p>
            <span class="status-badge tone-primary"><?= e($user['role_label']) ?></span>
            <hr>
            <dl class="dl-x text-start" style="grid-template-columns:110px 1fr">
                <dt>Department</dt><dd><?= e($user['department_name'] ?? '—') ?></dd>
                <?php if ($profile): ?><dt>Faculty ID</dt><dd><?= e($profile['faculty_id']) ?></dd><?php endif; ?>
                <dt>Member since</dt><dd><?= e(fmt_date($user['created_at'])) ?></dd>
                <dt>Last sign-in</dt><dd><?= e(fmt_datetime($user['last_login_at'])) ?></dd>
                <?php if ($stats): ?><dt>Submissions</dt><dd><?= (int) $stats['total'] ?> (<?= (int) $stats['approved'] ?> approved)</dd><?php endif; ?>
            </dl>
            <p class="small text-muted mb-0">To change your email, department or faculty ID, contact IMDC.</p>
        </div></div>
    </div>
    <div class="col-xl-8">
        <form class="card-x mb-4" method="post" data-validate><?= csrf_field() ?><input type="hidden" name="form" value="profile">
            <div class="card-head"><h2>Personal details</h2></div>
            <div class="card-body"><div class="row g-3">
                <div class="col-md-6 field"><label class="form-label" for="first_name">First name<span class="req">*</span></label><input class="form-control<?= field_class($errors, 'first_name') ?>" id="first_name" name="first_name" required maxlength="80" value="<?= $v('first_name', $user) ?>"><?= field_error($errors, 'first_name') ?></div>
                <div class="col-md-6 field"><label class="form-label" for="last_name">Last name<span class="req">*</span></label><input class="form-control<?= field_class($errors, 'last_name') ?>" id="last_name" name="last_name" required maxlength="80" value="<?= $v('last_name', $user) ?>"><?= field_error($errors, 'last_name') ?></div>
                <?php if ($profile): ?>
                    <div class="col-md-6 field"><label class="form-label" for="position">Academic rank / position</label><input class="form-control<?= field_class($errors, 'position') ?>" id="position" name="position" maxlength="100" value="<?= $v('position', $profile) ?>" placeholder="e.g. Instructor I"><?= field_error($errors, 'position') ?></div>
                    <div class="col-md-6 field"><label class="form-label" for="contact_no">Contact number</label><input class="form-control<?= field_class($errors, 'contact_no') ?>" id="contact_no" name="contact_no" maxlength="30" value="<?= $v('contact_no', $profile) ?>" placeholder="09xx xxx xxxx"><?= field_error($errors, 'contact_no') ?></div>
                    <div class="col-12 field"><label class="form-label" for="bio">Short bio</label><textarea class="form-control<?= field_class($errors, 'bio') ?>" id="bio" name="bio" rows="3" maxlength="1000"><?= $v('bio', $profile) ?></textarea><?= field_error($errors, 'bio') ?></div>
                <?php endif; ?>
                <?php if ($reviewer): ?>
                    <div class="col-12 field"><label class="form-label" for="expertise">Areas of expertise</label><input class="form-control" id="expertise" name="expertise" maxlength="255" value="<?= $v('expertise', $reviewer) ?>" placeholder="Helps IMDC match you with materials"></div>
                <?php endif; ?>
            </div></div>
            <div class="card-head border-top justify-content-end" style="border-bottom:0"><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i>Save changes</button></div>
        </form>

        <form class="card-x" method="post" data-validate><?= csrf_field() ?><input type="hidden" name="form" value="password">
            <div class="card-head"><div><h2>Change password</h2><p class="sub">Use at least 8 characters with upper- and lowercase letters and a number</p></div></div>
            <div class="card-body"><div class="row g-3">
                <div class="col-12 field"><label class="form-label" for="current_password">Current password<span class="req">*</span></label>
                    <div class="input-icon has-toggle"><i class="bi bi-lock"></i><input class="form-control<?= field_class($pwErrors, 'current_password') ?>" type="password" id="current_password" name="current_password" required autocomplete="current-password"><button class="pw-toggle" type="button" data-pw-toggle="current_password" aria-label="Show password"><i class="bi bi-eye"></i></button></div><?= field_error($pwErrors, 'current_password') ?></div>
                <div class="col-md-6 field"><label class="form-label" for="new_password">New password<span class="req">*</span></label>
                    <div class="input-icon has-toggle"><i class="bi bi-key"></i><input class="form-control<?= field_class($pwErrors, 'new_password') ?>" type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password" data-pw-meter="pwbar" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}" data-pattern-msg="Use 8+ characters with upper- and lowercase letters and a number."><button class="pw-toggle" type="button" data-pw-toggle="new_password" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
                    <div class="pw-meter"><span id="pwbar"></span></div><div class="form-text text-end" id="pwbar-label"></div><?= field_error($pwErrors, 'new_password') ?></div>
                <div class="col-md-6 field"><label class="form-label" for="confirm_password">Confirm new password<span class="req">*</span></label>
                    <div class="input-icon has-toggle"><i class="bi bi-key"></i><input class="form-control<?= field_class($pwErrors, 'confirm_password') ?>" type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password" data-match="new_password" data-label="Confirm password"><button class="pw-toggle" type="button" data-pw-toggle="confirm_password" aria-label="Show password"><i class="bi bi-eye"></i></button></div><?= field_error($pwErrors, 'confirm_password') ?></div>
            </div></div>
            <div class="card-head border-top justify-content-end" style="border-bottom:0"><button class="btn btn-primary" type="submit"><i class="bi bi-shield-lock"></i>Update password</button></div>
        </form>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
