<?php
declare(strict_types=1);

if (defined('BACKEND_BOOTSTRAPPED')) {
    return;
}
define('BACKEND_BOOTSTRAPPED', true);

/**
 * Lightweight .env loader for local development.
 */
function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $key = trim($parts[0]);
        $value = trim($parts[1]);
        if ($key === '') {
            continue;
        }

        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        // Always apply .env values so web worker processes don't keep stale values.
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

load_env_file(__DIR__ . '/.env');

$timezone = getenv('APP_TIMEZONE') ?: 'UTC';
date_default_timezone_set($timezone);

$appEnv = getenv('APP_ENV') ?: 'development';
if ($appEnv === 'production') {
    ini_set('display_errors', '0');
}

if (PHP_SAPI !== 'cli') {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}
