<?php
/**
 * IMFlow bootstrap – include this at the top of every page.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('IMFLOW_VERSION', '2.0.0');

require APP_ROOT . '/includes/env.php';
imflow_load_env(APP_ROOT . '/.env');
$GLOBALS['config'] = require APP_ROOT . '/config/config.php';
$GLOBALS['config']['ai'] = require APP_ROOT . '/config/ai.php';

function config(string $key, $default = null)
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

date_default_timezone_set(config('timezone', 'Asia/Manila'));

if (config('app_env') === 'production') {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

foreach ([config('upload_dir'), config('log_dir')] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}
ini_set('log_errors', '1');
ini_set('error_log', config('log_dir') . '/php-error.log');

require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/helpers.php';
require APP_ROOT . '/includes/security.php';
require APP_ROOT . '/includes/audit.php';
require APP_ROOT . '/includes/auth.php';
require APP_ROOT . '/includes/mailer.php';
require APP_ROOT . '/includes/notify.php';
require APP_ROOT . '/includes/workflow.php';
require APP_ROOT . '/includes/uploads.php';
require APP_ROOT . '/includes/layout/partials.php';
require APP_ROOT . '/includes/ai_ui.php';

spl_autoload_register(static function (string $class): void {
    foreach (['services', 'controllers'] as $dir) {
        $file = APP_ROOT . '/' . $dir . '/' . $class . '.php';
        if (preg_match('/^[A-Za-z]+$/', $class) && is_file($file)) {
            require $file;
            return;
        }
    }
});

set_exception_handler(static function (Throwable $e): void {
    error_log('[IMFlow] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (is_api_request()) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Server error']);
        return;
    }
    $debug = config('app_env') !== 'production';
    $title = 'Something went wrong';
    $message = $debug ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : 'An unexpected error occurred. Please try again or contact IMDC.';
    if ($e instanceof PDOException && str_contains($e->getMessage(), 'could not find driver')) {
        $message = 'The PHP pdo_pgsql extension is not enabled. Enable extension=pdo_pgsql and extension=pgsql in php.ini, then restart Apache.';
    } elseif ($e instanceof PDOException && !$debug) {
        $message = 'The database is unavailable. Check the DB_* settings in your .env file.';
    }
    render_error_page(500, $title, $message);
});

start_secure_session();
send_security_headers();
