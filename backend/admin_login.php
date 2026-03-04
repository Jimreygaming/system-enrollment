<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/rate_limit.php';

$input = get_json_input();
$username = trim((string)($input['username'] ?? ''));
$password = (string)($input['password'] ?? '');

if ($username === '' || $password === '') {
    error_response('Missing credentials', 400);
}

$ip = get_client_ip();
$limit = (int)(getenv('LOGIN_RATE_LIMIT') ?: 8);
$window = (int)(getenv('LOGIN_RATE_WINDOW') ?: 900);
enforce_rate_limit("login:{$ip}:{$username}", max(1, $limit), max(60, $window), 'Too many login attempts');

$stmt = $conn->prepare('SELECT id, username, password_hash FROM admins WHERE username = ? LIMIT 1');
if (!$stmt) {
    error_response('Database error', 500);
}

$stmt->bind_param('s', $username);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;

$isValid = false;
if ($row) {
    $storedHash = (string)$row['password_hash'];
    $isValid = password_verify($password, $storedHash) || hash_equals($storedHash, $password);
}

if ($row && $isValid) {
    // Auto-upgrade legacy plain-text password rows to a real hash.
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
            'admin' => [
                'id' => (int)$row['id'],
                'username' => (string)$row['username'],
            ],
        ],
        'Login successful'
    );
}

audit_log('admin_login_failed', ['username' => $username, 'ip' => $ip]);
error_response('Invalid credentials', 401);
