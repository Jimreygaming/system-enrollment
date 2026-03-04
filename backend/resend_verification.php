<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], false);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/verification.php';
require_once __DIR__ . '/mail_helper.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/enrollment_events.php';
ensure_enrollments_schema($conn);

$limit = (int)(getenv('RESEND_VERIFY_RATE_LIMIT') ?: 6);
$window = (int)(getenv('RESEND_VERIFY_RATE_WINDOW') ?: 3600);
enforce_rate_limit('resend_verify:' . get_client_ip(), max(1, $limit), max(60, $window), 'Too many resend attempts');

$payload = get_json_input();
$email = strtolower(trim((string)($payload['email'] ?? '')));
$lastName = trim((string)($payload['last_name'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $lastName === '') {
    error_response('Email and last name are required', 400);
}

$stmt = $conn->prepare(
    "SELECT id, first_name, last_name, email, email_verified_at, status
     FROM enrollments
     WHERE email = ?
     ORDER BY created_at DESC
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

if (!$row || strcasecmp((string)$row['last_name'], $lastName) !== 0) {
    error_response('Enrollment record not found', 404);
}

if (!empty($row['email_verified_at'])) {
    success_response(
        [
            'already_verified' => true,
            'email' => (string)$row['email'],
        ],
        'Email is already verified'
    );
}

$tokenBundle = generate_verification_token_bundle();
$verificationUrl = build_verification_url($tokenBundle['token']);
$ttlMinutes = verification_token_ttl_minutes();

$update = $conn->prepare(
    "UPDATE enrollments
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

$sent = send_verification_email((string)$row['email'], (string)$row['first_name'], $verificationUrl, $ttlMinutes);

audit_log('enrollment_verification_resent', [
    'enrollment_id' => $id,
    'email' => (string)$row['email'],
    'sent' => $sent,
]);

record_enrollment_event(
    $conn,
    $id,
    'verification_resent',
    'Verification email resent',
    $sent ? null : 'Email service not available',
    'student',
    null
);

success_response(
    [
        'email' => (string)$row['email'],
        'verification_sent' => $sent,
        'status' => (string)$row['status'],
    ],
    'Verification email sent'
);
