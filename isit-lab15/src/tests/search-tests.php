<?php
declare(strict_types=1);
require __DIR__ . '/support.php';

$manager = loginAs('anna');
$q = fn(string $word, string $filter = '') => api('GET', '/api/search?q=' . rawurlencode($word) . $filter, $manager);
$one = $q('тренировки');
expect('Русская словоформа вернула результаты OpenSearch', $one['status'] === 200 && $one['headers']['x-search-engine'] === 'opensearch' && $one['body']['total'] >= 1);
expect('Название подсвечено', str_contains($one['body']['results'][0]['highlight']['title'] ?? '', '<mark>'));
expect('Поиск с опечаткой находит совпадение', $q('трненировка')['body']['total'] >= 1);
expect('Фильтр по другой площадке исключает тренировку', $q('тренировка', '&area_id=1')['body']['total'] === 0);
expect('Фильтр по статусу работает', $q('тренировка', '&status=new')['body']['total'] >= 1 && $q('тренировка', '&status=cancelled')['body']['total'] === 0);
expect('Для пустой выдачи указано сообщение', is_string($q('квантотермокалибрация')['body']['message']));
expect('Пустой запрос отклонён', api('GET', '/api/search', $manager)['status'] === 422);

$created = api('POST', '/api/bookings', $manager, ['title' => 'Прыжки на батуте', 'area_id' => 1, 'user_id' => 1]);
expect('Бронь создана', $created['status'] === 201);
$id = $created['body']['id'];
expect('При остановленном воркере индекс отстаёт', $q('батуте')['body']['total'] === 0);
worker();
expect('Воркер добавил документ', in_array($id, array_column($q('батуте')['body']['results'], 'id'), true));
expect('Бронь изменена', api('PATCH', "/api/bookings/$id", $manager, ['title' => 'Соревнования по бегу'])['status'] === 200);
worker();
expect('После обновления исчезло старое название', $q('батуте')['body']['total'] === 0);
expect('Новое название доступно через поиск', in_array($id, array_column($q('соревнования')['body']['results'], 'id'), true));
expect('Бронь удалена', api('DELETE', "/api/bookings/$id", $manager)['status'] === 204);
worker();
expect('Воркер удалил документ из индекса', $q('соревнования')['body']['total'] === 0);
expect('Поисковые запросы записаны в журнал', api('GET', '/api/events?type=search&limit=1', $manager)['body'][0]['type'] === 'search');
