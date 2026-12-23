<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

function api(string $method, string $path, ?string $token = null, ?array $payload = null, array $extra = []): array
{
    $headers = ['Content-Type: application/json', ...$extra];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init((getenv('TEST_URL') ?: 'http://127.0.0.1:8000') . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
    ]);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        throw new RuntimeException(curl_error($ch));
    }
    $end = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $response = ['status' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'headers' => [], 'raw' => substr($raw, $end)];
    foreach (explode("\r\n", substr($raw, 0, $end)) as $line) {
        if (str_contains($line, ':')) {
            [$key, $value] = explode(':', $line, 2);
            $response['headers'][strtolower($key)] = trim($value);
        }
    }
    $response['body'] = json_decode($response['raw'], true);
    return $response;
}

function loginAs(string $name): string
{
    $response = api('POST', '/api/auth/login', null, ['email' => "$name@example.com", 'password' => '123456']);
    expect('Вход ' . $name, $response['status'] === 200 && is_string($response['body']['token'] ?? null));
    return $response['body']['token'];
}

function expect(string $name, bool $result): void
{
    if (!$result) {
        fwrite(STDERR, "FAIL $name\n");
        exit(1);
    }
    echo "PASS $name\n";
}

function worker(string $mode = '--until-empty'): void
{
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/bin/worker.php') . ' ' . escapeshellarg($mode), $code);
    expect('Воркер завершился успешно', $code === 0);
}
