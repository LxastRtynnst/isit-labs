<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$redis = App\Core\Cache::redis();
if ($redis === null) {
    fwrite(STDERR, "Redis недоступен.\n");
    exit(1);
}

$stats = $redis->info('stats');
$hits = (int) $stats['keyspace_hits'];
$misses = (int) $stats['keyspace_misses'];
printf("Redis INFO stats: hits=%d, misses=%d\n", $hits, $misses);
echo 'Доля попаданий: ', $hits + $misses > 0
    ? number_format(100 * $hits / ($hits + $misses), 2, ',', '') . '%'
    : 'пока нет обращений к ключам', PHP_EOL;
