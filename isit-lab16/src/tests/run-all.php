<?php
declare(strict_types=1);
// Только на тестовом стенде. Сценарии используют одни и те же номера записей.
chdir(dirname(__DIR__));
if (getenv('AI_MODE') !== 'mock' || !preg_match('/_lab16$/', (require 'config/app.php')['db']['name'])) {
    throw new RuntimeException("Требуется учебная БД lab16 и AI_MODE=mock");
}
function run(string $command): array {
    $out=[];
    exec(escapeshellarg(PHP_BINARY).' '.$command.' 2>&1',$out,$code);
    if ($code || preg_grep('/FAIL|Fatal error|^Warning:/',$out)) {
        echo "$command\n".implode("\n",array_slice($out,-12))."\n";
        exit(1);
    }
    return $out;
}
$total=0;
foreach (['api','async','events','search','clickhouse','ai','e2e','grafana','docs'] as $name) {
    if (!in_array($name,['docs','grafana'])) {
        run('bin/reset-db.php');
        run('bin/clickhouse-init.php --recreate');
        if (in_array($name,['async','search','ai','e2e'])) run('bin/reindex.php');
    }
    $file=$name==='docs'?'docs-check':$name.'-tests';
    $out=run("tests/$file.php");
    $count=count(preg_grep('/PASS/',$out));
    if (!$count) {echo implode("\n",$out);exit(1);}
    echo "$file    $count прошло, 0 ошибок\n";
    $total+=$count;
}
echo "Итого: $total прошло, 0 ошибок\n";
