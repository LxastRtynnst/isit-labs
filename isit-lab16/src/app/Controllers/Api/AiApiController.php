<?php
// app/Controllers/Api/AiApiController.php — «умные» функции на основе AI-сервиса.
//
//   POST /api/bookings/{id}/ai/summary      резюме брони (2–3 предложения)
//   POST /api/ai/describe                описание брони по названию: {"title": "Подключить оплату"}
//   POST /api/bookings/{id}/ai/classify     совет по приоритету и тегам (JSON); бронь не меняет: решает человек
//   POST /api/ai/ask                     вопрос по содержимому системы: {"question": "что с формой обратной связи?"}; ответ и источники
//   POST /api/areas/{id}/ai/summary   резюме площадки: считается в ФОНЕ, ответ 202 и адрес для опроса состояния
//   GET  /api/ai/jobs/{id}               состояние фонового задания AI (queued, processing, done, failed)
//   GET  /api/ai/status                  какой AI подключён (только руководитель): режим, модель, есть ли ключ (сам ключ не показывается)
//
// Заголовки ответов с AI: X-AI-Cache (HIT: ответ взят из кеша, MISS: спросили модель, BYPASS: кеша нет) и X-AI-Model (какая модель отвечала).
// Ошибки: 422 (плохие данные запроса), 429 (слишком много AI-запросов, заголовок Retry-After), 502 (AI-сервис недоступен или вернул неверный ответ).
// Доступно любому вошедшему участнику (вход проверяет public/index.php); каждый AI-запрос записывается в журнал событий (тип ai_request).

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Ai\AiException;
use App\Ai\AiFeatures;
use App\Ai\AiGuard;
use App\Ai\AiService;
use App\Jobs\Jobs;
use App\Models\AiJobRepository;
use App\Models\AreaRepository;
use App\Models\BookingRepository;

final class AiApiController
{
    private AiJobRepository $jobs;

    public function __construct()
    {
        $this->jobs = new AiJobRepository();
    }

    // POST /api/bookings/5/ai/summary
    public function summary(string $id): void
    {
        $booking = $this->booking((int) $id);
        $area = (new AreaRepository())->find($booking['area_id']);
        $answer = $this->run('summary', AiFeatures::summaryPrompt($booking, $area['name'] ?? ''), ['entity_type' => 'booking', 'entity_id' => $booking['id']]);
        json_response(['booking_id' => $booking['id'], 'summary' => $answer['text'], 'cached' => $answer['cached'], 'model' => $answer['model']]);
    }

    // POST /api/ai/describe
    public function equipment(string $id): void
    {
        $booking = $this->booking((int) $id);
        $area = (new AreaRepository())->find($booking['area_id']);
        $answer = $this->run('equipment', [
            AiFeatures::RULES . "
Подбери инвентарь для занятия. Только JSON-массив из 1–6 строк до 60 символов.",
            AiGuard::data('booking_data', ['Вид' => $area['area_type'], 'Занятие' => $booking['title']]),
        ], ['entity_type' => 'booking', 'entity_id' => $booking['id']]);
        try {
            $items = AiFeatures::equipment(json_decode($answer['text'], true) ?? []);
        } catch (AiException $e) {
            $this->fail($e);
        } catch (TypeError $e) {
            json_error('Неверный список инвентаря', 502);
        }
        json_response(['items' => $items, 'cached' => $answer['cached']]);
    }

    public function describe(): void
    {
        $title = json_input()['title'] ?? null;
        $title = is_string($title) ? trim($title) : '';
        if (mb_strlen($title) < 3 || mb_strlen($title) > 200) {
            json_error('Ошибка проверки данных', 422, ['title' => 'Название — от 3 до 200 символов']);
        }
        $answer = $this->run('describe', AiFeatures::describePrompt($title));
        json_response(['title' => $title, 'description' => $answer['text'], 'cached' => $answer['cached'], 'model' => $answer['model']]);
    }

    // POST /api/bookings/5/ai/classify: совет, а не изменение. Ответ модели проверяется (AiFeatures::parseClassification).
    public function classify(string $id): void
    {
        $booking = $this->booking((int) $id);
        $answer = $this->run('classify', AiFeatures::classifyPrompt($booking), ['entity_type' => 'booking', 'entity_id' => $booking['id']]);
        try {
            $advice = AiFeatures::parseClassification($answer['text']);
        } catch (AiException $e) {
            $this->fail($e);
        }
        json_response(['booking_id' => $booking['id'], 'current_priority' => $booking['priority']] + $advice + ['cached' => $answer['cached'], 'model' => $answer['model']]);
    }

