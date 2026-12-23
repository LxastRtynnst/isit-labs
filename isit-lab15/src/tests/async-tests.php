<?php
declare(strict_types=1);
require __DIR__ . '/support.php';

use App\Core\Queue;
use App\Jobs\Jobs;

$manager = loginAs('anna');
$user = loginAs('ivan');
Queue::flush();
$original = api('GET', '/api/bookings/2', $user)['body']['status'];
$newStatus = $original === 'confirmed' ? 'cancelled' : 'confirmed';
$updated = api('PATCH', '/api/bookings/2', $user, ['status' => $newStatus]);
$jobId = $updated['headers']['x-job-id'] ?? '';
expect('PATCH вернул 200 и X-Job-Id ' . $jobId, $updated['status'] === 200 && strlen($jobId) === 16);
expect('При остановленном воркере задача ждёт', Queue::stats()['waiting'] >= 1);
$message = null;
foreach (Queue::redis()->lRange('queue:default', 0, -1) as $raw) {
    $candidate = json_decode($raw, true);
    if ($candidate['id'] === $jobId) {
        $message = $candidate;
        break;
    }
}
expect('Номер уведомления найден в Redis', $message !== null);
$reservation = Queue::reserve();
expect('BLMOVE переместил задачу в processing', $reservation !== null && Queue::stats()['processing'] === 1);
expect('Восстановление вернуло задачу в очередь', Queue::recover() === 1);
worker();
$notices = api('GET', '/api/notifications', $manager)['body'];
expect('Воркер создал уведомление', in_array($jobId, array_column($notices, 'job_id'), true));
Jobs::run($message);
$notices = api('GET', '/api/notifications', $manager)['body'];
expect('Повтор не создал дубля', count(array_filter($notices, fn($row) => $row['job_id'] === $jobId)) === 1);

Queue::push('demo', ['seconds' => 0, 'fail' => true]);
worker();
expect('После трёх ошибок задача попала в dead', Queue::stats()['dead'] === 1 && Queue::dead()[0]['attempts'] === 3);
$report = api('POST', '/api/reports', $manager);
$location = $report['headers']['location'] ?? '';
expect('Отчёт принят: HTTP 202 и Location ' . $location, $report['status'] === 202 && $location !== '');
expect('До запуска воркера отчёт queued', api('GET', $location, $manager)['body']['status'] === 'queued');
expect('Чужому пользователю статус отчёта недоступен', api('GET', $location, $user)['status'] === 403);
expect('Неготовый CSV отдаёт 409', api('GET', $location . '/download', $manager)['status'] === 409);
worker();
$state = api('GET', $location, $manager)['body'];
expect('После воркера отчёт готов, строк: ' . ($state['rows_count'] ?? '?'), $state['status'] === 'done' && $state['rows_count'] >= 2);
$download = api('GET', $location . '/download', $manager);
expect('CSV скачан, содержит заголовок и UTF-8 BOM', $download['status'] === 200 && str_starts_with($download['raw'], "\xEF\xBB\xBFid;area;title;status;priority;due_date"));
expect('Очередь и processing пусты', Queue::stats()['waiting'] === 0 && Queue::stats()['processing'] === 0);
