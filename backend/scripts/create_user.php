<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden\n";
    exit(1);
}

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/schema.php';
require_once dirname(__DIR__) . '/account_verification.php';

ensure_auth_schema($conn);

$role = strtolower(trim((string)($argv[1] ?? '')));
$firstName = trim((string)($argv[2] ?? ''));
$lastName = trim((string)($argv[3] ?? ''));
$email = strtolower(trim((string)($argv[4] ?? '')));
$password = (string)($argv[5] ?? '');
$verified = (string)($argv[6] ?? '1') !== '0';

if (!in_array($role, ['student', 'teacher'], true)) {
    echo "Usage: php backend/scripts/create_user.php <student|teacher> <first_name> <last_name> <email> <password> [verified:1|0]\n";
    exit(1);
}

if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    echo "All fields are required and email must be valid.\n";
    exit(1);
}

if ($role === 'student' && !str_ends_with($email, '.com')) {
    echo "Student email must use a .com domain.\n";
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$verifiedAt = $verified ? date('Y-m-d H:i:s') : null;
$verificationHash = null;
$verificationExpiresAt = null;

if (!$verified) {
    $bundle = generate_account_verification_token_bundle();
    $verificationHash = $bundle['hash'];
    $verificationExpiresAt = $bundle['expires_at'];
}

$stmt = $conn->prepare(
    "INSERT INTO users (first_name, last_name, email, password_hash, role, email_verified_at, verification_token_hash, verification_expires_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
       first_name = VALUES(first_name),
       last_name = VALUES(last_name),
       password_hash = VALUES(password_hash),
       role = VALUES(role),
       email_verified_at = VALUES(email_verified_at),
       verification_token_hash = VALUES(verification_token_hash),
       verification_expires_at = VALUES(verification_expires_at),
       is_active = 1"
);

if (!$stmt) {
    echo "Failed to prepare statement.\n";
    exit(1);
}

$stmt->bind_param(
    'ssssssss',
    $firstName,
    $lastName,
    $email,
    $passwordHash,
    $role,
    $verifiedAt,
    $verificationHash,
    $verificationExpiresAt
);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    echo "Failed to create/update user.\n";
    exit(1);
}

echo ucfirst($role) . " account '{$email}' is ready.\n";

