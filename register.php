<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout/auth.php';
guest_only();

$departments = db_all('SELECT id, code, name FROM departments WHERE is_active ORDER BY name');
$domain = trim((string) setting('campus_email_domain', ''));
$errors = [];
$done = isset($_GET['done']);

if (is_post()) {
    verify_csrf();
    $in = [
        'first_name'    => trim((string) ($_POST['first_name'] ?? '')),
        'last_name'     => trim((string) ($_POST['last_name'] ?? '')),
        'email'         => strtolower(trim((string) ($_POST['email'] ?? ''))),
        'department_id' => int_param('department_id'),
        'faculty_id'    => strtoupper(trim((string) ($_POST['faculty_id'] ?? ''))),
    ];
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $k => $label) {
        if ($in[$k] === '') {
            $errors[$k] = "$label is required.";
        } elseif (mb_strlen($in[$k]) > 80 || !preg_match("/^[\pL\s.'\-]+$/u", $in[$k])) {
            $errors[$k] = "$label may only contain letters, spaces, periods, apostrophes and hyphens.";
        }
    }
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif ($domain !== '' && !str_ends_with($in['email'], '@' . strtolower($domain))) {
        $errors['email'] = "Use your campus email ending in @{$domain}.";
    } elseif (db_val('SELECT 1 FROM users WHERE lower(email) = :e', ['e' => $in['email']])) {
        $errors['email'] = 'An account with this email already exists. Try signing in or resetting your password.';
    }
    if (!db_val('SELECT 1 FROM departments WHERE id = :d AND is_active', ['d' => $in['department_id']])) {
        $errors['department_id'] = 'Select your department.';
    }
    if (!preg_match('/^[A-Z0-9\-]{3,40}$/', $in['faculty_id'])) {
        $errors['faculty_id'] = 'Faculty ID must be 3–40 letters, numbers or hyphens.';
    } elseif (db_val('SELECT 1 FROM faculty_profiles WHERE upper(faculty_id) = :f', ['f' => $in['faculty_id']])) {
        $errors['faculty_id'] = 'This faculty ID is already registered. Contact IMDC if this is a mistake.';
    }
    if ($problems = password_problems($password)) {
        $errors['password'] = 'Password needs ' . implode(', ', $problems) . '.';
    }
    if ($password !== $confirm) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }
    if (empty($_POST['terms'])) {
        $errors['terms'] = 'Please confirm the account verification terms.';
    }

    if (!$errors) {
        $uid = db_tx(function () use ($in, $password) {
            $uid = (int) db_val(
                "INSERT INTO users (role_id, department_id, first_name, last_name, email, password_hash, status)
                 VALUES ((SELECT id FROM roles WHERE name = 'faculty'), :d, :f, :l, :e, :h, 'pending') RETURNING id",
                ['d' => $in['department_id'], 'f' => $in['first_name'], 'l' => $in['last_name'], 'e' => $in['email'],
                 'h' => password_hash($password, PASSWORD_DEFAULT)]
            );
            db_exec('INSERT INTO faculty_profiles (user_id, faculty_id) VALUES (:u, :f)', ['u' => $uid, 'f' => $in['faculty_id']]);
            notify_roles(['admin', 'staff'], 'account', 'New faculty registration',
                "{$in['first_name']} {$in['last_name']} ({$in['faculty_id']}) requested faculty access.",
                url('app/admin/users.php', ['role' => 'faculty', 'status' => 'pending']));
            log_activity('auth.register', 'user', $uid, ['email' => $in['email']], $uid);
            return $uid;
        });
        send_mail($in['email'], 'IMFlow registration received',
            "Hello {$in['first_name']},\n\nWe received your request for faculty access to IMFlow. IMDC will verify your details and you will be able to sign in once your account is approved.\n\n— IMDC, " . setting('campus_name'));
        clear_old();
        $_SESSION['registered_email'] = $in['email'];
        redirect('register.php', ['done' => 1]);
    }
    keep_old($in);
}

auth_start($done ? 'Registration received' : 'Create your account', 'register', !$done);

if ($done): ?>
    <div class="auth-panel text-center">
        <div class="empty pb-2 pt-3">
            <div class="ic" style="background:var(--success-bg);color:var(--success)"><i class="bi bi-envelope-check"></i></div>
            <h1 class="h3">Request received</h1>
            <p class="text-muted">Thanks! Your faculty account <?= isset($_SESSION['registered_email']) ? 'for <b>' . e($_SESSION['registered_email']) . '</b> ' : '' ?>is now <b>awaiting verification</b> by IMDC staff. You'll be able to sign in as soon as it is approved.</p>
        </div>
        <div class="verify-steps mb-4" aria-label="Verification progress">
            <div class="on"><i></i>Registered</div>
            <div class="on"><i></i>IMDC verification</div>
            <div><i></i>Account active</div>
        </div>
        <a class="btn btn-primary w-100" href="<?= e(url('login.php')) ?>">Go to sign in</a>
        <a class="btn btn-link mt-2" href="<?= e(url('index.php')) ?>">Back to home</a>
    </div>
