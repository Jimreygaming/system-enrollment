<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/audit.php';

ensure_auth_schema($conn);

function normalize_text(string $value, int $maxLength = 100): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value) ?? $value;
    if (mb_strlen($value) > $maxLength) {
        $value = mb_substr($value, 0, $maxLength);
    }
    return $value;
}

function valid_name(string $name): bool
{
    return (bool)preg_match("/^[a-zA-Z][a-zA-Z .'-]{1,99}$/", $name);
}

$limit = (int)(getenv('REGISTER_RATE_LIMIT') ?: 8);
$window = (int)(getenv('REGISTER_RATE_WINDOW') ?: 3600);
enforce_rate_limit('register:' . get_client_ip(), max(1, $limit), max(60, $window), 'Too many registration attempts');

$payload = get_json_input();
$firstName = normalize_text((string)($payload['first_name'] ?? ''), 100);
$lastName = normalize_text((string)($payload['last_name'] ?? ''), 100);
$email = strtolower(normalize_text((string)($payload['email'] ?? ''), 150));
$password = (string)($payload['password'] ?? '');
$confirmPassword = (string)($payload['confirm_password'] ?? '');

if ($firstName === '' || $lastName === '' || $email === '' || $password === '' || $confirmPassword === '') {
    error_response('Missing required fields', 400);
}

if (!valid_name($firstName) || !valid_name($lastName)) {
    error_response('Name contains invalid characters', 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    error_response('Invalid email address', 400);
}

if (!str_ends_with($email, '.com')) {
    error_response('Student email must use a .com domain', 400);
}

if (strlen($password) < 8) {
    error_response('Password must be at least 8 characters', 400);
}

if (!hash_equals($password, $confirmPassword)) {
    error_response('Passwords do not match', 400);
}

$existingStmt = $conn->prepare('SELECT id, role, email_verified_at FROM users WHERE email = ? LIMIT 1');
if (!$existingStmt) {
    error_response('Database error', 500);
}
$existingStmt->bind_param('s', $email);
$existingStmt->execute();
$existingRes = $existingStmt->get_result();
$existing = $existingRes ? $existingRes->fetch_assoc() : null;
$existingStmt->close();

if ($existing) {
    error_response('Account already exists. Please log in.', 409);
}

$verificationWindowMinutes = (int)(getenv('REGISTRATION_VERIFIED_WINDOW_MINUTES') ?: 180);
$verificationWindowMinutes = max(10, $verificationWindowMinutes);

$verifyStmt = $conn->prepare(
    "SELECT id, verified_at, consumed_at
     FROM registration_email_verifications
     WHERE email = ?
     LIMIT 1"
);
if (!$verifyStmt) {
    error_response('Database error', 500);
}
$verifyStmt->bind_param('s', $email);
$verifyStmt->execute();
$verifyRes = $verifyStmt->get_result();
$verifyRow = $verifyRes ? $verifyRes->fetch_assoc() : null;
$verifyStmt->close();

if (!$verifyRow || empty($verifyRow['verified_at'])) {
    error_response('Please verify your email code first.', 409, [
        'code_verification_required' => true,
    ]);
}
if (!empty($verifyRow['consumed_at'])) {
    error_response('Verification code already used. Request a new code.', 409, [
        'code_verification_required' => true,
    ]);
}

$verifiedAtTs = strtotime((string)$verifyRow['verified_at']);
if ($verifiedAtTs === false || $verifiedAtTs < (time() - $verificationWindowMinutes * 60)) {
    error_response('Verification expired. Request and verify a new code.', 409, [
        'code_verification_required' => true,
    ]);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

$insert = $conn->prepare(
    "INSERT INTO users (first_name, last_name, email, password_hash, role, email_verified_at, verification_token_hash, verification_expires_at)
     VALUES (?, ?, ?, ?, 'student', NOW(), NULL, NULL)"
);
if (!$insert) {
    error_response('Database error', 500);
}

$insert->bind_param('ssss', $firstName, $lastName, $email, $passwordHash);
if (!$insert->execute()) {
    $insert->close();
    error_response('Failed to create account', 500);
}
$userId = (int)$insert->insert_id;
$insert->close();

$consumeStmt = $conn->prepare(
    "UPDATE registration_email_verifications
     SET consumed_at = NOW()
     WHERE id = ?"
);
if ($consumeStmt) {
    $verifyId = (int)$verifyRow['id'];
    $consumeStmt->bind_param('i', $verifyId);
    $consumeStmt->execute();
    $consumeStmt->close();
}

session_regenerate_id(true);
login_as_user([
    'id' => $userId,
    'role' => 'student',
    'email' => $email,
    'first_name' => $firstName,
    'last_name' => $lastName,
    'email_verified_at' => date('Y-m-d H:i:s'),
]);

audit_log('student_registered', [
    'user_id' => $userId,
    'email' => $email,
    'verified_via_code' => true,
]);

success_response(
    [
        'user_id' => $userId,
        'role' => 'student',
        'csrf_token' => ensure_csrf_token(),
        'user' => [
            'id' => $userId,
            'role' => 'student',
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email_verified' => true,
        ],
    ],
    'Account created successfully.',
    201
);
