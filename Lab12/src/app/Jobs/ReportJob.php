<?php
//

// Файл сохраняется в storage/reports/report-<номер>.csv. Построение отчёта «занимает время» (REPORT_SECONDS, по умолчанию 2 секунды).

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use App\Models\ReportRequestRepository;

final class ReportJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['report_id'];
        $requests = new ReportRequestRepository();

        $requests->markProcessing($id);
        $file = null;
        try {
            Jobs::pause(config('queue')['report_seconds']);

            $rows = Database::connection()->query(
                'SELECT t.id, t.inventory_number, p.title AS category, t.title, t.status, e.name AS employee
                 FROM equipment t JOIN categories p ON p.id = t.category_id
                 LEFT JOIN employees e ON e.id = t.employee_id
                 ORDER BY t.id'
            )->fetchAll();

            $fileName = 'report-' . $id . '.csv';
            $file = fopen(BASE_PATH . '/storage/reports/' . $fileName, 'w');
            if ($file === false) {
                throw new \RuntimeException('Не удалось создать CSV-файл');
            }
            if (fwrite($file, "\xEF\xBB\xBF") !== 3 || fputcsv($file, ['id', 'inventory_number', 'category', 'title', 'status', 'employee'], ';', '"', '') === false) {
                throw new \RuntimeException('Не удалось записать заголовок CSV');
            }
            foreach ($rows as $row) {
                if (fputcsv($file, $row, ';', '"', '') === false) {
                    throw new \RuntimeException('Не удалось записать строку CSV');
                }
            }
            if (!fclose($file)) {
                throw new \RuntimeException('Не удалось сохранить CSV-файл');
            }
            $file = null;

            $requests->markDone($id, $fileName, count($rows));
        } catch (\Throwable $e) {
            $requests->markFailed($id, $e->getMessage());
            throw $e;
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }
}
