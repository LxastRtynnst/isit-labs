<?php
// app/Controllers/Api/BookingApiController.php — REST API ресурса «брони» (/api/bookings).

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;

use App\Jobs\Jobs;
use App\Models\AreaRepository;
use App\Models\CachedBookingRepository;

final class BookingApiController
{
    private CachedBookingRepository $bookings;
    private AreaRepository $areas;

    public function __construct()
    {
        $this->bookings = new CachedBookingRepository();
        $this->areas = new AreaRepository();
    }

    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $areaId = is_string($_GET['area_id'] ?? null) && $_GET['area_id'] !== '' ? (int) $_GET['area_id'] : null;
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';

        if (preg_match('//u', $q) !== 1 || preg_match('//u', $sort) !== 1 || preg_match('//u', $status) !== 1) {
            json_error('Параметры запроса должны быть в UTF-8', 400);
        }
        $limit = isset($_GET['limit']) && is_string($_GET['limit'])
            ? max(1, min(200, (int) $_GET['limit']))
            : null;
        $offset = $limit !== null && is_string($_GET['offset'] ?? null)
            ? max(0, (int) $_GET['offset'])
            : 0;

        json_response($this->bookings->search($status, $areaId, $q, $sort, $limit, $offset));
    }

    public function summary(): void
    {
        json_response($this->bookings->summary());
    }

    public function show(string $id): void
    {
        $booking = $this->bookings->find((int) $id);
        if ($booking === null) {
            json_error('Бронь не найдена', 404);
        }
        json_response($booking);
    }

    public function store(): void
    {
        $data = json_input();
        $data += ['status' => 'new', 'priority' => 'medium', 'due_date' => null];

        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $booking = $this->bookings->add($this->clean($data));
        Jobs::dispatch('search_index', ['booking_id' => $booking['id']]);
        Events::log('booking_created', 'Создана бронь №' . $booking['id'], [
            'entity_type' => 'booking', 'entity_id' => $booking['id'],
            'details' => ['area_id' => $booking['area_id'], 'status' => $booking['status']],
        ]);
        header('Location: /api/bookings/' . $booking['id']);
        json_response($booking, 201);
    }

    public function update(string $id): void
    {
        $booking = $this->bookings->find((int) $id);
        if ($booking === null) {
            json_error('Бронь не найдена', 404);
        }

        $data = array_merge($booking, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $updated = $this->bookings->update($booking['id'], $this->clean($data));
        if ($updated === null) {
            json_error('Бронь не найдена', 404);
        }
        $changed = array_keys(array_diff_assoc($this->clean($updated), $this->clean($booking)));
        $details = ['changed' => $changed, 'area_id' => $updated['area_id']];
        if ($booking['status'] !== $updated['status']) {
            $details += ['old_status' => $booking['status'], 'new_status' => $updated['status']];
        }
        Jobs::dispatch('search_index', ['booking_id' => $updated['id']]);
        Events::log('booking_updated', 'Изменена бронь №' . $updated['id'], [
            'entity_type' => 'booking', 'entity_id' => $updated['id'], 'details' => $details,
        ]);
        if ($booking['status'] !== $updated['status']) {
            $actor = require_auth();
            $jobId = Jobs::dispatch('notification', [
                'booking_id' => $updated['id'],
                'title' => $updated['title'],
                'old_status' => $booking['status'],
                'new_status' => $updated['status'],
                'actor_id' => $actor['id'],
                'actor_name' => $actor['name'],
            ]);
            if ($jobId !== null) {
                header('X-Job-Id: ' . $jobId);
            }
        }
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('manager');

        if (!$this->bookings->delete((int) $id)) {
            json_error('Бронь не найдена', 404);
        }
        Jobs::dispatch('search_index', ['booking_id' => (int) $id]);
        Events::log('booking_deleted', 'Удалена бронь №' . (int) $id, [
            'entity_type' => 'booking', 'entity_id' => (int) $id,
        ]);
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'area_id'  => (int) $data['area_id'],
            'user_id'  => (int) $data['user_id'],
            'description' => trim($data['description'] ?? ''),
            'title'    => trim($data['title']),
            'status'   => $data['status'],
            'priority' => $data['priority'],
            'due_date' => $data['due_date'],
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            $errors['title'] = 'Название — не короче 3 символов';
        }
        if (!is_int($data['area_id'] ?? null) || $this->areas->find($data['area_id']) === null) {
            $errors['area_id'] = 'Площадки с таким номером нет';
        }
        if (!in_array($data['status'] ?? null, ['new', 'confirmed', 'cancelled'], true)) {
            $errors['status'] = 'Статус: new, confirmed или cancelled';
        }
        if (!is_string($data['description'] ?? '') || mb_strlen($data['description'] ?? '') > 2000) {
            $errors['description'] = 'Описание до 2000 символов';
        }
        if (!in_array($data['priority'] ?? null, ['low', 'medium', 'high'], true)) {
            $errors['priority'] = 'Приоритет: low, medium или high';
        }
        $due = $data['due_date'] ?? null;
        if ($due !== null && (!is_string($due) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due))) {
            $errors['due_date'] = 'Дата в формате ГГГГ-ММ-ДД или null';
        }
        return $errors;
    }
}
