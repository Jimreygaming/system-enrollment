<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function set_json_header(): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
}

function json_response(array $payload, int $statusCode = 200): void
{
    set_json_header();
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function success_response(array $data = [], string $message = 'OK', int $statusCode = 200): void
{
    json_response(
        [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ],
        $statusCode
    );
}

function error_response(string $error, int $statusCode = 400, array $extra = []): void
{
    $payload = array_merge(
        [
            'success' => false,
            'error' => $error,
        ],
        $extra
    );
    json_response($payload, $statusCode);
}

function require_method(string $expectedMethod): void
{
    $expected = strtoupper($expectedMethod);
    $actual = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($actual !== $expected) {
        if (!headers_sent()) {
            header("Allow: {$expected}, OPTIONS");
        }
        error_response('Method not allowed', 405);
    }
}

function get_json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function query_int(string $name, int $default, int $min, int $max): int
{
    $value = filter_input(INPUT_GET, $name, FILTER_VALIDATE_INT);
    if ($value === false || $value === null) {
        return $default;
    }

    return max($min, min($max, $value));
}

function query_string(string $name, string $default = ''): string
{
    $value = filter_input(INPUT_GET, $name, FILTER_UNSAFE_RAW);
    if (!is_string($value)) {
        return $default;
    }
    return trim($value);
}

function get_client_ip(): string
{
    $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($headers as $header) {
        $value = $_SERVER[$header] ?? '';
        if (!is_string($value) || $value === '') {
            continue;
        }

        if ($header === 'HTTP_X_FORWARDED_FOR') {
            $parts = explode(',', $value);
            $value = trim($parts[0] ?? '');
        }

        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }
    }
    return '0.0.0.0';
}

function safe_bool(mixed $value): bool
{
    return filter_var($value, FILTER_VALIDATE_BOOL) === true;
}

