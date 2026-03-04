<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/auth.php';
require_role('student');
require_csrf_token();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/verification.php';
require_once __DIR__ . '/mail_helper.php';
require_once __DIR__ . '/enrollment_events.php';

ensure_auth_schema($conn);
ensure_enrollments_schema($conn);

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

function valid_strand(string $strand): bool
{
    $allowed = ['STEM', 'ABM', 'HUMSS', 'GAS', 'TVL'];
    return in_array($strand, $allowed, true);
}

function process_upload(?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        error_response('Failed to upload file', 400);
    }

    $tmp = $file['tmp_name'] ?? '';
    if (!is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
        error_response('Invalid uploaded file', 400);
    }

    $size = (int)($file['size'] ?? 0);
    $maxSize = (int)(getenv('MAX_UPLOAD_BYTES') ?: 2097152);
    if ($size <= 0 || $size > $maxSize) {
        error_response('File too large (max 2MB)', 400);
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMimes[$mime])) {
        error_response('Invalid file type', 400);
    }

    $uploadDir = __DIR__ . '/uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        error_response('Unable to prepare upload directory', 500);
    }

    $newName = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
    $destination = $uploadDir . $newName;
    if (!move_uploaded_file($tmp, $destination)) {
        error_response('Failed to store uploaded file', 500);
    }

    return $newName;
}

$ip = get_client_ip();
$limit = (int)(getenv('ENROLL_RATE_LIMIT') ?: 12);
$window = (int)(getenv('ENROLL_RATE_WINDOW') ?: 3600);
enforce_rate_limit(
    'enroll:' . (string)(current_user_id() ?? 0) . ':' . $ip,
    max(1, $limit),
    max(60, $window),
    'Too many enrollment submissions'
);

$isMultipart = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;

$firstName = '';
$lastName = '';
$email = '';
$strand = '';
$photo = null;

if ($isMultipart) {
    $firstName = normalize_text((string)($_POST['first_name'] ?? ''), 100);
    $lastName = normalize_text((string)($_POST['last_name'] ?? ''), 100);
    $strand = strtoupper(normalize_text((string)($_POST['strand'] ?? ''), 20));
    $photo = process_upload($_FILES['photo'] ?? null);
} else {
    $payload = get_json_input();
    $firstName = normalize_text((string)($payload['first_name'] ?? ''), 100);
    $lastName = normalize_text((string)($payload['last_name'] ?? ''), 100);
    $strand = strtoupper(normalize_text((string)($payload['strand'] ?? ''), 20));
}

$email = strtolower((string)(current_user_email() ?? ''));
if ($email === '') {
    error_response('Unable to resolve your account email', 401);
}

if (!current_user_email_verified()) {
    error_response('Please verify your account email before submitting enrollment', 409);
}

if ($firstName === '' || $lastName === '' || $email === '' || $strand === '') {
    error_response('Missing required fields', 400);
}

if (!valid_name($firstName) || !valid_name($lastName)) {
    error_response('Name contains invalid characters', 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    error_response('Invalid email address', 400);
}

if (!valid_strand($strand)) {
    error_response('Invalid strand', 400);
}

$dup = $conn->prepare(
    "SELECT id, status, created_at
     FROM enrollments
     WHERE email = ?
     ORDER BY created_at DESC
     LIMIT 1"
);
if (!$dup) {
    error_response('Database error', 500);
}
$dup->bind_param('s', $email);
$dup->execute();
$dupRes = $dup->get_result();
$existing = $dupRes ? $dupRes->fetch_assoc() : null;
$dup->close();

if ($existing && in_array((string)$existing['status'], ['pending', 'approved'], true)) {
    error_response(
        'An enrollment for this email already exists',
        409,
        [
            'existing' => [
                'id' => (int)$existing['id'],
                'status' => (string)$existing['status'],
                'created_at' => (string)$existing['created_at'],
            ],
        ]
    );
}

$status = 'pending';
$tokenBundle = generate_verification_token_bundle();
$verificationToken = $tokenBundle['token'];
$verificationHash = $tokenBundle['hash'];
$verificationExpiresAt = $tokenBundle['expires_at'];

$stmt = $conn->prepare(
    'INSERT INTO enrollments (first_name, last_name, email, strand, photo, status, verification_token_hash, verification_expires_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
if (!$stmt) {
    error_response('Database error', 500);
}

$stmt->bind_param('ssssssss', $firstName, $lastName, $email, $strand, $photo, $status, $verificationHash, $verificationExpiresAt);
if (!$stmt->execute()) {
    error_response('Database error', 500);
}

$enrollmentId = (int)$stmt->insert_id;
$stmt->close();

$referenceCode = 'ENR-' . date('Y') . '-' . str_pad((string)$enrollmentId, 6, '0', STR_PAD_LEFT);
$refUpdate = $conn->prepare('UPDATE enrollments SET reference_code = ? WHERE id = ?');
if ($refUpdate) {
    $refUpdate->bind_param('si', $referenceCode, $enrollmentId);
    $refUpdate->execute();
    $refUpdate->close();
}

record_enrollment_event(
    $conn,
    $enrollmentId,
    'submitted',
    'Enrollment submitted',
    null,
    'student',
    current_user_id()
);

audit_log('enrollment_created', [
    'enrollment_id' => $enrollmentId,
    'email' => $email,
    'strand' => $strand,
    'ip' => $ip,
]);

$verificationUrl = build_verification_url($verificationToken);
$ttlMinutes = verification_token_ttl_minutes();
$verificationSent = send_verification_email($email, $firstName, $verificationUrl, $ttlMinutes);

audit_log('enrollment_verification_email_sent', [
    'enrollment_id' => $enrollmentId,
    'email' => $email,
    'sent' => $verificationSent,
]);

success_response(
    [
        'enrollment_id' => $enrollmentId,
        'reference_code' => $referenceCode,
        'status' => 'pending',
        'email_verified' => false,
        'verification_required' => true,
        'verification_sent' => $verificationSent,
    ],
    'Enrollment submitted. Please verify your email.',
    201
);
