<?php
/**
 * General helpers: escaping, URLs, flash messages, formatting, pagination.
 */

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL path prefix where IMFlow is installed ('' or e.g. '/imflow'). */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $configured = config('base_url');
    if ($configured !== null) {
        return $base = rtrim((string) $configured, '/');
    }
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
    $docRoot = str_replace('\\', '/', $docRoot);
    $appRoot = str_replace('\\', '/', $appRoot);
    if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $base = substr($appRoot, strlen($docRoot));
    } else {
        // Fallback: derive from the script path
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $rel = str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '', strlen($appRoot)));
        $base = $rel !== '' && str_ends_with($script, $rel) ? substr($script, 0, -strlen($rel)) : '';
    }
    return $base = rtrim($base, '/');
}

function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    if ($query) {
        $u .= (str_contains($u, '?') ? '&' : '?') . http_build_query($query);
    }
    return $u;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? substr((string) filemtime($file), -6) : IMFLOW_VERSION;
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path, array $query = []): never
{
    $target = preg_match('#^https?://#', $path) ? $path : url($path, $query);
    header('Location: ' . $target);
    exit;
}

/** Redirect back to a same-site path supplied in the form, or to $fallback. */
function redirect_back(string $fallback): never
{
    $back = (string) ($_POST['_back'] ?? '');
    if ($back !== '' && str_starts_with($back, base_path() . '/') && !str_starts_with($back, '//')
        && !preg_match('#[\r\n\\\\]#', $back)) {
        header('Location: ' . $back);
        exit;
    }
    redirect($fallback);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_api_request(): bool
{
    return str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/');
}

function input(string $key, $default = '')
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function int_param(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $_GET[$key] ?? null;
    return (is_scalar($v) && preg_match('/^\d+$/', (string) $v)) ? (int) $v : $default;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- Flash messages & old input ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function keep_old(array $data): void
{
    unset($data['password'], $data['password_confirm'], $data['_csrf'], $data['current_password']);
    $_SESSION['old'] = $data;
}

function old(string $key, $default = '')
{
    return $_SESSION['old'][$key] ?? $default;
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

function set_errors(array $errors): void
{
    $_SESSION['errors'] = $errors;
}

function take_errors(): array
{
    $e = $_SESSION['errors'] ?? [];
    unset($_SESSION['errors']);
    return $e;
}

/* ---------- Settings ---------- */

function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        try {
            foreach (db_all('SELECT key, value FROM system_settings') as $r) {
                $cache[$r['key']] = $r['value'];
            }
        } catch (Throwable $e) {
            // DB not ready – fall back to defaults
        }
    }
    return $cache;
}

function setting(string $key, $default = null)
{
    return settings_all()[$key] ?? $default;
}

function setting_bool(string $key): bool
{
    return in_array((string) setting($key, '0'), ['1', 'true', 'yes', 'on'], true);
}

function setting_list(string $key, string $default = ''): array
{
    return array_values(array_filter(array_map(
        fn($x) => strtolower(trim($x)),
        explode(',', (string) setting($key, $default))
    )));
}

/* ---------- Formatting ---------- */

function fmt_date(?string $ts, string $format = 'M j, Y'): string
{
    return $ts ? date($format, strtotime($ts)) : '—';
}

function fmt_datetime(?string $ts): string
{
    return $ts ? date('M j, Y g:i A', strtotime($ts)) : '—';
}

function time_ago(?string $ts): string
{
    if (!$ts) {
        return '—';
    }
    $diff = time() - strtotime($ts);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
    return fmt_date($ts);
}

function human_size($bytes): string
{
    $bytes = (float) $bytes;
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, $i ? 1 : 0) . ' ' . $units[$i];
}

function initials(string $first, string $last = ''): string
{
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function full_name(array $row, string $prefix = ''): string
{
    return trim(($row[$prefix . 'first_name'] ?? '') . ' ' . ($row[$prefix . 'last_name'] ?? ''));
}

function current_academic_year(): string
{
    $y = (int) date('Y');
    // Philippine AY typically starts in August
    return ((int) date('n') >= 8) ? "$y-" . ($y + 1) : ($y - 1) . "-$y";
}

function academic_year_options(): array
{
    $cur = (int) substr(current_academic_year(), 0, 4);
    $out = [];
    for ($y = $cur + 1; $y >= $cur - 5; $y--) {
        $out[] = "$y-" . ($y + 1);
    }
    return $out;
}

function recommendation_label(?string $r): string
{
    return [
        'approve'         => 'Approve',
        'minor_revisions' => 'Minor revisions',
        'major_revisions' => 'Major revisions',
        'reject'          => 'Reject',
    ][$r] ?? '—';
}

function decision_meta(?string $d): array
{
    return [
        'approved'        => ['Approved', 'success'],
        'approved_minor'  => ['Approved with Minor Revisions', 'info'],
        'major_revisions' => ['Requires Major Revisions', 'warning'],
        'rejected'        => ['Rejected', 'danger'],
    ][$d] ?? ['—', 'secondary'];
}

/* ---------- Pagination ---------- */

function paginate(int $total, int $perPage = 15): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, int_param('page', 1)), $pages);
    return ['total' => $total, 'per' => $perPage, 'page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage];
}

function pagination_links(array $p): string
{
    if ($p['pages'] <= 1) {
        $from = $p['total'] ? 1 : 0;
        return '<div class="table-footer"><span class="text-muted small">Showing ' . $from . '–' . $p['total'] . ' of ' . $p['total'] . '</span></div>';
    }
    $q = $_GET;
    $html = '<div class="table-footer"><span class="text-muted small">Showing ' . ($p['offset'] + 1) . '–'
        . min($p['offset'] + $p['per'], $p['total']) . ' of ' . $p['total'] . '</span><nav><ul class="pagination pagination-sm mb-0">';
    $mk = function (int $n, string $label, bool $disabled = false, bool $active = false) use ($q) {
        $q['page'] = $n;
        $href = '?' . http_build_query($q);
        return '<li class="page-item' . ($disabled ? ' disabled' : '') . ($active ? ' active' : '') . '"><a class="page-link" href="' . e($href) . '">' . $label . '</a></li>';
    };
    $html .= $mk($p['page'] - 1, '&lsaquo;', $p['page'] <= 1);
    for ($i = max(1, $p['page'] - 2); $i <= min($p['pages'], $p['page'] + 2); $i++) {
        $html .= $mk($i, (string) $i, false, $i === $p['page']);
    }
    $html .= $mk($p['page'] + 1, '&rsaquo;', $p['page'] >= $p['pages']);
    return $html . '</ul></nav></div>';
}

/* ---------- Errors ---------- */

function render_error_page(int $code, string $title, string $message): never
{
    if (!headers_sent()) {
        http_response_code($code);
    }
    $home = function_exists('current_user') && current_user() ? url('app/dashboard.php') : url('index.php');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' · IMFlow</title><link rel="stylesheet" href="' . e(asset('css/app.css')) . '"></head>'
        . '<body class="error-page"><main class="error-card"><div class="error-code">' . $code . '</div><h1>' . e($title) . '</h1><p>'
        . e($message) . '</p><a class="btn btn-primary" href="' . e($home) . '">Go back home</a></main></body></html>';
    exit;
}

function abort(int $code = 403, string $message = 'You do not have permission to access this page.'): never
{
    $titles = [403 => 'Access denied', 404 => 'Not found', 400 => 'Bad request'];
    if (is_api_request()) {
        json_response(['ok' => false, 'error' => $message], $code);
    }
    render_error_page($code, $titles[$code] ?? 'Error', $message);
}
