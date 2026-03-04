<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], false);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/mail_helper.php';

ensure_auth_schema($conn);

$payload = get_json_input();
$email = strtolower(trim((string)($payload['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    error_response('Invalid email address', 400);
}
if (!str_ends_with($email, '.com')) {
    error_response('Student email must use a .com domain', 400);
}

$sendLimit = (int)(getenv('SEND_REG_CODE_RATE_LIMIT') ?: 6);
$sendWindow = (int)(getenv('SEND_REG_CODE_RATE_WINDOW') ?: 3600);
enforce_rate_limit('send_reg_code:' . get_client_ip() . ':' . $email, max(1, $sendLimit), max(60, $sendWindow), 'Too many code requests');

$existingStmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
if (!$existingStmt) {
    error_response('Database error', 500);
}
$existingStmt->bind_param('s', $email);
$existingStmt->execute();
$existingRes = $existingStmt->get_result();
$existing = $existingRes ? $existingRes->fetch_assoc() : null;
$existingStmt->close();

if ($existing) {
    error_response('Account already exists. Please login.', 409);
}

$ttlMinutes = (int)(getenv('REGISTRATION_CODE_TTL_MINUTES') ?: 10);
$ttlMinutes = max(3, $ttlMinutes);
$code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$codeHash = hash('sha256', $code);
$expiresAt = date('Y-m-d H:i:s', time() + $ttlMinutes * 60);

$stmt = $conn->prepare(
    "INSERT INTO registration_email_verifications (email, code_hash, expires_at, verified_at, consumed_at, attempt_count)
     VALUES (?, ?, ?, NULL, NULL, 0)
     ON DUPLICATE KEY UPDATE
       code_hash = VALUES(code_hash),
       expires_at = VALUES(expires_at),
       verified_at = NULL,
       consumed_at = NULL,
       attempt_count = 0"
);
if (!$stmt) {
    error_response('Database error', 500);
}
$stmt->bind_param('sss', $email, $codeHash, $expiresAt);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    error_response('Failed to create verification code', 500);
}

$sent = send_registration_code_email($email, $code, $ttlMinutes);
if (!$sent) {
    error_response('Failed to send verification code email', 500);
}

audit_log('registration_code_sent', [
    'email' => $email,
    'expires_at' => $expiresAt,
]);

success_response(
    [
        'email' => $email,
        'expires_in_minutes' => $ttlMinutes,
        'sent' => true,
    ],
    'Verification code sent'
);

