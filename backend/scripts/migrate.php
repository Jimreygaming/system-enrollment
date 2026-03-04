<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden\n";
    exit(1);
}

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/schema.php';

echo "Running backend schema migration...\n";
ensure_auth_schema($conn);
ensure_enrollments_schema($conn);
echo "Done.\n";

$conn->close();
