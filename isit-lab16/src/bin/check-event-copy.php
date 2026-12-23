<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\ClickHouse;
use App\Core\Database;

$source = Database::connection()->query(
    "SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day, count(*) AS total
     FROM events GROUP BY day ORDER BY day"
)->fetchAll();
$copy = ClickHouse::query('SELECT toDate(occurred_at) AS day, count() AS total FROM events GROUP BY day ORDER BY day');
$sourceByDay = array_column($source, 'total', 'day');
$copyByDay = array_column($copy, 'total', 'day');

$days = array_unique(array_merge(array_keys($sourceByDay), array_keys($copyByDay)));
sort($days);
$mismatches = 0;
foreach ($days as $day) {
    $postgres = (int) ($sourceByDay[$day] ?? 0);
    $clickhouse = (int) ($copyByDay[$day] ?? 0);
    if ($postgres !== $clickhouse) {
        printf("%s: PostgreSQL %d, ClickHouse %d\n", $day, $postgres, $clickhouse);
        $mismatches++;
    }
}
printf("Сверены дни UTC: %d. Расхождения: %d. PostgreSQL: %d событий, ClickHouse: %d событий.\n",
    count($days), $mismatches, array_sum($sourceByDay), array_sum($copyByDay));
exit($mismatches === 0 ? 0 : 1);
