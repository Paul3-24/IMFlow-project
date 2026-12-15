<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout/auth.php';
guest_only();

$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$reset = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $reset = db_one('SELECT pr.*, u.first_name FROM password_resets pr JOIN users u ON u.id = pr.user_id
                      WHERE pr.token_hash = :h AND pr.used_at IS NULL AND pr.expires_at > now()', ['h' => hash('sha256', $token)]);
}
$errors = [];

if ($reset && is_post()) {
    verify_csrf();
    $pw = (string) ($_POST['password'] ?? '');
    if ($p = password_problems($pw)) {
        $errors['password'] = 'Password needs ' . implode(', ', $p) . '.';
    }
    if ($pw !== (string) ($_POST['password_confirm'] ?? '')) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }
    if (!$errors) {
        db_tx(function () use ($reset, $pw) {
            db_exec('UPDATE users SET password_hash = :h, failed_logins = 0, locked_until = NULL, remember_selector = NULL, remember_hash = NULL WHERE id = :id',
                ['h' => password_hash($pw, PASSWORD_DEFAULT), 'id' => $reset['user_id']]);
            db_exec('UPDATE password_resets SET used_at = now() WHERE id = :id', ['id' => $reset['id']]);
            log_activity('auth.password_reset', 'user', (int) $reset['user_id'], [], (int) $reset['user_id']);
        });
        flash('success', 'Your password was updated. You can sign in now.');
        redirect('login.php');
    }
}

auth_start('Set a new password', 'reset');
if (!$reset): ?>
    <div class="auth-panel text-center">
        <div class="empty pb-2 pt-3"><div class="ic" style="background:var(--danger-bg);color:var(--danger)"><i class="bi bi-link-45deg"></i></div>
            <h1 class="h3">Link expired or invalid</h1><p class="text-muted">This reset link has already been used or is more than an hour old.</p></div>
        <a class="btn btn-primary w-100" href="<?= e(url('forgot-password.php')) ?>">Request a new link</a>
    </div>
<?php else: ?>
    <h1>Set a new password.</h1>
    <p class="sub">Hi <?= e($reset['first_name']) ?>, choose a strong password you haven't used before.</p>
    <div class="auth-panel">
        <form method="post" action="<?= e(url('reset-password.php')) ?>" data-validate>
            <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="mb-3 field">
                <label class="form-label" for="password">New password<span class="req">*</span></label>
                <div class="input-icon has-toggle"><i class="bi bi-lock"></i>
                    <input class="form-control<?= field_class($errors, 'password') ?>" id="password" name="password" type="password" required minlength="8" autocomplete="new-password" data-pw-meter="pwbar"
                           pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}" data-pattern-msg="Use 8+ characters with upper- and lowercase letters and a number.">
                    <button class="pw-toggle" type="button" data-pw-toggle="password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                </div>
                <div class="pw-meter"><span id="pwbar"></span></div>
                <div class="d-flex justify-content-between form-text"><span>8+ chars, upper &amp; lowercase, a number</span><span id="pwbar-label" class="fw-semibold"></span></div>
                <?= field_error($errors, 'password') ?>
            </div>
            <div class="mb-4 field">
                <label class="form-label" for="password_confirm">Confirm new password<span class="req">*</span></label>
                <div class="input-icon has-toggle"><i class="bi bi-lock"></i>
                    <input class="form-control<?= field_class($errors, 'password_confirm') ?>" id="password_confirm" name="password_confirm" type="password" required autocomplete="new-password" data-match="password" data-label="Confirm password">
                    <button class="pw-toggle" type="button" data-pw-toggle="password_confirm" aria-label="Show password"><i class="bi bi-eye"></i></button>
                </div>
                <?= field_error($errors, 'password_confirm') ?>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit" data-loading="Saving…">Update password</button>
        </form>
    </div>
<?php endif;
auth_end();
