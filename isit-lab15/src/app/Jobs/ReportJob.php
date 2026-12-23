<?php
// app/Jobs/ReportJob.php — фоновая задача «построить отчёт по броням и сохранить его в CSV-файл».
//
// Её ставит в очередь ReportApiController::create. Данные задачи (payload): report_id — номер заявки в таблице report_requests.
// Файл сохраняется в storage/reports/report-<номер>.csv. Построение отчёта «занимает время» (REPORT_SECONDS, по умолчанию 2 секунды).

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use App\Models\ReportRequestRepository;

final class ReportJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['report_id'];
        $requests = new ReportRequestRepository();

        $request = $requests->find($id);
        if ($request === null || $request['status'] === 'done') {
            return;
        }
        $requests->markProcessing($id);                                  // статус processing: клиент видит, что работа началась
        try {
            Jobs::pause(config('queue')['report_seconds']);               // «долгое построение отчёта» (имитация)

            $rows = Database::connection()->query(
                'SELECT t.id, p.name AS area, t.title, t.status, t.priority, t.due_date
                 FROM bookings t JOIN areas p ON p.id = t.area_id
                 ORDER BY t.id'
            )->fetchAll();

            $fileName = 'report-' . $id . '.csv';
            $dir = BASE_PATH . '/storage/reports';
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Каталог отчётов недоступен');
            }
            $temp = tempnam($dir, 'report-');
            $file = $temp === false ? false : fopen($temp, 'wb');
            if ($file === false) {
                throw new \RuntimeException('Не удалось создать файл отчёта');
            }
            fwrite($file, "\xEF\xBB\xBF");                               // метка UTF-8: без неё Excel покажет кириллицу «кракозябрами»
            fputcsv($file, ['id', 'area', 'title', 'status', 'priority', 'due_date'], ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($file, $row, ';', '"', '');
            }
            if (!fclose($file) || !rename($temp, $dir . '/' . $fileName)) {
                throw new \RuntimeException('Не удалось завершить запись отчёта');
            }

            $requests->markDone($id, $fileName, count($rows));           // статус done: файл готов
        } catch (\Throwable $e) {
            if ($attempt >= config('queue')['max_attempts']) {
                $requests->markFailed($id, 'Не удалось построить отчёт');
            }                // статус failed: клиент увидит причину
            throw $e;                                                    // и сообщаем воркеру: задача не выполнена (он решит, повторять ли)
        }
    }
}
