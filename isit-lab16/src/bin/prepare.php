<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));
define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';
require APP_PATH.'/helpers.php';

$deadline=time()+900;
foreach (['http://127.0.0.1:8000/client/', 'http://clickhouse:8123/ping',
          'http://opensearch:9200/_cluster/health?wait_for_status=yellow&timeout=2s',
          'http://grafana:3000/api/health'] as $url) {
    echo "Ожидание $url\n";
    do {
        $body=@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>4]]));
        if ($body!==false && !(json_decode($body,true)['timed_out']??false)) break;
        if (time()>$deadline) throw new RuntimeException("Служба не готова: $url");
        sleep(3);
    } while (true);
}
foreach (['clickhouse-init','reindex'] as $script) {
    passthru(escapeshellarg(PHP_BINARY)." ".__DIR__."/$script.php",$status);
    if ($status) exit($status);
}
