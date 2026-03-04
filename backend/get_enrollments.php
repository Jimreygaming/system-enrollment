<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['GET', 'OPTIONS'], true);

require_once __DIR__ . '/http.php';
require_method('GET');

require_once __DIR__ . '/auth.php';
require_role('admin', 'teacher');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/audit.php';

ensure_enrollments_schema($conn);

$page = query_int('page', 1, 1, 10000);
$pageSize = query_int('page_size', 100, 1, 200);
$offset = ($page - 1) * $pageSize;

$query = query_string('query', '');
$status = strtolower(query_string('status', 'all'));
$sortBy = strtolower(query_string('sort_by', 'created_at'));
$sortDir = strtolower(query_string('sort_dir', 'desc'));

$allowedSortFields = ['created_at', 'first_name', 'last_name', 'email', 'strand', 'status', 'reference_code', 'reviewed_at'];
if (!in_array($sortBy, $allowedSortFields, true)) {
    $sortBy = 'created_at';
}

$sortDirection = $sortDir === 'asc' ? 'ASC' : 'DESC';
$where = [];
$types = '';
$params = [];

if ($status !== '' && $status !== 'all') {
    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
        error_response('Invalid status filter', 400);
    }
    $where[] = 'status = ?';
    $types .= 's';
    $params[] = $status;
}

if ($query !== '') {
    $like = '%' . $query . '%';
    $where[] = '(reference_code LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR strand LIKE ? OR status LIKE ? OR review_note LIKE ?)';
    $types .= 'sssssss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$countSql = "SELECT COUNT(*) AS total FROM enrollments {$whereSql}";
$countStmt = $conn->prepare($countSql);
if (!$countStmt) {
    error_response('Database error', 500);
}
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$countRes = $countStmt->get_result();
$total = (int)(($countRes ? $countRes->fetch_assoc() : null)['total'] ?? 0);
$countStmt->close();

$sql = "SELECT id, reference_code, first_name, last_name, email, strand, photo, status, review_note, reviewed_at, email_verified_at, created_at, updated_at
        FROM enrollments
        {$whereSql}
        ORDER BY {$sortBy} {$sortDirection}
        LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_response('Database error', 500);
}

$stmtTypes = $types . 'ii';
$stmtParams = array_merge($params, [$pageSize, $offset]);
$stmt->bind_param($stmtTypes, ...$stmtParams);
$stmt->execute();
$result = $stmt->get_result();

$rows = [];
while ($row = $result->fetch_assoc()) {
    $row['email_verified'] = !empty($row['email_verified_at']);
    $rows[] = $row;
}
$stmt->close();

$summaryRes = $conn->query(
    "SELECT
       COUNT(*) AS total,
       SUM(status = 'pending') AS pending,
       SUM(status = 'approved') AS approved,
       SUM(status = 'rejected') AS rejected,
       SUM(email_verified_at IS NOT NULL) AS verified,
       SUM(email_verified_at IS NULL) AS unverified
     FROM enrollments"
);
$summary = $summaryRes ? $summaryRes->fetch_assoc() : ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'verified' => 0, 'unverified' => 0];

audit_log('admin_view_enrollments', [
    'page' => $page,
    'page_size' => $pageSize,
    'status' => $status,
    'query' => $query !== '' ? '[provided]' : '',
]);

success_response([
    'rows' => $rows,
    'pagination' => [
        'page' => $page,
        'page_size' => $pageSize,
        'total' => $total,
        'total_pages' => (int)max(1, ceil($total / $pageSize)),
    ],
    'summary' => [
        'total' => (int)($summary['total'] ?? 0),
        'pending' => (int)($summary['pending'] ?? 0),
        'approved' => (int)($summary['approved'] ?? 0),
        'rejected' => (int)($summary['rejected'] ?? 0),
        'verified' => (int)($summary['verified'] ?? 0),
        'unverified' => (int)($summary['unverified'] ?? 0),
    ],
]);
