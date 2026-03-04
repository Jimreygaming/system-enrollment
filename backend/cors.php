<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function get_allowed_origins(): array
{
    $originsRaw = getenv('FRONTEND_ORIGINS');
    if (is_string($originsRaw) && trim($originsRaw) !== '') {
        $parts = array_map('trim', explode(',', $originsRaw));
        return array_values(array_filter($parts, static fn($o) => $o !== ''));
    }

    $single = getenv('FRONTEND_ORIGIN') ?: 'http://localhost:5173';
    return [$single];
}

function handle_cors(array $allowedMethods = ['GET', 'POST', 'OPTIONS'], bool $allowCredentials = false): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowedOrigins = get_allowed_origins();
    $fallbackOrigin = $allowedOrigins[0] ?? 'http://localhost:5173';
    $responseOrigin = in_array($origin, $allowedOrigins, true) ? $origin : $fallbackOrigin;

    header("Access-Control-Allow-Origin: {$responseOrigin}");
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: ' . implode(', ', $allowedMethods));
    header('Access-Control-Max-Age: 600');

    if ($allowCredentials) {
        header('Access-Control-Allow-Credentials: true');
    }

    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

