<?php
// app/Models/BookingRepository.php — модель броней (таблица bookings).

declare(strict_types=1);

namespace App\Models;

final class BookingRepository extends PgRepository
{
    protected string $table = 'bookings';
    protected string $columns = 'id, area_id, user_id, title, status, priority, due_date';

    // Брони одной площадки
    public function byArea(int $areaId): array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM bookings WHERE area_id = :area_id ORDER BY id");
        $stmt->execute(['area_id' => $areaId]);
        return $stmt->fetchAll();
    }

    // Список броней с фильтрами: статус, площадка, поиск по названию, сортировка.
    public function search(string $status, ?int $areaId, string $q, string $sort): array
    {
        $sql = "SELECT {$this->columns} FROM bookings WHERE 1 = 1";
        $params = [];

        if ($status !== '') {
            $sql .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($areaId !== null) {
            $sql .= ' AND area_id = :area_id';
            $params['area_id'] = $areaId;
        }
        if ($q !== '') {
            $sql .= ' AND title ILIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'due_date'], true)) {
            $field = 'id';
        }
        $sql .= " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';

        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}