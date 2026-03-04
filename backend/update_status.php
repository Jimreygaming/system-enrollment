<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['POST', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('POST');

require_once __DIR__ . '/auth.php';
require_admin();
require_csrf_token();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/mail_helper.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/enrollment_events.php';

ensure_enrollments_schema($conn);

$limit = (int)(getenv('STATUS_RATE_LIMIT') ?: 120);
$window = (int)(getenv('STATUS_RATE_WINDOW') ?: 3600);
enforce_rate_limit('status_update:' . (string)(current_admin_id() ?? 0), max(1, $limit), max(60, $window), 'Too many status updates');

$data = get_json_input();
$id = (int)($data['id'] ?? 0);
$status = strtolower(trim((string)($data['status'] ?? '')));
$note = trim((string)($data['note'] ?? ''));
$allowedStatuses = ['approved', 'rejected', 'pending'];

if ($id <= 0 || !in_array($status, $allowedStatuses, true)) {
    error_response('Invalid request', 400);
}
if ($status === 'rejected' && mb_strlen($note) < 8) {
    error_response('Please provide a clear rejection reason (at least 8 characters)', 400);
}
if (mb_strlen($note) > 1000) {
    $note = mb_substr($note, 0, 1000);
}

$conn->begin_transaction();

try {
    $q = $conn->prepare('SELECT email, first_name, status, email_verified_at FROM enrollments WHERE id = ? LIMIT 1 FOR UPDATE');
    if (!$q) {
        throw new RuntimeException('Failed to prepare lookup statement');
    }

    $q->bind_param('i', $id);
    $q->execute();
    $res = $q->get_result();
    $user = $res ? $res->fetch_assoc() : null;
    $q->close();

    if (!$user) {
        $conn->rollback();
        error_response('Enrollment not found', 404);
    }

    $previousStatus = strtolower((string)($user['status'] ?? 'pending'));
    $emailVerified = !empty($user['email_verified_at']);

    if ($status === 'approved' && !$emailVerified) {
        $conn->rollback();
        error_response('Cannot approve enrollment until email is verified', 409);
    }
    if ($previousStatus === $status) {
        if ($note !== '') {
            $noteStmt = $conn->prepare('UPDATE enrollments SET review_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?');
            if ($noteStmt) {
                $reviewedBy = current_admin_id();
                $noteStmt->bind_param('sii', $note, $reviewedBy, $id);
                $noteStmt->execute();
                $noteStmt->close();
            }
        }
        $conn->commit();
        success_response(
            [
                'id' => $id,
                'status' => $status,
                'note' => $note,
                'email_sent' => false,
            ],
            'Status unchanged'
        );
    }

    $stmt = $conn->prepare('UPDATE enrollments SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?');
    if (!$stmt) {
        throw new RuntimeException('Failed to prepare update statement');
    }

    $reviewedBy = current_admin_id();
    $stmt->bind_param('ssii', $status, $note, $reviewedBy, $id);
    if (!$stmt->execute()) {
        throw new RuntimeException('Failed to update status');
    }
    $stmt->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log('Status update failed: ' . $e->getMessage());
    error_response('Database error', 500);
}

$emailSent = send_status_email((string)$user['email'], (string)$user['first_name'], $status, $note !== '' ? $note : null);

$statusLabel = match ($status) {
    'approved' => 'Enrollment approved',
    'rejected' => 'Enrollment rejected',
    default => 'Enrollment returned to pending',
};
record_enrollment_event(
    $conn,
    $id,
    'status_changed',
    $statusLabel,
    $note !== '' ? $note : null,
    'admin',
    current_admin_id()
);

audit_log('enrollment_status_updated', [
    'enrollment_id' => $id,
    'from' => $previousStatus,
    'to' => $status,
    'note' => $note !== '' ? $note : null,
    'email_verified' => !empty($user['email_verified_at']),
    'email_sent' => $emailSent,
]);

success_response(
    [
        'id' => $id,
        'status' => $status,
        'note' => $note,
        'email_sent' => $emailSent,
    ],
    'Status updated'
);
