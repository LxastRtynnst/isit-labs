<?php
declare(strict_types=1);
require __DIR__.'/support.php';
use App\Core\{ClickHouse,Database};

$t=loginAs('anna');
$u=loginAs('ivan');
$data=['area_id'=>1,'user_id'=>2,'title'=>'Финал чемпионата'];
$create=api('POST','/api/bookings',$u,$data);
expect('Новая бронь', $create['status']===201);
$id=$create['body']['id'];
$url="/api/bookings/$id";
$r=api('PATCH',$url,$u,['status'=>'confirmed']);
$rid=$r['headers']['x-request-id'];
$job=$r['headers']['x-job-id']??'';
expect('Заявка подтверждена, выдан номер задания',$r['status']===200 && $job!=='');
worker();
expect('Уведомление менеджеру',in_array($job,array_column(api('GET','/api/notifications',$t)['body'],'job_id'),true));
$e=Database::connection()->prepare("SELECT * FROM events WHERE request_id=? AND entity_id=? AND user_id=2");
$e->execute([$rid,$id]);
expect('Аудит по автору и X-Request-Id '.$rid, ($e->fetch()['entity_type']??'')==='booking');
$query='/api/search?q='.rawurlencode('чемпионата');
$found=api('GET',$query,$t)['body'];
expect('Обновлённая запись в OpenSearch',$found['engine']==='opensearch' && in_array($id,array_column($found['results'],'id'),true));
$count=ClickHouse::query('SELECT count() AS n FROM events WHERE request_id={id:String} AND user_id=2',['id'=>$rid]);
expect('Событие найдено в ClickHouse',(int)$count[0]['n']===1);
$ai=api('POST','/api/ai/ask',$t,['question'=>'чемпионата']);
expect('AI ссылается на созданную бронь',in_array($id,array_column($ai['body']['sources'],'id'),true));
$list='/api/areas/1/bookings?limit=1';
$p=api('GET',$list,$t);
$q=api('GET',$list.'&offset=1',$t);
expect('Две разные страницы и общий размер', $p['headers']['x-total-count']>=2 && count($p['body'])===1 && $q['body'][0]['id']!==$p['body'][0]['id']);
expect('Нельзя удалить занятую площадку',api('DELETE','/api/areas/1',$t)['status']===409);
expect('Метрики в ответе',isset($p['headers']['x-response-time'],$p['headers']['x-db-queries']));
$server=proc_open([PHP_BINARY,'-S','127.0.0.1:8098','-t','public'],[1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,BASE_PATH,
    array_merge(getenv(),['REDIS_PORT'=>'1','OPENSEARCH_URL'=>'http://127.0.0.1:1','CLICKHOUSE_URL'=>'http://127.0.0.1:1','PHP_CLI_SERVER_WORKERS'=>'1']));
register_shutdown_function(static function() use ($server) {proc_terminate($server);proc_close($server);});
for ($i=0;$i<50;$i++) {
    if ($socket=@fsockopen('127.0.0.1',8098)) {fclose($socket);break;}
    usleep(100000);
}
putenv('TEST_URL=http://127.0.0.1:8098');
$v=loginAs('ivan');
expect('Redis отключён, чтение через PostgreSQL',api('GET','/api/areas',$v)['headers']['x-cache']==='BYPASS');
expect('Резервный поиск PostgreSQL',api('GET',$query,$v)['body']['engine']==='postgres');
$r=api('PATCH',$url,$v,['status'=>'cancelled']);
expect('Без очереди бронь сохранена без X-Job-Id',$r['status']===200 && !isset($r['headers']['x-job-id']));
expect('Отчёт без очереди → 503',api('POST','/api/reports',$t)['status']===503);
expect('Сводка без очереди → 503',api('POST','/api/areas/1/ai/summary',$t)['status']===503);
putenv('TEST_URL');
expect('Удаление после восстановления',api('DELETE',$url,$t)['status']===204);
worker();
expect('Удалённая бронь исчезла из индекса',api('GET',$query,$t)['body']['total']===0);
