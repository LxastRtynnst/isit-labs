<?php
declare(strict_types=1);
require __DIR__.'/../tests/support.php';
use App\Core\Database;

function stats(array $times): array {
    sort($times);
    $n = count($times);
    return [array_sum($times)/$n, $times[(int)ceil(.95*$n)-1], max($times)];
}

$db = Database::connection();
$db->beginTransaction();
try {
    // Все изменения локальны для соединения. Реальные брони не затрагиваются.
    $db->exec("CREATE TEMP TABLE bookings (LIKE public.bookings) ON COMMIT DROP");
    $db->exec("INSERT INTO bookings(id, area_id, user_id, title, status, priority, due_date, description, created_at)
        SELECT i, i%25+1, i%1000+1,
        CASE WHEN i%5000=0 THEN 'Кубок района' ELSE 'Тренировка '||i END,
        CASE WHEN i%17=0 THEN 'cancelled' ELSE 'confirmed' END,
        'medium', DATE '2026-01-01'+(i*31%365), '', now() FROM generate_series(1,100000) i");
    $db->exec("ALTER TABLE bookings ADD PRIMARY KEY(id)");
    $queries = [
        'Площадка' => 'SELECT * FROM bookings WHERE area_id=3 ORDER BY id LIMIT 20 OFFSET 3000',
        'Календарь' => 'SELECT * FROM bookings ORDER BY due_date,id LIMIT 20',
        'Подстрока' => "SELECT id FROM bookings WHERE title ILIKE '%кубок%'",
        'Участник' => 'SELECT * FROM bookings WHERE user_id=31',
        'Отмены' => "SELECT * FROM bookings WHERE status='cancelled' ORDER BY due_date,id LIMIT 20",
    ];
    foreach (['До','После'] as $stage) {
        if ($stage==='После') $db->exec(file_get_contents(BASE_PATH.'/sql/indexes.sql'));
        $db->exec('ANALYZE bookings');
        echo "$stage   /   100 000 броней   /   20 замеров, мс\n";
        foreach ($queries as $name=>$sql) {
            $plan=$db->query('EXPLAIN (ANALYZE, FORMAT JSON) '.$sql)->fetchColumn();
            preg_match_all('/"Node Type": "([^"]+Scan)"/',$plan,$m);
            $times=[];
            for ($i=0;$i<20;$i++) {
                $start=hrtime(true);
                $db->query($sql)->fetchAll();
                $times[]=(hrtime(true)-$start)/1e6;
            }
            printf("%s  avg %.3f  p95 %.3f  max %.3f  %s\n",$name,...[...stats($times),implode(', ',$m[1])]);
        }
    }
} finally { $db->rollBack(); }
$token=loginAs('anna');
foreach (['/api/areas','/api/areas/1/bookings?limit=1'] as $url) {
    $times=[];
    for ($i=0;$i<20;$i++) {
        $start=hrtime(true);
        $r=api('GET',$url,$token);
        if ($r['status']!==200) throw new RuntimeException($url);
        $times[]=(hrtime(true)-$start)/1e6;
    }
    printf("%s  avg %.2f  p95 %.2f  max %.2f ms  SQL %d\n",$url,...[...stats($times),$r['headers']['x-db-queries']]);
}
