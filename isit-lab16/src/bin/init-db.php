<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$pdo = App\Core\Database::connection();
$pdo->beginTransaction();
$pdo->query("SELECT pg_advisory_xact_lock(161516)");
$tables = $pdo->query("SELECT count(*) FROM pg_tables WHERE schemaname='public'")->fetchColumn();
if ((int)$tables === 0) {
    foreach (['schema','seed'] as $name) {
        $pdo->exec(file_get_contents(BASE_PATH."/sql/$name.sql"));
    }
    echo "Созданы таблицы и начальные данные\n";
} else {
    echo "Существующие данные сохранены\n";
}
$pdo->commit();
