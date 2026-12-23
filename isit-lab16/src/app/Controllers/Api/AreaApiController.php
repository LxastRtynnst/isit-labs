<?php
// app/Controllers/Api/AreaApiController.php — REST API ресурса «площадки» (/api/areas).

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Jobs\Jobs;

use App\Models\CachedAreaRepository;
use App\Models\CachedBookingRepository;

final class AreaApiController
{
    private CachedAreaRepository $areas;
    private CachedBookingRepository $bookings;

    public function __construct()
    {
        $this->areas = new CachedAreaRepository();
        $this->bookings = new CachedBookingRepository();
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
        $data = array_intersect_key(json_input(), array_flip(['name', 'description', 'area_type']));
        if (mb_strlen(trim($data['name'] ?? '')) < 3) {
            json_error('Ошибка проверки данных', 422, ['name' => 'Название — не короче 3 символов']);
        }
        $area = $this->areas->add($data);
        Events::log('area_created', 'Создана площадка №' . $area['id'], [
            'entity_type' => 'area', 'entity_id' => $area['id'],
        ]);
        header('Location: /api/areas/' . $area['id']);
        json_response($area, 201);
    }

    public function update(string $id): void
    {
        $area = $this->areas->find((int) $id);
        if ($area === null) {
            json_error('Площадка не найдена', 404);
        }
        $fields = array_flip(['name', 'description', 'area_type']);
        $data = array_replace(array_intersect_key($area, $fields), array_intersect_key(json_input(), $fields));
        $updated = $this->areas->update($area['id'], $data);
        if ($updated === null) {
            json_error('Площадка не найдена', 404);
        }
        Jobs::dispatch('search_index', ['area_id' => $updated['id']]);
        Events::log('area_updated', 'Изменена площадка №' . $updated['id'], [
            'entity_type' => 'area', 'entity_id' => $updated['id'],
            'details' => ['fields' => array_keys(array_diff_assoc($updated, $area))],
        ]);
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('manager');
        if ($this->bookings->search('', (int)$id, '', 'id', 1)) {
            json_error('У площадки есть брони', 409);
        }
        if (!$this->areas->delete((int) $id)) {
            json_error('Площадка не найдена', 404);
        }
        Events::log('area_deleted', 'Удалена площадка №' . (int) $id, [
            'entity_type' => 'area', 'entity_id' => (int) $id,
        ]);
        no_content();
    }

    public function bookings(string $id): void
    {
        $area = $this->areas->find((int) $id);
        if ($area === null) {
            json_error('Площадка не найдена', 404);
        }
        $limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        header('X-Total-Count: '.$this->bookings->countMatching('', (int)$id, ''));
        json_response($this->bookings->search('', (int)$id, '', 'id', $limit, $offset));
    }
}
