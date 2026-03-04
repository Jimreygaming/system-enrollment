<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';

ensure_auth_schema($conn);

$input = get_json_input();
$role = strtolower(trim((string)($input['role'] ?? '')));
$identifier = trim((string)($input['identifier'] ?? ''));
$password = (string)($input['password'] ?? '');

if ($role === '' || $identifier === '' || $password === '') {
    error_response('Missing credentials', 400);
}

if (!in_array($role, ['student', 'teacher', 'admin'], true)) {
    error_response('Invalid role', 400);
}

$ip = get_client_ip();
$limit = (int)(getenv('LOGIN_RATE_LIMIT') ?: 8);
$window = (int)(getenv('LOGIN_RATE_WINDOW') ?: 900);
enforce_rate_limit("login:{$ip}:{$role}:{$identifier}", max(1, $limit), max(60, $window), 'Too many login attempts');

if ($role === 'admin') {
    $stmt = $conn->prepare('SELECT id, username, password_hash FROM admins WHERE username = ? LIMIT 1');
    if (!$stmt) {
        error_response('Database error', 500);
    }

    $stmt->bind_param('s', $identifier);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    $isValid = false;
    if ($row) {
        $storedHash = (string)$row['password_hash'];
        $isValid = password_verify($password, $storedHash) || hash_equals($storedHash, $password);
    }

    if ($row && $isValid) {
        if (!password_get_info((string)$row['password_hash'])['algo']) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upgrade = $conn->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
            if ($upgrade) {
                $adminId = (int)$row['id'];
                $upgrade->bind_param('si', $newHash, $adminId);
                $upgrade->execute();
                $upgrade->close();
            }
        }

        session_regenerate_id(true);
        login_as_admin((int)$row['id'], (string)$row['username']);

        audit_log('admin_login_success', ['username' => (string)$row['username'], 'ip' => $ip]);
        success_response(
            [
                'csrf_token' => ensure_csrf_token(),
                'user' => [
                    'id' => (int)$row['id'],
                    'role' => 'admin',
                    'username' => (string)$row['username'],
                ],
            ],
            'Login successful'
        );
    }

    audit_log('admin_login_failed', ['username' => $identifier, 'ip' => $ip]);
    error_response('Invalid credentials', 401);
}

if (!filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
    error_response('Email is required for this role', 400);
}

$email = strtolower($identifier);
$stmt = $conn->prepare(
    'SELECT id, first_name, last_name, email, password_hash, role, email_verified_at, is_active
     FROM users
     WHERE email = ? AND role = ?
     LIMIT 1'
);
if (!$stmt) {
    error_response('Database error', 500);
}
$stmt->bind_param('ss', $email, $role);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

$isValid = false;
if ($row) {
    $storedHash = (string)$row['password_hash'];
    $isValid = password_verify($password, $storedHash) || hash_equals($storedHash, $password);
}

if (!$row || !$isValid) {
    audit_log('user_login_failed', ['email' => $email, 'role' => $role, 'ip' => $ip]);
    error_response('Invalid credentials', 401);
}

if ((int)($row['is_active'] ?? 0) !== 1) {
    error_response('Account is inactive', 403);
}

if (empty($row['email_verified_at'])) {
    error_response('Please verify your email before login', 403, [
        'needs_verification' => true,
        'email' => (string)$row['email'],
        'role' => (string)$row['role'],
    ]);
}

if (!password_get_info((string)$row['password_hash'])['algo']) {
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    $upgrade = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    if ($upgrade) {
        $userId = (int)$row['id'];
        $upgrade->bind_param('si', $newHash, $userId);
        $upgrade->execute();
        $upgrade->close();
    }
}

session_regenerate_id(true);
login_as_user($row);

audit_log('user_login_success', [
    'user_id' => (int)$row['id'],
    'email' => (string)$row['email'],
    'role' => (string)$row['role'],
    'ip' => $ip,
]);

success_response(
    [
        'csrf_token' => ensure_csrf_token(),
        'user' => [
            'id' => (int)$row['id'],
            'role' => (string)$row['role'],
            'email' => (string)$row['email'],
            'first_name' => (string)$row['first_name'],
            'last_name' => (string)$row['last_name'],
            'email_verified' => true,
        ],
    ],
    'Login successful'
);

