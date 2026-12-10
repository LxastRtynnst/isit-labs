<?php
// app/Controllers/Api/BookingApiController.php — REST API ресурса «брони» (/api/bookings).

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\AreaRepository;
use App\Models\BookingRepository;

final class BookingApiController
{
    private BookingRepository $bookings;
    private AreaRepository $areas;

    public function __construct()
    {
        $this->bookings = new BookingRepository();
        $this->areas = new AreaRepository();
    }

    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $areaId = is_string($_GET['area_id'] ?? null) && $_GET['area_id'] !== '' ? (int) $_GET['area_id'] : null;
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';

        json_response($this->bookings->search($status, $areaId, $q, $sort));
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

        json_response($this->bookings->update($booking['id'], $this->clean($data)));
    }

    public function destroy(string $id): void
    {
        require_role('manager');

        if (!$this->bookings->delete((int) $id)) {
            json_error('Бронь не найдена', 404);
        }
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'area_id'  => (int) $data['area_id'],
            'user_id'  => (int) $data['user_id'],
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