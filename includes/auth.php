<?php
/**
 * Authentication, remember-me tokens and role-based access control.
 */

const ROLE_PERMISSIONS = [
    'admin' => ['*'],
    'staff' => [
        'submissions.view_all', 'submissions.check', 'assignments.manage', 'archive.manage',
        'archive.view', 'reports.view', 'users.view', 'users.verify', 'comments.add',
    ],
    'reviewer' => ['reviews.perform', 'archive.view', 'comments.add'],
    'faculty'  => ['submissions.create', 'archive.view', 'comments.add'],
];
// Permissions only an administrator holds (via '*'):
//   approvals.decide, users.manage, settings.manage, audit.view, departments.manage

function current_user(bool $refresh = false): ?array
{
    static $user = false;
    if ($user !== false && !$refresh) {
        return $user;
    }
    $user = null;
    if (empty($_SESSION['user_id'])) {
        try_remember_login();
    }
    if (!empty($_SESSION['user_id'])) {
        $row = db_one(
            'SELECT u.*, r.name AS role, r.label AS role_label, d.name AS department_name, d.code AS department_code
               FROM users u
               JOIN roles r ON r.id = u.role_id
          LEFT JOIN departments d ON d.id = u.department_id
              WHERE u.id = :id',
            ['id' => (int) $_SESSION['user_id']]
        );
        if ($row && $row['status'] === 'active') {
            unset($row['password_hash'], $row['remember_hash']);
            $user = $row;
        } else {
            unset($_SESSION['user_id']);
        }
    }
    return $user;
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function user_role(): ?string
{
    return current_user()['role'] ?? null;
}

function has_role(string ...$roles): bool
{
    return in_array(user_role(), $roles, true);
}

function can(string $permission): bool
{
    $role = user_role();
    if (!$role) {
        return false;
    }
    $perms = ROLE_PERMISSIONS[$role] ?? [];
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Authentication required'], 401);
        }
        $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? null;
        flash('info', 'Please sign in to continue.');
        redirect('login.php');
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        abort(403);
    }
    return $u;
}

function require_perm(string $permission): array
{
    $u = require_login();
    if (!can($permission)) {
        abort(403);
    }
    return $u;
}

function guest_only(): void
{
    if (current_user()) {
        redirect('app/dashboard.php');
    }
}

/**
 * Validate credentials. Returns [user|null, errorMessage|null].
 */
function attempt_login(string $identifier, string $password): array
{
    $generic = 'Incorrect email/username or password.';
    $user = db_one(
        'SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id
          WHERE lower(u.email) = lower(:i) OR lower(u.username) = lower(:i) LIMIT 1',
        ['i' => $identifier]
    );
    if (!$user) {
        password_verify($password, '$2y$10$E/ZW6ZibHDvQqOvIcOoCjuUz5HrFNw6kWVbu7uNBLCMIBJzpT4ZK.'); // equalise timing
        log_activity('auth.login_failed', 'user', null, ['identifier' => mb_substr($identifier, 0, 80)]);
        return [null, $generic];
    }
    if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
        $mins = (int) ceil((strtotime($user['locked_until']) - time()) / 60);
        return [null, "Too many failed attempts. Try again in {$mins} minute(s)."];
    }
    if (!password_verify($password, $user['password_hash'])) {
        $fails = (int) $user['failed_logins'] + 1;
        $max = (int) config('max_login_attempts', 5);
        if ($fails >= $max) {
            db_exec("UPDATE users SET failed_logins = 0, locked_until = now() + make_interval(mins => :m) WHERE id = :id",
                ['m' => (int) config('lockout_minutes', 15), 'id' => $user['id']]);
            log_activity('auth.locked', 'user', (int) $user['id'], [], (int) $user['id']);
            return [null, 'Too many failed attempts. Your account is locked for ' . config('lockout_minutes', 15) . ' minutes.'];
        }
        db_exec('UPDATE users SET failed_logins = :f WHERE id = :id', ['f' => $fails, 'id' => $user['id']]);
        log_activity('auth.login_failed', 'user', (int) $user['id'], [], (int) $user['id']);
        return [null, $generic];
    }
    switch ($user['status']) {
        case 'pending':
            return [null, 'Your account is awaiting verification by IMDC. You will be notified once it is approved.'];
        case 'rejected':
            return [null, 'Your registration was not approved. Please contact IMDC for assistance.'];
        case 'inactive':
            return [null, 'Your account is deactivated. Please contact IMDC.'];
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE users SET password_hash = :h WHERE id = :id',
            ['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['id']]);
    }
    return [$user, null];
}

function login_user(array $user, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['created_at'] = time();
    db_exec('UPDATE users SET last_login_at = now(), failed_logins = 0, locked_until = NULL WHERE id = :id', ['id' => $user['id']]);
    if ($remember) {
        issue_remember_token((int) $user['id']);
    }
    log_activity('auth.login', 'user', (int) $user['id'], [], (int) $user['id']);
}

