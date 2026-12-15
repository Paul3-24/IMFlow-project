<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout/auth.php';
guest_only();

$errors = [];
$identifier = '';

if (is_post()) {
    verify_csrf();
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($identifier === '') {
        $errors['identifier'] = 'Enter your campus email or username.';
    }
    if ($password === '') {
        $errors['password'] = 'Enter your password.';
    }
    if (!$errors) {
        [$user, $error] = attempt_login($identifier, $password);
        if ($user) {
            login_user($user, !empty($_POST['remember']));
            $intended = $_SESSION['intended'] ?? null;
            unset($_SESSION['intended']);
            if ($intended && str_starts_with($intended, base_path() . '/app/') && !str_contains($intended, '//')) {
                header('Location: ' . $intended);
                exit;
            }
            redirect('app/dashboard.php');
        }
        $errors['form'] = $error;
    }
}

$demo = setting_bool('demo_mode');
auth_start('Sign in', 'login');
?>
<h1>Welcome back.</h1>
<p class="sub">Sign in to your IMFlow workspace.</p>

<?= flash_html() ?>
<?php if (!empty($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div><?= e($errors['form']) ?></div></div>
<?php endif; ?>

<div class="auth-panel">
    <form method="post" action="<?= e(url('login.php')) ?>" data-validate>
        <?= csrf_field() ?>
        <div class="mb-3 field">
            <label class="form-label" for="identifier">Campus email or username</label>
            <div class="input-icon"><i class="bi bi-person"></i>
                <input class="form-control<?= field_class($errors, 'identifier') ?>" id="identifier" name="identifier" type="text" value="<?= e($identifier) ?>"
                       autocomplete="username" required autofocus placeholder="name@bisu.edu.ph" data-label="Email or username">
            </div>
            <?= field_error($errors, 'identifier') ?>
        </div>
        <div class="mb-3 field">
            <div class="d-flex justify-content-between align-items-baseline">
                <label class="form-label" for="password">Password</label>
                <a href="<?= e(url('forgot-password.php')) ?>" class="small fw-semibold">Forgot password?</a>
            </div>
            <div class="input-icon has-toggle"><i class="bi bi-lock"></i>
                <input class="form-control<?= field_class($errors, 'password') ?>" id="password" name="password" type="password" autocomplete="current-password" required placeholder="Enter your password" data-label="Password">
                <button class="pw-toggle" type="button" data-pw-toggle="password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
            </div>
            <?= field_error($errors, 'password') ?>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
            <label class="form-check-label small" for="remember">Remember me on this device for 30 days</label>
        </div>
        <button class="btn btn-primary btn-lg w-100" type="submit" data-loading="Signing in…">Sign in <i class="bi bi-arrow-right"></i></button>
    </form>
    <div class="divider-text">or</div>
    <a class="btn btn-light w-100" href="<?= e(url('register.php')) ?>"><i class="bi bi-person-plus"></i>Register as a faculty member</a>
</div>

<?php if ($demo): ?>
    <div class="demo-box">
        <div class="d-flex align-items-center gap-2"><i class="bi bi-info-circle" style="color:var(--purple-600)"></i><b>Demo access</b><span class="text-muted">— password <code>Imflow@2026</code></span></div>
        <div class="demo-grid">
            <button type="button" data-demo-login="admin" data-demo-pw="Imflow@2026"><b>Administrator</b><span>admin</span></button>
            <button type="button" data-demo-login="staff" data-demo-pw="Imflow@2026"><b>IMDC Staff</b><span>staff</span></button>
            <button type="button" data-demo-login="reviewer" data-demo-pw="Imflow@2026"><b>Reviewer</b><span>reviewer</span></button>
            <button type="button" data-demo-login="faculty" data-demo-pw="Imflow@2026"><b>Faculty</b><span>faculty</span></button>
        </div>
        <div class="text-muted mt-2" style="font-size:.75rem">Turn off demo mode in System Settings before going live.</div>
    </div>
<?php endif; ?>
<?php auth_end();
