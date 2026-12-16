<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$count = max(1, (int) ($argv[1] ?? 100000));
$db = App\Core\Database::connection();
$sql = str_replace(':count', (string) $count, file_get_contents(BASE_PATH . '/sql/searchdata.sql'));
$db->exec($sql);
App\Core\Cache::flushApp();
echo 'Всего броней: ', $db->query('SELECT count(*) FROM bookings')->fetchColumn(), PHP_EOL;
