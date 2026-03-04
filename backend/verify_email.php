<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['GET', 'OPTIONS'], false);

require_once __DIR__ . '/http.php';
require_method('GET');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/enrollment_events.php';
ensure_enrollments_schema($conn);

$token = query_string('token', '');
if ($token === '') {
    error_response('Missing verification token', 400);
}

$tokenHash = hash('sha256', $token);
$stmt = $conn->prepare(
    "SELECT id, first_name, email, email_verified_at, verification_expires_at
     FROM enrollments
     WHERE verification_token_hash = ?
     LIMIT 1"
);
if (!$stmt) {
    error_response('Database error', 500);
}

$stmt->bind_param('s', $tokenHash);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    error_response('Invalid verification token', 404);
}

if (!empty($row['email_verified_at'])) {
    record_enrollment_event(
        $conn,
        (int)$row['id'],
        'email_verified',
        'Enrollment email verified',
        null,
        'student',
        null
    );
    success_response(
        [
            'email' => (string)$row['email'],
            'already_verified' => true,
            'verified_at' => (string)$row['email_verified_at'],
        ],
        'Email already verified'
    );
}

$expiresAt = strtotime((string)$row['verification_expires_at']);
if ($expiresAt !== false && $expiresAt < time()) {
    error_response('Verification link has expired', 410);
}

$update = $conn->prepare(
    "UPDATE enrollments
     SET email_verified_at = NOW(),
         verification_expires_at = NULL
     WHERE id = ?"
);
if (!$update) {
    error_response('Database error', 500);
}
$id = (int)$row['id'];
$update->bind_param('i', $id);
$update->execute();
$update->close();

audit_log('enrollment_email_verified', [
    'enrollment_id' => $id,
    'email' => (string)$row['email'],
]);

record_enrollment_event(
    $conn,
    $id,
    'email_verified',
    'Enrollment email verified',
    null,
    'student',
    null
);

success_response(
    [
        'enrollment_id' => $id,
        'email' => (string)$row['email'],
        'verified_at' => date('c'),
    ],
    'Email verified successfully'
);
