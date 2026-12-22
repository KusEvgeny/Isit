<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\ClickHouse;
use App\Core\Database;
use App\Core\Queue;
use PDO;

final class EventsExportJob
{

    public static function exportBatch(): int
    {
        $from = (int) (ClickHouse::query('SELECT max(id) AS last_id FROM events')[0]['last_id'] ?? 0);

        $stmt = Database::connection()->prepare(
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
             LEFT JOIN employees u ON u.id = e.user_id
             WHERE e.id > :from
             ORDER BY e.id
             LIMIT :batch"
        );
        $stmt->bindValue('from', $from, PDO::PARAM_INT);
        $stmt->bindValue('batch', (int) config('clickhouse')['export_batch'], PDO::PARAM_INT);
        $stmt->execute();

        return ClickHouse::insert('events', $stmt->fetchAll());
    }

    public static function exportAll(): int
    {
        $total = 0;
        while (($n = self::exportBatch()) > 0) {
            $total += $n;
        }
        return $total;
    }

    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $redis = Queue::redis();
        $redis->del('export:scheduled');

        if (!$redis->set('export:lock', $jobId, ['nx', 'ex' => 300])) {
            throw new \RuntimeException('Выгрузка событий уже выполняется другим воркером, повторим позже');
        }
        try {
            self::exportAll();
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 503) {
                error_log('Выгрузка событий отложена: ' . $e->getMessage());
                return;
            }
            throw $e;
        } finally {
            $redis->del('export:lock');
        }
    }
}
