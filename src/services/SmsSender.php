<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/env.php';

function sendSandboxSms(string $phone, string $message): bool
{
    $url = appEnv('SMS_SANDBOX_URL', 'http://127.0.0.1:3100/messages');
    $payload = json_encode(['to' => $phone, 'message' => $message], JSON_THROW_ON_ERROR);
    $headers = "Content-Type: application/json\r\n";
    $token = appEnv('SMS_SANDBOX_TOKEN');
    if ($token !== '') {
        $headers .= "Authorization: Bearer {$token}\r\n";
    }

    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => $headers,
        'content' => $payload,
        'timeout' => 3,
        'ignore_errors' => true,
    ]]);
    $response = @file_get_contents($url, false, $context);
    if ($response === false) {
        error_log('SMS sandbox request failed: service unavailable.');
        return false;
    }

    $statusLine = $http_response_header[0] ?? '';
    if (!preg_match('/\s2\d\d\s/', $statusLine)) {
        error_log('SMS sandbox returned a non-success status: ' . $statusLine);
        return false;
    }
    return true;
}
