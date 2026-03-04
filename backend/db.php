<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';
$database = getenv('DB_NAME') ?: 'enrollment_db';
$primaryPort = (int)(getenv('DB_PORT') ?: 3306);
$fallbackPortsRaw = trim((string)(getenv('DB_PORT_FALLBACKS') ?: ''));

$ports = [];
if ($primaryPort > 0) {
    $ports[] = $primaryPort;
}
if ($fallbackPortsRaw !== '') {
    $parts = array_map('trim', explode(',', $fallbackPortsRaw));
    foreach ($parts as $part) {
        $p = (int)$part;
        if ($p > 0 && !in_array($p, $ports, true)) {
            $ports[] = $p;
        }
    }
}
foreach ([3306, 3307] as $p) {
    if (!in_array($p, $ports, true)) {
        $ports[] = $p;
    }
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = null;
$attemptErrors = [];

foreach ($ports as $port) {
    $mysqli = mysqli_init();
    if (!$mysqli) {
        continue;
    }
    $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);

    $connected = @$mysqli->real_connect($host, $user, $password, $database, $port);
    if ($connected) {
        $conn = $mysqli;
        break;
    }

    $attemptErrors[] = "port {$port}: ({$mysqli->connect_errno}) {$mysqli->connect_error}";
    $mysqli->close();
}

if (!($conn instanceof mysqli) || $conn->connect_error) {
    error_log(
        'DB connect failed host=' . $host
        . ' db=' . $database
        . ' user=' . $user
        . ' attempts=[' . implode(' | ', $attemptErrors) . ']'
    );
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit;
}

$conn->set_charset('utf8mb4');
