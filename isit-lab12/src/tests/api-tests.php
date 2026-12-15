<?php
// tests/api-tests.php — автотесты API для системы «Спортивные площадки»

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Cache;

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8000';
$passed = 0;
$failed = 0;

function call(string $method, string $path, ?array $body = null, ?string $token = null, bool $bypass = false): array {
    global $baseUrl;
    $url = $baseUrl . $path;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    $headers = ['Content-Type: application/json'];
    $cache = null;
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $line) use (&$cache): int {
        if (stripos($line, 'X-Cache:') === 0) {
            $cache = trim(substr($line, strlen('X-Cache:')));
        }
        return strlen($line);
    });
    if ($bypass) {
        $headers[] = 'X-Cache-Mode: off';
    }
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
    return ['code' => $httpCode, 'body' => json_decode((string) $response, true) ?: [], 'cache' => $cache];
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

echo "6. Кеш Redis\n";
if (Cache::redis() === null) {
    fwrite(STDERR, "Для тестов кеша запустите Redis.\n");
    exit(2);
}
Cache::flushApp();
$get = fn(string $path, bool $bypass = false) => call('GET', $path, null, $token, $bypass);
$catalog = '/api/areas';
$list = '/api/bookings?sort=-id&limit=1';
$secondPage = '/api/bookings?sort=-id&limit=1&offset=1';
$report = '/api/reports/bookings';

$first = $get($catalog);
$again = $get($catalog);
check('Первый GET площадок: 200 + MISS', $first['code'] === 200 && $first['cache'] === 'MISS');
check('Повторный GET площадок: HIT, данные те же', $again['cache'] === 'HIT' && $again['body'] === $first['body']);
$ttl = Cache::redis()->ttl('areas:all');
check('TTL справочника: 0 < TTL ≤ 300 с', $ttl > 0 && $ttl <= 300);
Cache::set('tests:expires', ['ok' => true], 1);
sleep(2);
check('Ключ с TTL исчезает автоматически', Cache::get('tests:expires') === null);

$firstPage = $get($list);
$page = $get($secondPage);
check('Разные offset: MISS и разные результаты',
    $firstPage['cache'] === 'MISS' && $page['cache'] === 'MISS'
    && count($page['body']) === 1 && $page['body'] !== $firstPage['body']);
check('Повтор первой страницы: HIT', $get($list)['cache'] === 'HIT');
$plain = $get($list, true);
check('Обход: BYPASS, данные сохранены, прогретый ключ остался',
    $plain['cache'] === 'BYPASS' && $plain['body'] === $firstPage['body'] && $get($list)['cache'] === 'HIT');

$initialReport = $get($report);
check('Сводка: MISS, затем HIT', $initialReport['cache'] === 'MISS' && $get($report)['cache'] === 'HIT');

$created = call('POST', '/api/bookings', ['title' => 'Проверка кеша', 'area_id' => 1, 'user_id' => 1], $token);
$id = $created['body']['id'] ?? 0;
$item = "/api/bookings/$id";
$afterPost = $get($list);
$afterPostReport = $get($report);
check('После POST список обновился: MISS, новая бронь первая',
    $created['code'] === 201 && $afterPost['cache'] === 'MISS' && ($afterPost['body'][0]['id'] ?? null) === $id);
check('После POST сводка обновилась: MISS и total + 1',
    $afterPostReport['cache'] === 'MISS' && ($afterPostReport['body'][0]['total'] ?? 0) === (int) ($initialReport['body'][0]['total'] ?? 0) + 1);
check('Карточка брони: MISS, затем HIT', $get($item)['cache'] === 'MISS' && $get($item)['cache'] === 'HIT');

$patched = call('PATCH', $item, ['status' => 'confirmed'], $token, true);
$afterPatch = $get($item);
check('После PATCH с X-Cache-Mode: off карточка обновилась: MISS и confirmed',
    $patched['code'] === 200 && $afterPatch['cache'] === 'MISS' && ($afterPatch['body']['status'] ?? null) === 'confirmed');
check('После PATCH список обновился',
    $get($list)['cache'] === 'MISS' && ($get($list)['body'][0]['status'] ?? null) === 'confirmed');

$removed = call('DELETE', $item, null, $token);
$afterDelete = $get($item);
$restored = $get($list);
check('После DELETE карточка даёт 404, список снова исходный',
    $removed['code'] === 204 && $afterDelete['code'] === 404 && $afterDelete['cache'] === 'MISS'
    && $restored['cache'] === 'MISS' && $restored['body'] === $firstPage['body']);

$get($report);
$area = call('POST', $catalog, ['name' => 'Площадка проверки кеша'], $token);
$areaId = $area['body']['id'] ?? 0;
$areaPath = "$catalog/$areaId";
check('После POST площадки: MISS справочника и сводки',
    $area['code'] === 201 && $get($catalog)['cache'] === 'MISS' && $get($report)['cache'] === 'MISS');
call('PATCH', $areaPath, ['name' => 'Обновлённая площадка'], $token);
$renamed = $get($report);
check('После PATCH площадки сводка содержит новое имя',
    $renamed['cache'] === 'MISS' && end($renamed['body'])['name'] === 'Обновлённая площадка');
call('DELETE', $areaPath, null, $token);
$original = $get($catalog);
check('После DELETE площадки справочник исходный',
    $original['cache'] === 'MISS' && $original['body'] === $first['body']);

echo "7. Завершение сессии\n";
$r = call('POST', '/api/auth/logout', null, $token);
check('POST /api/auth/logout → 204', $r['code'] === 204);

$r = call('GET', '/api/bookings', null, $token);
check('после выхода токен не работает → 401', $r['code'] === 401);

echo "\nИтого: $passed прошло, $failed не прошло\n";
exit($failed === 0 ? 0 : 1);
