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
ensure_enrollments_schema($conn);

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
$summary = $summaryRes ? $summaryRes->fetch_assoc() : [];

$strandRes = $conn->query(
    "SELECT strand, COUNT(*) AS total
     FROM enrollments
     WHERE strand IS NOT NULL AND strand <> ''
     GROUP BY strand
     ORDER BY total DESC"
);
$byStrand = [];
if ($strandRes instanceof mysqli_result) {
    while ($row = $strandRes->fetch_assoc()) {
        $byStrand[] = [
            'strand' => (string)$row['strand'],
            'total' => (int)$row['total'],
        ];
    }
}

$trendRes = $conn->query(
    "SELECT DATE(created_at) AS day, COUNT(*) AS total
     FROM enrollments
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
     GROUP BY DATE(created_at)
     ORDER BY day ASC"
);
$trend = [];
if ($trendRes instanceof mysqli_result) {
    while ($row = $trendRes->fetch_assoc()) {
        $trend[] = [
            'day' => (string)$row['day'],
            'total' => (int)$row['total'],
        ];
    }
}

success_response([
    'summary' => [
        'total' => (int)($summary['total'] ?? 0),
        'pending' => (int)($summary['pending'] ?? 0),
        'approved' => (int)($summary['approved'] ?? 0),
        'rejected' => (int)($summary['rejected'] ?? 0),
        'verified' => (int)($summary['verified'] ?? 0),
        'unverified' => (int)($summary['unverified'] ?? 0),
    ],
    'by_strand' => $byStrand,
    'daily_trend' => $trend,
]);
