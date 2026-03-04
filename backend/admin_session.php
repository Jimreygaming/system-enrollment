<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['GET', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('GET');

require_once __DIR__ . '/auth.php';

if (empty($_SESSION['admin']) || $_SESSION['admin'] !== true) {
    error_response('Unauthorized', 401);
}

success_response(
    [
        'admin' => [
            'id' => $_SESSION['admin_id'] ?? null,
            'username' => $_SESSION['admin_username'] ?? null,
        ],
        'csrf_token' => ensure_csrf_token(),
    ],
    'Session active'
);

