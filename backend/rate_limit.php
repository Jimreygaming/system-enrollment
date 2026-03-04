<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';

function ensure_rate_limit_store(): string
{
    $dir = __DIR__ . '/storage';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $path = $dir . '/rate_limits.json';
    if (!file_exists($path)) {
        file_put_contents($path, '{}');
    }

    return $path;
}

/**
 * Returns ['allowed' => bool, 'remaining' => int, 'retry_after' => int].
 */
function consume_rate_limit(string $bucket, int $limit, int $windowSeconds): array
{
    $storePath = ensure_rate_limit_store();
    $fp = fopen($storePath, 'c+');

    if ($fp === false) {
        return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
    }

    $now = time();
    $data = [];

    try {
        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
        }

        rewind($fp);
        $raw = stream_get_contents($fp);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        foreach ($data as $key => $entry) {
            $resetAt = (int)($entry['reset_at'] ?? 0);
            if ($resetAt <= $now) {
                unset($data[$key]);
            }
        }

        $entry = $data[$bucket] ?? [
            'count' => 0,
            'reset_at' => $now + $windowSeconds,
        ];

        if ((int)$entry['reset_at'] <= $now) {
            $entry = [
                'count' => 0,
                'reset_at' => $now + $windowSeconds,
            ];
        }

        $entry['count'] = (int)$entry['count'] + 1;
        $data[$bucket] = $entry;

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    } finally {
        fclose($fp);
    }

    $allowed = (int)$entry['count'] <= $limit;
    $remaining = max(0, $limit - (int)$entry['count']);
    $retryAfter = max(0, (int)$entry['reset_at'] - $now);

    return [
        'allowed' => $allowed,
        'remaining' => $remaining,
        'retry_after' => $retryAfter,
    ];
}

function enforce_rate_limit(string $bucket, int $limit, int $windowSeconds, string $message = 'Too many requests'): void
{
    $result = consume_rate_limit($bucket, $limit, $windowSeconds);
    if ($result['allowed']) {
        return;
    }

    if (!headers_sent()) {
        header('Retry-After: ' . $result['retry_after']);
    }
    error_response($message, 429, ['retry_after' => $result['retry_after']]);
}

