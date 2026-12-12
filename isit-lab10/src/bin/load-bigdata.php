<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$pdo = App\Core\Database::connection();
$pdo->exec(file_get_contents(BASE_PATH . '/sql/bigdata.sql'));
App\Core\Cache::flushApp();
echo 'Броней в базе: ', $pdo->query('SELECT count(*) FROM bookings')->fetchColumn(), PHP_EOL;