    // POST /api/ai/ask: найти брони по вопросу и ответить по ним (RAG)
    public function ask(): void
    {
        $question = json_input()['question'] ?? null;
        $question = is_string($question) ? trim($question) : '';
        if (mb_strlen($question) < 3 || mb_strlen($question) > 300) {
            json_error('Ошибка проверки данных', 422, ['question' => 'Вопрос — от 3 до 300 символов']);
        }
        $bookings = AiFeatures::retrieve($question);
        $answer = $this->run('ask', AiFeatures::askPrompt($question, $bookings));
        preg_match_all('/\[#(\d+)\]/', $answer['text'], $m);
        $cited = array_map('intval', $m[1]);                              // номера броней, на которые сослалась модель
        json_response([
            'question' => $question,
            'answer'   => $answer['text'],
            'sources'  => array_map(fn(array $t): array => ['id' => $t['id'], 'title' => $t['title'], 'cited' => in_array($t['id'], $cited, true)], $bookings),
            'cached'   => $answer['cached'],
            'model'    => $answer['model'],
        ]);
    }

    // POST /api/areas/3/ai/summary: резюме площадки в фоне (по образцу отчёта из лабораторной работы №11)
    public function createAreaSummary(string $id): void
    {
        $user = require_auth();
        $area = (new AreaRepository())->find((int) $id);
        if ($area === null) {
            json_error('Площадка не найдена', 404);
        }

        $job = $this->jobs->create($user['id'], 'area_summary', (int) $area['id']);    // запись со статусом queued
        $queued = Jobs::dispatch('ai_summary', ['job_id' => $job['id']]);
        if ($queued === null) {                                          // очередь недоступна: честно говорим, что работа не принята
            $this->jobs->markFailed($job['id'], 'Очередь недоступна');
            json_error('Очередь недоступна, резюме не поставлено в обработку', 503);
        }
        header('Location: /api/ai/jobs/' . $job['id']);                  // где смотреть состояние
        json_response($this->jobs->find($job['id']), 202);
    }

    // GET /api/ai/jobs/5: состояние фонового задания AI. Видеть её может автор или руководитель.
    public function showJob(string $id): void
    {
        $user = require_auth();
        $job = $this->jobs->find((int) $id);
        if ($job === null) {
            json_error('AI-задача не найдена', 404);
        }
        if ($job['user_id'] !== $user['id'] && $user['role'] !== 'manager') {
            json_error('Недостаточно прав для этого действия', 403);
        }
        json_response($job);
    }

    // GET /api/ai/status: только руководитель. Ключ не показывается никогда: только факт, что он задан.
    public function status(): void
    {
        require_role('manager');
        $c = config('ai');
        $client = AiService::client();
        $key = match ($c['mode']) {
            'anthropic' => $c['anthropic']['key'],
            'openai'    => $c['openai']['key'],
            default     => '',
        };
        json_response([
            'mode'       => $c['mode'],
            'adapter'    => $client->name(),
            'model'      => $client->model(),
            'has_key'    => $key !== '',
            'rate_limit' => $c['rate_limit'] . ' запросов в ' . $c['rate_window'] . ' с на участника',
            'cache_ttl'  => $c['cache_ttl'],
        ]);
    }


    // Бронь по номеру или ответ 404
    private function booking(int $id): array
    {
        $booking = (new BookingRepository())->find($id);
        if ($booking === null) {
            json_error('Бронь не найдена', 404);
        }
        return $booking;
    }

    // Спрашивает модель через AiService и ставит заголовки; ошибки превращает в понятные ответы API
    private function run(string $feature, array $prompt, array $options = []): array
    {
        try {
            $answer = AiService::ask($feature, $prompt, $options);
        } catch (AiException $e) {
            $this->fail($e);
        }
        header('X-AI-Cache: ' . ($answer['cached'] ? 'HIT' : AiService::$lastCache));
        header('X-AI-Model: ' . $answer['model']);
        return $answer;
    }

    // Ошибка AI → ответ API. Клиент не должен видеть подробности (в них может быть кусок ключа), в режиме debug подробности показываются, но с замаскированными секретами.
    private function fail(AiException $e): never
    {
        if ($e->getCode() === 429) {
            header('Retry-After: ' . max(1, (int) ($e->retryAfter ?? 1)));
            json_error($e->getMessage(), 429);
        }
        if ($e->getCode() === 501) {
            json_error($e->getMessage(), 501);                           // учебная заглушка «не реализовано»: показываем как есть
        }
        $errors = config('debug') ? ['ai' => AiGuard::redact($e->getMessage())] : [];
        if ($e->getCode() === 502) {
            json_error('AI вернул ответ в неожиданном формате', 502, $errors);
        }
        json_error('AI-сервис недоступен или отклонил запрос', 502, $errors);
    }
}
