<?php
declare(strict_types=1);
require __DIR__ . '/support.php';

use App\Core\ClickHouse;
use App\Core\Database;
use App\Jobs\EventsExportJob;

$pdo = Database::connection();
expect('ClickHouse отвечает на SELECT 1+1', (int) ClickHouse::query('SELECT 1+1 AS n')[0]['n'] === 2);
$manager = loginAs('anna');
$request = api('GET', '/api/search?q=' . rawurlencode('теннис'), $manager);
expect('Поисковый запрос выполнен', $request['status'] === 200);
$id = $request['headers']['x-request-id'];
worker();
$found = ClickHouse::query('SELECT count() AS n FROM events WHERE request_id = {request:String}', ['request' => $id]);
expect('Первичное событие перенесено воркером по X-Request-Id', (int) $found[0]['n'] === 1);
expect('Повторная выгрузка не создаёт дубликатов', EventsExportJob::exportAll() === 0);
$pg = $pdo->query('SELECT type, count(*) AS total FROM events GROUP BY type ORDER BY type')->fetchAll();
$ch = ClickHouse::query('SELECT type, count() AS total FROM events GROUP BY type ORDER BY type');
expect('Группировки PostgreSQL и ClickHouse совпадают', $pg === $ch);
$downloaded = (int) ClickHouse::query('SELECT count() AS total FROM events')[0]['total'];
$unique = (int) ClickHouse::query('SELECT uniqExact(id) AS total FROM events')[0]['total'];
expect('Каждому id соответствует одна строка ClickHouse', $downloaded > 0 && $downloaded === $unique);
$schema = ClickHouse::query("SELECT engine, sorting_key FROM system.tables WHERE database = currentDatabase() AND name = 'events'");
expect('Таблица событий использует MergeTree и ключ сортировки', $schema[0]['engine'] === 'MergeTree' && str_contains($schema[0]['sorting_key'], 'type'));
