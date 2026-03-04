<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function account_verification_token_ttl_minutes(): int
{
    $ttl = (int)(getenv('ACCOUNT_VERIFY_TOKEN_TTL_MINUTES') ?: 60);
    return max(5, $ttl);
}

/**
 * Returns ['token' => string, 'hash' => string, 'expires_at' => string]
 */
function generate_account_verification_token_bundle(): array
{
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + account_verification_token_ttl_minutes() * 60);

    return [
        'token' => $token,
        'hash' => $hash,
        'expires_at' => $expiresAt,
    ];
}

function build_account_verification_url(string $token): string
{
    $base = rtrim((string)(getenv('APP_PUBLIC_URL') ?: 'http://localhost:5173'), '/');
    return $base . '/verify-account?token=' . rawurlencode($token);
}

