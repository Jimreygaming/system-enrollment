<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$password = $argv[1] ?? '';

if ($password === '') {
    fwrite(STDERR, "Usage: php hash.php <password>\n");
    exit(1);
}

echo password_hash($password, PASSWORD_DEFAULT) . PHP_EOL;

