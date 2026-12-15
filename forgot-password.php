<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout/auth.php';
guest_only();

$errors = [];
$sent = false;
$demoLink = null;

if (is_post()) {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter the email address you registered with.';
    } else {
        // Simple throttle: max 3 requests per 15 minutes per session
        $_SESSION['reset_requests'] = array_filter($_SESSION['reset_requests'] ?? [], fn($t) => $t > time() - 900);
        if (count($_SESSION['reset_requests']) >= 3) {
            $errors['email'] = 'Too many requests. Please wait a few minutes and try again.';
        } else {
            $_SESSION['reset_requests'][] = time();
            $user = db_one("SELECT id, first_name, email FROM users WHERE lower(email) = :e AND status IN ('active','pending')", ['e' => $email]);
            if ($user) {
                $token = bin2hex(random_bytes(32));
                db_exec('UPDATE password_resets SET used_at = now() WHERE user_id = :u AND used_at IS NULL', ['u' => $user['id']]);
                db_exec("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (:u, :h, now() + interval '1 hour')",
                    ['u' => $user['id'], 'h' => hash('sha256', $token)]);
                $link = absolute_url('reset-password.php', ['token' => $token]);
                send_mail($user['email'], 'Reset your IMFlow password',
                    "Hello {$user['first_name']},\n\nUse this link to reset your IMFlow password (valid for 1 hour):\n{$link}\n\nIf you did not request this, you can ignore this email.");
                log_activity('auth.password_reset_requested', 'user', (int) $user['id'], [], (int) $user['id']);
                if (setting_bool('demo_mode')) {
                    $demoLink = $link;
                }
            }
            $sent = true; // same response whether or not the account exists
        }
    }
}

auth_start('Forgot password', 'reset');
?>
<h1>Reset your password.</h1>
<p class="sub">Enter your campus email and we'll send you a secure link to set a new password.</p>
<?= flash_html() ?>
<?php if ($sent): ?>
    <div class="alert alert-success" role="status"><i class="bi bi-check-circle-fill"></i><div>If an account exists for that email, a reset link is on its way. It expires in 1 hour.</div></div>
    <?php if ($demoLink): ?>
        <div class="demo-box mb-3"><b><i class="bi bi-info-circle me-1"></i>Demo mode</b> — no mail server is needed. Open your reset link:<br>
            <a href="<?= e($demoLink) ?>" class="d-inline-block mt-2 fw-semibold text-break"><?= e($demoLink) ?></a></div>
    <?php endif; ?>
<?php endif; ?>
<div class="auth-panel">
    <form method="post" action="<?= e(url('forgot-password.php')) ?>" data-validate>
        <?= csrf_field() ?>
        <div class="mb-4 field">
            <label class="form-label" for="email">Campus email</label>
            <div class="input-icon"><i class="bi bi-envelope"></i>
                <input class="form-control<?= field_class($errors, 'email') ?>" type="email" id="email" name="email" required autocomplete="email" placeholder="name@bisu.edu.ph" value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            <?= field_error($errors, 'email') ?>
        </div>
        <button class="btn btn-primary btn-lg w-100" type="submit" data-loading="Sending…"><i class="bi bi-envelope-arrow-up"></i>Send reset link</button>
    </form>
    <p class="text-center small mt-3 mb-0"><a href="<?= e(url('login.php')) ?>" class="fw-semibold"><i class="bi bi-arrow-left"></i> Back to sign in</a></p>
</div>
<?php auth_end();
