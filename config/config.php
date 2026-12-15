<?php
/**
 * IMFlow configuration.
 *
 * Secrets (database password, AI API keys) come from environment variables.
 * On XAMPP the easiest way is to copy .env.example to .env in the project
 * folder and fill it in. Variables set in Apache (SetEnv) or Windows take
 * precedence over .env.
 *
 *   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD
 *   (the older IMFLOW_DB_* names from version 1 still work)
 */
$db = static fn(string $key, string $legacy, $default) => env($key, env($legacy, $default));

return [
    // 'development' shows detailed errors; use 'production' on a live server.
    'app_env'  => env('APP_ENV', env('IMFLOW_ENV', 'development')),

    // Leave null to auto-detect (e.g. "/imflow" when installed in htdocs/imflow).
    'base_url' => env('APP_BASE_URL', env('IMFLOW_BASE_URL')),

    'timezone' => env('APP_TIMEZONE', 'Asia/Manila'),

    'db' => [
        'host' => $db('DB_HOST', 'IMFLOW_DB_HOST', '127.0.0.1'),
        'port' => (int) $db('DB_PORT', 'IMFLOW_DB_PORT', 6310),
        'name' => $db('DB_NAME', 'IMFLOW_DB_NAME', 'imflow'),
        'user' => $db('DB_USER', 'IMFLOW_DB_USER', 'postgres'),
        'pass' => $db('DB_PASSWORD', 'IMFLOW_DB_PASS', 'jpgamo'),
    ],

    // Uploaded files live outside the public assets and are only served
    // through app/download.php after a permission check.
    'upload_dir'   => dirname(__DIR__) . '/storage/uploads',
    'log_dir'      => dirname(__DIR__) . '/storage/logs',

    'session_name'          => 'IMFLOWSESSID',
    'session_idle_minutes'  => 60,
    'remember_days'         => 30,
    'max_login_attempts'    => 5,
    'lockout_minutes'       => 15,
];
