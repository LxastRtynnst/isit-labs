<?php
// tests/api-tests.php — автотесты API для системы «Спортивные площадки»

declare(strict_types=1);

$baseUrl = $argv[1] ?? 'http://localhost:8000';
$passed = 0;
$failed = 0;

function call(string $method, string $path, array $body = null, ?string $token = null): array {
    global $baseUrl;
    $url = $baseUrl . $path;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    $headers = ['Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $httpCode, 'body' => json_decode($response, true) ?: []];
}

function check(string $name, bool $condition, string $extra = '') {
    global $passed, $failed;
    if ($condition) {
        echo "  PASS  $name\n";
        $passed++;
    } else {
        echo "  FAIL  $name $extra\n";
        $failed++;
    }
}

echo "1. Вход в систему\n";
$r = call('POST', '/api/auth/login', ['email' => 'anna@example.com', 'password' => '123456']);
check('вход с верными данными → 200', $r['code'] === 200, "получен код {$r['code']}");
$token = $r['body']['token'] ?? '';
check('в ответе есть токен из 64 символов', strlen($token) === 64);
check('в ответе НЕТ хеша пароля', !isset($r['body']['user']['password_hash']));

$r = call('POST', '/api/auth/login', ['email' => 'anna@example.com', 'password' => 'wrong']);
check('вход с неверным паролем → 401', $r['code'] === 401);

echo "2. Защита адресов API\n";
$r = call('GET', '/api/bookings');
check('GET /api/bookings без токена → 401', $r['code'] === 401);

$r = call('GET', '/api/bookings', null, $token);
check('GET /api/bookings с токеном → 200', $r['code'] === 200);

$r = call('GET', '/api/auth/me', null, $token);
check('GET /api/auth/me → 200', $r['code'] === 200);

echo "3. Роли и права\n";
$r = call('POST', '/api/auth/login', ['email' => 'ivan@example.com', 'password' => '123456']);
$userToken = $r['body']['token'] ?? '';

$r = call('POST', '/api/bookings', ['title' => 'Тест', 'area_id' => 1, 'user_id' => 2], $userToken);
check('user создаёт бронь → 201', $r['code'] === 201);

$bookingId = $r['body']['id'] ?? 0;

$r = call('DELETE', '/api/bookings/' . $bookingId, null, $userToken);
check('user удаляет бронь → 403', $r['code'] === 403);

$r = call('DELETE', '/api/bookings/' . $bookingId, null, $token);
check('manager удаляет бронь → 204', $r['code'] === 204);

echo "4. Брони: полный цикл\n";
$r = call('POST', '/api/bookings', ['title' => 'Новая бронь', 'area_id' => 1, 'user_id' => 1, 'priority' => 'high', 'due_date' => '2026-12-15'], $token);
check('создание брони → 201', $r['code'] === 201);
$newId = $r['body']['id'] ?? 0;
check('статус по умолчанию — new', $r['body']['status'] === 'new');

$r = call('PATCH', '/api/bookings/' . $newId, ['status' => 'confirmed'], $token);
check('PATCH: подтвердить бронь → 200', $r['code'] === 200);
check('изменился статус', $r['body']['status'] === 'confirmed');

$r = call('DELETE', '/api/bookings/' . $newId, null, $token);
check('удаление брони → 204', $r['code'] === 204);
$r = call('GET', '/api/bookings/' . $newId, null, $token);
check('GET удалённой брони → 404', $r['code'] === 404);

echo "5. Площадки\n";
$r = call('GET', '/api/areas', null, $token);
check('GET /api/areas → 200', $r['code'] === 200);

echo "6. Завершение сессии\n";
$r = call('POST', '/api/auth/logout', null, $token);
check('POST /api/auth/logout → 204', $r['code'] === 204);

$r = call('GET', '/api/bookings', null, $token);
check('после выхода токен не работает → 401', $r['code'] === 401);

echo "\nИтого: $passed прошло, $failed не прошло\n";