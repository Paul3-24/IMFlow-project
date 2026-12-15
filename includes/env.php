<?php
/**
 * Minimal .env loader.
 *
 * Reads KEY=VALUE lines from the project's .env file into the process
 * environment so getenv() can see them. Real environment variables (set in
 * Apache with SetEnv, in Windows System Properties, or by the host) always
 * win over the file. Keep .env out of version control and out of the web
 * root's reach (the bundled .htaccess blocks it).
 */
function imflow_load_env(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (str_starts_with($key, 'export ')) {
            $key = trim(substr($key, 7));
        }
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
            continue;
        }
        $len = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        } else {
            $value = trim(preg_replace('/\s+#.*$/', '', $value));   // strip inline comments
        }
        if (getenv($key) === false) {          // never override a real environment variable
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

/** Read an environment variable; empty strings count as unset. */
function env(string $key, $default = null)
{
    $v = getenv($key);
    if ($v === false || $v === '') {
        $v = $_SERVER[$key] ?? null;              // Apache SetEnv lands here on some setups
    }
    return ($v === null || $v === false || $v === '') ? $default : $v;
}