<?php else: ?>
    <h1>Create your account.</h1>
    <p class="sub">Request faculty access to submit instructional materials. Fields marked <span class="text-danger">*</span> are required.</p>
    <?= flash_html() ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div>Please fix the <?= count($errors) ?> highlighted field<?= count($errors) > 1 ? 's' : '' ?> below.</div></div>
    <?php endif; ?>
    <div class="auth-panel">
        <form method="post" action="<?= e(url('register.php')) ?>" data-validate>
            <?= csrf_field() ?>
            <p class="form-section-title">Personal details</p>
            <div class="row g-3 mb-4">
                <div class="col-md-6 field">
                    <label class="form-label" for="first_name">First name<span class="req">*</span></label>
                    <input class="form-control<?= field_class($errors, 'first_name') ?>" id="first_name" name="first_name" value="<?= e(old('first_name')) ?>" required maxlength="80" autocomplete="given-name" placeholder="Juan">
                    <?= field_error($errors, 'first_name') ?>
                </div>
                <div class="col-md-6 field">
                    <label class="form-label" for="last_name">Last name<span class="req">*</span></label>
                    <input class="form-control<?= field_class($errors, 'last_name') ?>" id="last_name" name="last_name" value="<?= e(old('last_name')) ?>" required maxlength="80" autocomplete="family-name" placeholder="Dela Cruz">
                    <?= field_error($errors, 'last_name') ?>
                </div>
                <div class="col-12 field">
                    <label class="form-label" for="email">Campus email<span class="req">*</span></label>
                    <div class="input-icon"><i class="bi bi-envelope"></i>
                        <input class="form-control<?= field_class($errors, 'email') ?>" id="email" name="email" type="email" value="<?= e(old('email')) ?>" required autocomplete="email"
                               placeholder="<?= $domain ? 'name@' . e($domain) : 'name@example.com' ?>"
                               <?php if ($domain): ?>pattern="^[^@\s]+@<?= e(preg_quote($domain, '/')) ?>$" data-pattern-msg="Use your campus email ending in @<?= e($domain) ?>."<?php endif; ?>>
                    </div>
                    <?= field_error($errors, 'email') ?: ($domain ? '<div class="form-text">Use your official @' . e($domain) . ' address.</div>' : '') ?>
                </div>
            </div>

            <p class="form-section-title">Faculty record</p>
            <div class="row g-3 mb-4">
                <div class="col-md-7 field">
                    <label class="form-label" for="department_id">Department<span class="req">*</span></label>
                    <select class="form-select<?= field_class($errors, 'department_id') ?>" id="department_id" name="department_id" required>
                        <option value="">Select your department…</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['id'] ?>" <?= (int) old('department_id') === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'department_id') ?>
                </div>
                <div class="col-md-5 field">
                    <label class="form-label" for="faculty_id">Faculty ID<span class="req">*</span></label>
                    <div class="input-icon"><i class="bi bi-person-vcard"></i>
                        <input class="form-control<?= field_class($errors, 'faculty_id') ?>" id="faculty_id" name="faculty_id" value="<?= e(old('faculty_id')) ?>" required maxlength="40" placeholder="e.g. BISU-C-0123"
                               pattern="[A-Za-z0-9\-]{3,40}" data-pattern-msg="Use 3–40 letters, numbers or hyphens.">
                    </div>
                    <?= field_error($errors, 'faculty_id') ?>
                </div>
            </div>

            <p class="form-section-title">Security</p>
            <div class="row g-3 mb-4">
                <div class="col-md-6 field">
                    <label class="form-label" for="password">Password<span class="req">*</span></label>
                    <div class="input-icon has-toggle"><i class="bi bi-lock"></i>
                        <input class="form-control<?= field_class($errors, 'password') ?>" id="password" name="password" type="password" required minlength="8" autocomplete="new-password"
                               placeholder="Create a password" data-pw-meter="pwbar" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}" data-pattern-msg="Use 8+ characters with upper- and lowercase letters and a number.">
                        <button class="pw-toggle" type="button" data-pw-toggle="password" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
                    </div>
                    <div class="pw-meter"><span id="pwbar"></span></div>
                    <div class="d-flex justify-content-between form-text"><span>8+ chars, upper &amp; lowercase, a number</span><span id="pwbar-label" class="fw-semibold"></span></div>
                    <?= field_error($errors, 'password') ?>
                </div>
                <div class="col-md-6 field">
                    <label class="form-label" for="password_confirm">Confirm password<span class="req">*</span></label>
                    <div class="input-icon has-toggle"><i class="bi bi-lock"></i>
                        <input class="form-control<?= field_class($errors, 'password_confirm') ?>" id="password_confirm" name="password_confirm" type="password" required autocomplete="new-password" placeholder="Re-enter password" data-match="password" data-label="Confirm password">
                        <button class="pw-toggle" type="button" data-pw-toggle="password_confirm" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
                    </div>
                    <?= field_error($errors, 'password_confirm') ?>
                </div>
            </div>

            <div class="form-check mb-4 field">
                <input class="form-check-input<?= field_class($errors, 'terms') ?>" type="checkbox" id="terms" name="terms" value="1" required <?= old('terms') ? 'checked' : '' ?>>
                <label class="form-check-label small" for="terms">I confirm that the information above is accurate and understand that <b>IMDC will verify my faculty record</b> before my account is activated. I agree to use IMFlow in line with university policies.</label>
                <?= field_error($errors, 'terms') ?>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit" data-loading="Submitting request…"><i class="bi bi-send"></i>Request faculty access</button>
            <p class="text-center small text-muted mt-3 mb-0">Already have an account? <a href="<?= e(url('login.php')) ?>" class="fw-semibold">Sign in</a></p>
        </form>
    </div>
<?php endif;
clear_old();
auth_end();
