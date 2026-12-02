<?php
declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($uriPath, '/api/')) {
    require dirname(__DIR__) . '/routes/api.php';
    exit;
}

$file = __DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $uriPath), DIRECTORY_SEPARATOR);
if ($uriPath !== '/' && is_file($file)) {
    return false;
}
if ($uriPath === '/' || $uriPath === '/staff') {
    readfile(__DIR__ . ($uriPath === '/staff' ? '/staff.html' : '/index.html'));
    exit;
}
http_response_code(404);
echo 'Not found';