function logout_user(): void
{
    if ($id = current_user_id()) {
        log_activity('auth.logout', 'user', $id, [], $id);
        db_exec('UPDATE users SET remember_selector = NULL, remember_hash = NULL, remember_expires = NULL WHERE id = :id', ['id' => $id]);
    }
    clear_remember_cookie();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ----- Remember me (selector/validator pattern) ----- */

function remember_cookie_name(): string
{
    return 'imflow_remember';
}

function issue_remember_token(int $userId): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $days = (int) config('remember_days', 30);
    db_exec(
        "UPDATE users SET remember_selector = :s, remember_hash = :h, remember_expires = now() + make_interval(days => :d) WHERE id = :id",
        ['s' => $selector, 'h' => hash('sha256', $validator), 'd' => $days, 'id' => $userId]
    );
    setcookie(remember_cookie_name(), $selector . ':' . $validator, [
        'expires'  => time() + $days * 86400,
        'path'     => base_path() === '' ? '/' : base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_remember_cookie(): void
{
    setcookie(remember_cookie_name(), '', [
        'expires' => time() - 3600, 'path' => base_path() === '' ? '/' : base_path() . '/',
        'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function try_remember_login(): void
{
    $cookie = $_COOKIE[remember_cookie_name()] ?? '';
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{18}):([a-f0-9]{64})$/', $cookie, $m)) {
        return;
    }
    try {
        $u = db_one("SELECT id, remember_hash, status FROM users WHERE remember_selector = :s AND remember_expires > now()", ['s' => $m[1]]);
    } catch (Throwable $e) {
        return;
    }
    if ($u && $u['status'] === 'active' && hash_equals((string) $u['remember_hash'], hash('sha256', $m[2]))) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $u['id'];
        issue_remember_token((int) $u['id']); // rotate
    } else {
        clear_remember_cookie();
    }
}

/* ----- Password policy ----- */

function password_problems(string $pw): array
{
    $p = [];
    if (strlen($pw) < 8) $p[] = 'at least 8 characters';
    if (!preg_match('/[A-Z]/', $pw)) $p[] = 'an uppercase letter';
    if (!preg_match('/[a-z]/', $pw)) $p[] = 'a lowercase letter';
    if (!preg_match('/\d/', $pw)) $p[] = 'a number';
    return $p;
}

/** Sidebar navigation per role. */
function nav_items(): array
{
    $role = user_role();
    $items = [
        'faculty' => [
            ['dashboard', 'Dashboard', 'grid-1x2', 'app/dashboard.php'],
            ['my-submissions', 'My Submissions', 'folder2-open', 'app/submissions.php'],
            ['new-submission', 'New Submission', 'plus-square', 'app/submission-new.php'],
            ['notifications', 'Notifications', 'bell', 'app/notifications.php'],
            ['archive', 'Archived Materials', 'archive', 'app/archive.php'],
            ['profile', 'My Profile', 'person-circle', 'app/profile.php'],
        ],
        'reviewer' => [
            ['dashboard', 'Dashboard', 'grid-1x2', 'app/dashboard.php'],
            ['assigned', 'Assigned Materials', 'inboxes', 'app/reviews.php'],
            ['pending', 'Pending Reviews', 'hourglass-split', 'app/reviews.php?tab=pending'],
            ['completed', 'Completed Reviews', 'check2-square', 'app/reviews.php?tab=completed'],
            ['notifications', 'Notifications', 'bell', 'app/notifications.php'],
            ['profile', 'My Profile', 'person-circle', 'app/profile.php'],
        ],
        'staff' => [
            ['dashboard', 'Dashboard', 'grid-1x2', 'app/dashboard.php'],
            ['submissions', 'Submissions', 'folder2-open', 'app/submissions.php'],
            ['faculty', 'Faculty Management', 'people', 'app/admin/users.php?role=faculty'],
            ['reviewer-mgmt', 'Reviewer Management', 'person-badge', 'app/admin/reviewers.php'],
            ['review-mgmt', 'Review Management', 'clipboard-check', 'app/admin/assignments.php'],
            ['archive', 'Archived Materials', 'archive', 'app/archive.php'],
            ['reports', 'Reports', 'bar-chart-line', 'app/admin/reports.php'],
            ['notifications', 'Notifications', 'bell', 'app/notifications.php'],
            ['profile', 'My Profile', 'person-circle', 'app/profile.php'],
        ],
    ];
    $items['admin'] = [
        ['dashboard', 'Dashboard', 'grid-1x2', 'app/dashboard.php'],
        ['submissions', 'Submissions', 'folder2-open', 'app/submissions.php'],
        ['faculty', 'Faculty Management', 'people', 'app/admin/users.php?role=faculty'],
        ['reviewer-mgmt', 'Reviewer Management', 'person-badge', 'app/admin/reviewers.php'],
        ['review-mgmt', 'Review Management', 'clipboard-check', 'app/admin/assignments.php'],
        ['approvals', 'Approvals', 'patch-check', 'app/approvals.php'],
        ['archive', 'Archived Materials', 'archive', 'app/archive.php'],
        ['reports', 'Reports', 'bar-chart-line', 'app/admin/reports.php'],
        ['settings', 'System Settings', 'sliders', 'app/admin/settings.php'],
        ['audit', 'Audit Logs', 'journal-text', 'app/admin/audit-logs.php'],
    ];
    $list = $items[$role] ?? [];
    // IMFlow AI Assistant entry, right after the dashboard
    if ($list && function_exists('setting_bool') && setting_bool('ai_enabled')) {
        array_splice($list, 1, 0, [['ai', 'IMFlow AI', 'stars', 'app/ai/index.php']]);
    }
    // BISU templates: managed by administrators, viewable by IMDC staff and reviewers
    if ($list && in_array($role, ['admin', 'staff', 'reviewer'], true)) {
        $pos = array_search('archive', array_column($list, 0), true);
        array_splice($list, $pos === false ? count($list) : $pos, 0, [['templates', 'BISU Templates', 'journal-richtext', 'app/admin/templates.php']]);
    }
    return $list;
}
