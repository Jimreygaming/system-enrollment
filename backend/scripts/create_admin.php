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

ensure_auth_schema($conn);

$username = trim((string)($argv[1] ?? ''));
$password = (string)($argv[2] ?? '');

if ($username === '' || $password === '') {
    echo "Usage: php backend/scripts/create_admin.php <username> <password>\n";
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "INSERT INTO admins (username, password_hash)
     VALUES (?, ?)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)"
);

if (!$stmt) {
    echo "Failed to prepare statement.\n";
    exit(1);
}

$stmt->bind_param('ss', $username, $hash);
$ok = $stmt->execute();
$stmt->close();

if (!$ok) {
    echo "Failed to create/update admin user.\n";
    exit(1);
}

echo "Admin user '{$username}' is ready.\n";
