<?php
declare(strict_types=1);
require __DIR__ . '/support.php';

use App\Core\Database;
use App\Core\Events;

$manager = loginAs('anna');
$user = loginAs('ivan');
expect('Журнал закрыт для обычного пользователя', api('GET', '/api/events', $user)['status'] === 403);
$bad = api('POST', '/api/auth/login', null, ['email' => 'ivan@example.com', 'password' => 'wrong']);
expect('Неверный вход вернул 401', $bad['status'] === 401);
$created = api('POST', '/api/bookings', $user, ['title' => 'Бронь для журнала', 'area_id' => 1, 'user_id' => 2]);
expect('Создание вернуло 201', $created['status'] === 201);
$id = $created['body']['id'];
$change = api('PATCH', "/api/bookings/$id", $user, ['status' => 'confirmed']);
$rid = $change['headers']['x-request-id'] ?? '';
expect('Изменение вернуло X-Request-Id: ' . $rid, $change['status'] === 200 && preg_match('/^[a-f0-9]{16}$/D', $rid) === 1);
$log = api('GET', '/api/events?type=booking_updated&user_id=2&limit=1&sort=-time', $manager);
$row = $log['body'][0] ?? [];
expect('Фильтр вернул одно событие с тем же request_id', $log['status'] === 200 && count($log['body']) === 1 && ($row['request_id'] ?? '') === $rid);
expect('Указаны объект и новый статус', $row['entity_type'] === 'booking' && $row['entity_id'] === $id && $row['details']['new_status'] === 'confirmed');
expect('Есть X-Total-Count', (int) ($log['headers']['x-total-count'] ?? 0) >= 1);
expect('Неверная дата возвращает 422', api('GET', '/api/events?from=2026-02-31', $manager)['status'] === 422);
expect('Контрольный сбой вернул 500', api('GET', '/api/debug/error', $manager)['status'] === 500);
expect('Сбой присутствует в журнале', api('GET', '/api/events?type=server_error&limit=1', $manager)['body'][0]['type'] === 'server_error');
expect('Обнаружена запись неудачного входа', api('GET', '/api/events?type=login_failed&limit=1', $manager)['body'][0]['type'] === 'login_failed');
expect('Вложенные токены и пароль исключены', Events::clean(['Password' => 'a', 'list' => [['token' => 'b', 'area_id' => 1]]]) === ['list' => [['area_id' => 1]]]);
$totals = Database::connection()->query('SELECT sum(n) FROM (SELECT count(*) n FROM events GROUP BY category) groups')->fetchColumn();
$count = Database::connection()->query('SELECT count(*) FROM events')->fetchColumn();
expect('Сумма по категориям равна числу событий', (int) $totals === (int) $count);
expect('Записано событие удаления брони', api('DELETE', "/api/bookings/$id", $manager)['status'] === 204
    && api('GET', '/api/events?type=booking_deleted&limit=1', $manager)['body'][0]['entity_id'] === $id);
expect('Завершение сессии записано', api('POST', '/api/auth/logout', $user)['status'] === 204
    && api('GET', '/api/events?type=logout&user_id=2&limit=1', $manager)['body'][0]['type'] === 'logout');
