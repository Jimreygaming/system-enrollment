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

ensure_auth_schema($conn);

$payload = get_json_input();
$email = strtolower(trim((string)($payload['email'] ?? '')));
$code = trim((string)($payload['code'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    error_response('Invalid email address', 400);
}
if (!preg_match('/^\d{6}$/', $code)) {
    error_response('Verification code must be 6 digits', 400);
}

$verifyLimit = (int)(getenv('VERIFY_REG_CODE_RATE_LIMIT') ?: 20);
$verifyWindow = (int)(getenv('VERIFY_REG_CODE_RATE_WINDOW') ?: 3600);
enforce_rate_limit('verify_reg_code:' . get_client_ip() . ':' . $email, max(1, $verifyLimit), max(60, $verifyWindow), 'Too many verification attempts');

$stmt = $conn->prepare(
    "SELECT id, code_hash, expires_at, verified_at, consumed_at, attempt_count
     FROM registration_email_verifications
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
    error_response('No verification code found for this email', 404);
}

if (!empty($row['consumed_at'])) {
    error_response('Verification already used. Request a new code.', 409);
}

if (!empty($row['verified_at'])) {
    success_response(
        [
            'email' => $email,
            'verified' => true,
            'already_verified' => true,
        ],
        'Email already verified'
    );
}

$expiresAt = strtotime((string)$row['expires_at']);
if ($expiresAt !== false && $expiresAt < time()) {
    error_response('Verification code expired. Request a new code.', 410);
}

$attemptCount = (int)($row['attempt_count'] ?? 0);
if ($attemptCount >= 8) {
    error_response('Too many invalid code attempts. Request a new code.', 429);
}

$codeHash = hash('sha256', $code);
if (!hash_equals((string)$row['code_hash'], $codeHash)) {
    $newAttemptCount = $attemptCount + 1;
    $attemptUpdate = $conn->prepare(
        "UPDATE registration_email_verifications
         SET attempt_count = ?
         WHERE id = ?"
    );
    if ($attemptUpdate) {
        $id = (int)$row['id'];
        $attemptUpdate->bind_param('ii', $newAttemptCount, $id);
        $attemptUpdate->execute();
        $attemptUpdate->close();
    }

    error_response('Invalid verification code', 400);
}

$update = $conn->prepare(
    "UPDATE registration_email_verifications
     SET verified_at = NOW(),
         attempt_count = 0
     WHERE id = ?"
);
if (!$update) {
    error_response('Database error', 500);
}
$id = (int)$row['id'];
$update->bind_param('i', $id);
$update->execute();
$update->close();

audit_log('registration_code_verified', [
    'email' => $email,
]);

success_response(
    [
        'email' => $email,
        'verified' => true,
    ],
    'Email verified successfully'
);

