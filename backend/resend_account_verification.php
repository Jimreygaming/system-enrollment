<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], false);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/account_verification.php';
require_once __DIR__ . '/mail_helper.php';
require_once __DIR__ . '/audit.php';

ensure_auth_schema($conn);

$limit = (int)(getenv('RESEND_ACCOUNT_VERIFY_RATE_LIMIT') ?: 6);
$window = (int)(getenv('RESEND_ACCOUNT_VERIFY_RATE_WINDOW') ?: 3600);
enforce_rate_limit('resend_account_verify:' . get_client_ip(), max(1, $limit), max(60, $window), 'Too many resend attempts');

$payload = get_json_input();
$email = strtolower(trim((string)($payload['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    error_response('Valid email is required', 400);
}

$stmt = $conn->prepare(
    "SELECT id, first_name, email, role, email_verified_at
     FROM users
     WHERE email = ?
     LIMIT 1"
);
if (!$stmt) {
    error_response('Database error', 500);
}
$stmt->bind_param('s', $email);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    success_response([], 'If your account exists, a verification email has been sent.');
}

if (!empty($row['email_verified_at'])) {
    success_response(
        [
            'already_verified' => true,
            'email' => (string)$row['email'],
        ],
        'Account email is already verified'
    );
}

$tokenBundle = generate_account_verification_token_bundle();
$verificationUrl = build_account_verification_url($tokenBundle['token']);
$ttlMinutes = account_verification_token_ttl_minutes();

$update = $conn->prepare(
    "UPDATE users
     SET verification_token_hash = ?, verification_expires_at = ?
     WHERE id = ?"
);
if (!$update) {
    error_response('Database error', 500);
}
$id = (int)$row['id'];
$hash = $tokenBundle['hash'];
$expiresAt = $tokenBundle['expires_at'];
$update->bind_param('ssi', $hash, $expiresAt, $id);
$update->execute();
$update->close();

$sent = send_account_verification_email((string)$row['email'], (string)$row['first_name'], $verificationUrl, $ttlMinutes);

audit_log('account_verification_resent', [
    'user_id' => $id,
    'email' => (string)$row['email'],
    'role' => (string)$row['role'],
    'sent' => $sent,
]);

success_response(
    [
        'email' => (string)$row['email'],
        'role' => (string)$row['role'],
        'verification_sent' => $sent,
    ],
    'Verification email sent'
);

