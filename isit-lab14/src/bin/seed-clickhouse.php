<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\ClickHouse;
use App\Core\Database;

$pdo = Database::connection();
ClickHouse::execute('DROP TABLE IF EXISTS events_big');
ClickHouse::execute("CREATE TABLE events_big (
    id UInt64, occurred_at DateTime64(3, 'UTC'), type LowCardinality(String),
    user_id UInt32, duration_ms UInt32
) ENGINE = MergeTree PARTITION BY toYYYYMM(occurred_at) ORDER BY (toDate(occurred_at), type, id)");

$lastId = 0;
$count = 0;
$query = $pdo->prepare("SELECT id, to_char(occurred_at, 'YYYY-MM-DD HH24:MI:SS.MS') AS occurred_at,
    type, user_id, duration_ms FROM events_big WHERE id > :id ORDER BY id LIMIT 20000");
while (true) {
    $query->execute(['id' => $lastId]);
    $rows = $query->fetchAll();
    if (!$rows) {
        break;
    }
    $count += ClickHouse::insert('events_big', $rows);
    $lastId = (int) end($rows)['id'];
}
echo 'В ClickHouse скопировано строк из PostgreSQL: ', $count, PHP_EOL;
