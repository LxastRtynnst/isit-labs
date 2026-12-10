<?php
// app/Controllers/Api/AreaApiController.php — REST API ресурса «площадки» (/api/areas).

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\AreaRepository;
use App\Models\BookingRepository;

final class AreaApiController
{
    private AreaRepository $areas;
    private BookingRepository $bookings;

    public function __construct()
    {
        $this->areas = new AreaRepository();
        $this->bookings = new BookingRepository();
    }

    public function index(): void
    {
        json_response($this->areas->all());
    }

    public function show(string $id): void
    {
        $area = $this->areas->find((int) $id);
        if ($area === null) {
            json_error('Площадка не найдена', 404);
        }
        json_response($area);
    }

    public function store(): void
    {
        $data = json_input();
        if (mb_strlen(trim($data['name'] ?? '')) < 3) {
            json_error('Ошибка проверки данных', 422, ['name' => 'Название — не короче 3 символов']);
        }
        $area = $this->areas->add($data);
        header('Location: /api/areas/' . $area['id']);
        json_response($area, 201);
    }

    public function update(string $id): void
    {
        $area = $this->areas->find((int) $id);
        if ($area === null) {
            json_error('Площадка не найдена', 404);
        }
        $data = array_merge($area, json_input());
        json_response($this->areas->update($area['id'], $data));
    }

    public function destroy(string $id): void
    {
        require_role('manager');
        if (!$this->areas->delete((int) $id)) {
            json_error('Площадка не найдена', 404);
        }
        no_content();
    }

    public function bookings(string $id): void
    {
        $area = $this->areas->find((int) $id);
        if ($area === null) {
            json_error('Площадка не найдена', 404);
        }
        json_response($this->bookings->byArea((int) $id));
    }
}