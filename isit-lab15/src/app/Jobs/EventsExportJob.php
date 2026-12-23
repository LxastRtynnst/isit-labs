<?php
// app/Jobs/EventsExportJob.php — фоновая задача «перенести новые события из PostgreSQL в ClickHouse».
//
// Журнал событий живёт в PostgreSQL (таблица events). Для анализа его копия лежит в ClickHouse. Копию наполняет эта задача:
// воркер берёт события, которых в ClickHouse ещё нет, и вставляет их пачками. Обработчики запросов эту работу не делают:
// они только записывают событие в PostgreSQL и (не чаще одной задачи за раз) просят воркера «вывези новые события».
//
// Главная идея, которая делает перенос надёжным: ОТМЕТКА ПРОГРЕССА хранится в самом ClickHouse — это наибольший номер события,
// который там уже есть (SELECT max(id) FROM events). Задача каждый раз спрашивает: «что у тебя последнее?» и переносит всё,
// что новее. Поэтому:
//   • повторный запуск безопасен: если всё уже перенесено, переносить нечего (идемпотентность);
//   • если задача упала посреди работы, следующая продолжит с того же места, ничего не потеряв и не продублировав
//     (одна пачка вставляется целиком или не вставляется вовсе);
//   • если ClickHouse был недоступен день, а потом включился, всё пропущенное переедет само.
// Воркер и консольный экспорт синхронизируются блокировкой PostgreSQL.

declare(strict_types=1);

namespace App\Jobs;

use App\Core\ClickHouse;
use App\Core\Database;
use App\Core\Queue;
use PDO;

final class EventsExportJob
{
    // Переносит одну пачку событий и возвращает, сколько событий перенесено (0 — переносить нечего).
    public static function exportBatch(): int
    {
        $from = (int) (ClickHouse::query('SELECT max(id) AS last_id FROM events')[0]['last_id'] ?? 0);   // что в ClickHouse уже есть (0, если таблица пуста)

        // События новее отметки, вместе с именем и ролью участника (в ClickHouse они хранятся прямо в строке события).
        // Время переводим в UTC и в текст «2026-11-13 10:00:00.123»: так его понимает ClickHouse.
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            // Дождаться незавершённых вставок с меньшими номерами событий.
            $pdo->exec('LOCK TABLE events IN SHARE MODE');
            $stmt = $pdo->prepare(
            "SELECT e.id,
                    to_char(e.occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS.MS') AS occurred_at,
                    e.type, e.category,
                    COALESCE(e.user_id, 0)       AS user_id,
                    COALESCE(u.name, '')         AS user_name,
                    COALESCE(u.role, '')         AS user_role,
                    COALESCE(e.entity_type, '')  AS entity_type,
                    COALESCE(e.entity_id, 0)     AS entity_id,
                    e.description,
                    e.details::text              AS details,
                    COALESCE(e.ip, '')           AS ip,
                    COALESCE(e.request_id, '')   AS request_id
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             WHERE e.id > :from
             ORDER BY e.id
             LIMIT :batch"
        );
            $stmt->bindValue('from', $from, PDO::PARAM_INT);
            $stmt->bindValue('batch', (int) config('clickhouse')['export_batch'], PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        // Сохраняем порядок id. Каждый INSERT попадает в один месячный раздел.
        $batch = [];
        $month = '';
        $inserted = 0;
        foreach ($rows as $row) {
            $nextMonth = substr($row['occurred_at'], 0, 7);
            if ($batch !== [] && $nextMonth !== $month) {
                $inserted += ClickHouse::insert('events', $batch);
                $batch = [];
            }
            $month = $nextMonth;
            $batch[] = $row;
        }
        return $inserted + ClickHouse::insert('events', $batch);
    }

    // Переносит ВСЕ накопившиеся события пачками и возвращает общее число перенесённых (ГОТОВО).
    // Вызывается и воркером (handle), и скриптом bin/export-events.php.
    public static function exportAll(): int
    {
        $pdo = Database::connection();
        $pdo->query('SELECT pg_advisory_lock(14001)');
        try {
            $total = 0;
            while (($n = self::exportBatch()) > 0) {
                $total += $n;
            }
            return $total;
        } finally {
            $pdo->query('SELECT pg_advisory_unlock(14001)');
        }
    }

    // Задача для воркера (ГОТОВО). $payload пуст: что переносить, определяется отметкой в ClickHouse.
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Queue::redis()->del('export:scheduled');
        self::exportAll();
    }
}
