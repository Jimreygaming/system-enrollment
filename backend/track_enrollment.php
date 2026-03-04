<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], false);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/enrollment_events.php';
ensure_enrollments_schema($conn);

$limit = (int)(getenv('TRACK_RATE_LIMIT') ?: 40);
$window = (int)(getenv('TRACK_RATE_WINDOW') ?: 3600);
enforce_rate_limit('track:' . get_client_ip(), max(1, $limit), max(60, $window), 'Too many tracking requests');

$payload = get_json_input();
$email = strtolower(trim((string)($payload['email'] ?? '')));
$lastName = trim((string)($payload['last_name'] ?? ''));
$referenceCode = strtoupper(trim((string)($payload['reference_code'] ?? '')));

if ($referenceCode === '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || $lastName === '')) {
    error_response('Provide reference code or email + last name', 400);
}

if ($referenceCode !== '') {
    $stmt = $conn->prepare(
        "SELECT id, reference_code, first_name, last_name, email, strand, status, review_note, reviewed_at, created_at, updated_at, email_verified_at
         FROM enrollments
         WHERE reference_code = ?
         LIMIT 1"
    );
} else {
    $stmt = $conn->prepare(
        "SELECT id, reference_code, first_name, last_name, email, strand, status, review_note, reviewed_at, created_at, updated_at, email_verified_at
         FROM enrollments
         WHERE email = ?
         ORDER BY created_at DESC
         LIMIT 1"
    );
}
if (!$stmt) {
    error_response('Database error', 500);
}

if ($referenceCode !== '') {
    $stmt->bind_param('s', $referenceCode);
} else {
    $stmt->bind_param('s', $email);
}
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    success_response(
        [
            'found' => false,
        ],
        'No enrollment found'
    );
}

if ($referenceCode === '' && strcasecmp((string)$row['last_name'], $lastName) !== 0) {
    success_response(
        [
            'found' => false,
        ],
        'No enrollment found'
    );
}

$events = get_enrollment_events($conn, (int)$row['id']);

success_response(
    [
        'found' => true,
        'id' => (int)$row['id'],
        'reference_code' => (string)$row['reference_code'],
        'first_name' => (string)$row['first_name'],
        'last_name' => (string)$row['last_name'],
        'email' => (string)$row['email'],
        'strand' => (string)$row['strand'],
        'status' => (string)$row['status'],
        'review_note' => $row['review_note'] !== null ? (string)$row['review_note'] : null,
        'reviewed_at' => $row['reviewed_at'] !== null ? (string)$row['reviewed_at'] : null,
        'email_verified' => !empty($row['email_verified_at']),
        'email_verified_at' => $row['email_verified_at'] ? (string)$row['email_verified_at'] : null,
        'created_at' => (string)$row['created_at'],
        'updated_at' => (string)$row['updated_at'],
        'events' => $events,
    ],
    'Enrollment found'
);
