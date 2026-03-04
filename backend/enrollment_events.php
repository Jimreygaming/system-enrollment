<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';

function record_enrollment_event(
    mysqli $conn,
    int $enrollmentId,
    string $eventType,
    string $eventLabel,
    ?string $eventNote = null,
    ?string $actorRole = null,
    ?int $actorId = null
): void {
    ensure_enrollments_schema($conn);

    $stmt = $conn->prepare(
        "INSERT INTO enrollment_events (enrollment_id, event_type, event_label, event_note, actor_role, actor_id)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        return;
    }

    $note = $eventNote !== null ? trim($eventNote) : null;
    $role = $actorRole !== null ? trim($actorRole) : null;
    $id = $actorId;

    $stmt->bind_param('issssi', $enrollmentId, $eventType, $eventLabel, $note, $role, $id);
    $stmt->execute();
    $stmt->close();
}

/**
 * @return array<int, array<string, mixed>>
 */
function get_enrollment_events(mysqli $conn, int $enrollmentId, int $limit = 30): array
{
    ensure_enrollments_schema($conn);
    $limit = max(1, min(100, $limit));

    $stmt = $conn->prepare(
        "SELECT id, event_type, event_label, event_note, actor_role, actor_id, created_at
         FROM enrollment_events
         WHERE enrollment_id = ?
         ORDER BY created_at ASC, id ASC
         LIMIT ?"
    );
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('ii', $enrollmentId, $limit);
    $stmt->execute();
    $res = $stmt->get_result();

    $events = [];
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $events[] = [
                'id' => (int)$row['id'],
                'event_type' => (string)$row['event_type'],
                'event_label' => (string)$row['event_label'],
                'event_note' => $row['event_note'] !== null ? (string)$row['event_note'] : null,
                'actor_role' => $row['actor_role'] !== null ? (string)$row['actor_role'] : null,
                'actor_id' => $row['actor_id'] !== null ? (int)$row['actor_id'] : null,
                'created_at' => (string)$row['created_at'],
            ];
        }
    }

    $stmt->close();
    return $events;
}
