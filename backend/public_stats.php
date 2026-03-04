<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
handle_cors(['GET', 'OPTIONS'], false);

require_once __DIR__ . '/http.php';
require_method('GET');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
ensure_enrollments_schema($conn);

$summaryRes = $conn->query(
    "SELECT
      COUNT(*) AS total,
      SUM(status = 'pending') AS pending,
      SUM(status = 'approved') AS approved,
      SUM(email_verified_at IS NOT NULL) AS verified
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

success_response([
    'summary' => [
        'total' => (int)($summary['total'] ?? 0),
        'pending' => (int)($summary['pending'] ?? 0),
        'approved' => (int)($summary['approved'] ?? 0),
        'verified' => (int)($summary['verified'] ?? 0),
    ],
    'by_strand' => $byStrand,
]);
