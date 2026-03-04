<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';

require_admin();
require_csrf_token();

$username = $_SESSION['admin_username'] ?? null;

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();
audit_log('admin_logout', ['username' => $username]);
success_response([], 'Logged out');

