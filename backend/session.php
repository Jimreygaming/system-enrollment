<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['GET', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('GET');

require_once __DIR__ . '/auth.php';

if (!is_authenticated()) {
    success_response(
        [
            'authenticated' => false,
            'user' => null,
            'csrf_token' => null,
        ],
        'No active session'
    );
}

$role = current_user_role();
if ($role === null) {
    success_response(
        [
            'authenticated' => false,
            'user' => null,
            'csrf_token' => null,
        ],
        'No active session'
    );
}

if ($role === 'admin') {
    success_response(
        [
            'authenticated' => true,
            'user' => [
                'id' => current_user_id(),
                'role' => 'admin',
                'username' => (string)($_SESSION['user_username'] ?? ($_SESSION['admin_username'] ?? '')),
            ],
            'csrf_token' => ensure_csrf_token(),
        ],
        'Session active'
    );
}

success_response(
    [
        'authenticated' => true,
        'user' => [
            'id' => current_user_id(),
            'role' => $role,
            'email' => current_user_email(),
            'first_name' => current_user_first_name(),
            'last_name' => current_user_last_name(),
            'email_verified' => current_user_email_verified(),
        ],
        'csrf_token' => ensure_csrf_token(),
    ],
    'Session active'
);
