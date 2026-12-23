<?php
// app/Models/BookingRepository.php — модель броней (таблица bookings).

declare(strict_types=1);

namespace App\Models;

class BookingRepository extends PgRepository
{
    protected string $table = 'bookings';
    protected string $columns = 'id, area_id, user_id, description, title, status, priority, due_date';

    // Брони одной площадки
    public function byArea(int $areaId): array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM bookings WHERE area_id = :area_id ORDER BY id");
        $stmt->execute(['area_id' => $areaId]);
        return $stmt->fetchAll();
    }

    // Список броней с фильтрами: статус, площадка, поиск по названию, сортировка.
    public function search(string $status, ?int $areaId, string $q, string $sort, ?int $limit = null, int $offset = 0): array
    {
        [$where, $params] = $this->searchWhere($status, $areaId, $q);
        $sql = "SELECT {$this->columns}" . $where;

        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'due_date'], true)) {
            $field = 'id';
        }
        $sql .= " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';

        if ($limit !== null) {
            $sql .= " LIMIT $limit OFFSET $offset";
        }

        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countMatching(string $status, ?int $areaId, string $q): int
    {
        [$where, $params] = $this->searchWhere($status, $areaId, $q);
        $stmt = $this->pdo()->prepare('SELECT count(*)' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private function searchWhere(string $status, ?int $areaId, string $q): array
    {
        $sql = " FROM bookings WHERE 1 = 1";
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

        return [$sql, $params];
    }

    public function summary(): array
    {
        return $this->pdo()->query(
            "SELECT a.id AS area_id, a.name, count(b.id) AS total,
                    count(b.id) FILTER (WHERE b.status = 'confirmed') AS confirmed,
                    count(b.id) FILTER (WHERE b.status = 'new') AS pending,
                    count(b.id) FILTER (WHERE b.status = 'cancelled') AS cancelled
             FROM areas a LEFT JOIN bookings b ON b.area_id = a.id
             GROUP BY a.id ORDER BY a.id"
        )->fetchAll();
    }
}
