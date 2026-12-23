<?php
// app/Jobs/AiSummaryJob.php — фоновая бронь «составить резюме площадки с помощью AI».
//
// Почему в фоне: запрос к модели занимает секунды, а резюме площадки ещё и собирает данные по бронированиям. Пользователь не должен ждать:
// обработчик запроса (AiApiController::createAreaSummary) создаёт запись в ai_jobs и отвечает кодом 202, а воркер выполняет эту задачу.
// Данные брони (payload): job_id — номер записи в таблице ai_jobs.

declare(strict_types=1);

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\AiFeatures;
use App\Ai\AiService;
use App\Models\AiJobRepository;
use App\Models\AreaRepository;
use App\Models\BookingRepository;

final class AiSummaryJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['job_id'];
        $jobs = new AiJobRepository();
        $job = $jobs->find($id);
        if ($job === null) {
            return;                                                      // запись удалили (например, вместе с участником): делать нечего
        }

        $jobs->markProcessing($id);                                      // статус processing: клиент видит, что работа началась
        try {
            $area = (new AreaRepository())->find((int) $job['entity_id']);
            if ($area === null) {
                throw new \RuntimeException('Площадка не найдена');
            }
            $bookings = (new BookingRepository())->search('', (int) $area['id'], '', 'id', 100, 0);
            $answer = AiService::ask('area_summary', AiFeatures::areaSummaryPrompt($area, $bookings), [
                'user_id' => $job['user_id'], 'entity_type' => 'area', 'entity_id' => (int) $area['id'],
            ]);
            $jobs->markDone($id, $answer['text']);                       // статус done: ответ модели лежит в result
        } catch (AiException $e) {
            // AiService уже сделал все повторы. Повторять задачу в очереди ещё раз не нужно: сообщаем причину и заканчиваем.
            $jobs->markFailed($id, 'Ошибка AI, код ' . $e->getCode());
        } catch (\Throwable $e) {
            $jobs->markFailed($id, 'Ошибка обработки');
            throw $e;                                                    // непредвиденная ошибка: пусть воркер решит, повторять ли
        }
    }
}
