<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function audit_log(string $event, array $context = []): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $entry = [
        'timestamp' => gmdate('c'),
        'event' => $event,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        'admin_id' => (isset($_SESSION) && is_array($_SESSION)) ? ($_SESSION['admin_id'] ?? null) : null,
        'context' => $context,
    ];

    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (is_string($line)) {
        file_put_contents($dir . '/audit.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
