<?php
//

// В настоящей системе здесь отправлялось бы письмо или push; в учебной работе уведомление записывается в таблицу notifications,
// а медленная отправка имитируется паузой (NOTIFY_SECONDS, по умолчанию 2 секунды).

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use PDO;

final class NotificationJob
{
    // $payload — данные задачи, $jobId — номер задачи в очереди, $attempt — номер попытки (1, 2, 3...).
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(config('queue')['notify_seconds']);          // «отправка письма» занимает время (ГОТОВО)

        $names = ['in_use' => 'В работе', 'in_repair' => 'На ремонте', 'archived' => 'В архиве'];
        $message = sprintf(
            '%s изменил(а) статус оборудования «%s»: %s → %s',
            $payload['actor_name'], $payload['title'],
            $names[$payload['old_status']] ?? $payload['old_status'], $names[$payload['new_status']] ?? $payload['new_status']
        );

        $pdo = Database::connection();
        $managers = $pdo->prepare("SELECT id FROM employees WHERE role = 'manager' AND id <> :actor");
        $managers->execute(['actor' => $payload['actor_id']]);

        $insert = $pdo->prepare(
            'INSERT INTO notifications (job_id, user_id, equipment_id, message)
             VALUES (:job_id, :user_id, (SELECT id FROM equipment WHERE id = :equipment_id), :message)
             ON CONFLICT (job_id, user_id) DO NOTHING'
        );
        foreach ($managers->fetchAll(PDO::FETCH_COLUMN) as $userId) {
            $insert->execute(['job_id' => $jobId, 'user_id' => $userId, 'equipment_id' => $payload['equipment_id'], 'message' => $message]);
        }
    }
}
