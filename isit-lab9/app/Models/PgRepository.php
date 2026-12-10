<?php
// app/Models/PgRepository.php — общий родитель всех моделей: работа с таблицей PostgreSQL.

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

abstract class PgRepository
{
    protected string $table;                               // имя таблицы
    protected string $columns = 'id';                      // какие столбцы отдавать наружу

    protected function pdo(): PDO
    {
        return Database::connection();
    }

    // Все записи по порядку номеров
    public function all(): array
    {
        return $this->pdo()->query("SELECT {$this->columns} FROM {$this->table} ORDER BY id")->fetchAll();
    }

    // Запись по номеру или null, если такой нет
    public function find(int $id): ?array
    {
        $stmt = $this->pdo()->prepare("SELECT * FROM {$this->table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    // Добавляет запись. Возвращает созданную запись.
    public function add(array $data): array
    {
        $names = array_keys($data);
        $sql = "INSERT INTO {$this->table} (" . implode(', ', $names) . ') VALUES ('
             . implode(', ', array_map(fn(string $n): string => ':' . $n, $names))
             . ") RETURNING {$this->columns}";
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($data);
        return $stmt->fetch();
    }

    // Заменяет поля записи на присланные.
    public function update(int $id, array $data): ?array
    {
        $sets = array_map(fn(string $n): string => "$n = :$n", array_keys($data));
        $stmt = $this->pdo()->prepare(
            "UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE id = :record_id RETURNING {$this->columns}"
        );
        $stmt->execute($data + ['record_id' => $id]);
        return $stmt->fetch() ?: null;
    }

    // Удаляет запись.
    public function delete(int $id): bool
    {
        $stmt = $this->pdo()->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }
}