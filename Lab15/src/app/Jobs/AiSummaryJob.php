<?php
//
// Данные задачи (payload): job_id — номер записи в таблице ai_jobs.

declare(strict_types=1);

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\AiFeatures;
use App\Ai\AiService;
use App\Models\AiJobRepository;
use App\Models\CategoryRepository;
use App\Models\EquipmentRepository;

final class AiSummaryJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['job_id'];
        $jobs = new AiJobRepository();
        $job = $jobs->find($id);
        if ($job === null) {
            return;                                                      // запись удалили (например, вместе с участником): делать нечего
        }

        $jobs->markProcessing($id);                                      
        try {
            $category = (new CategoryRepository())->find((int) $job['entity_id']);
            if ($category === null) {
                throw new \RuntimeException('Категория не найдена');
            }
            $items = (new EquipmentRepository())->byCategory((int) $category['id']);
            $answer = AiService::ask('category_summary', AiFeatures::categorySummaryPrompt($category, $items), [
                'user_id' => $job['user_id'], 'entity_type' => 'category', 'entity_id' => (int) $category['id'],
            ]);
            $jobs->markDone($id, $answer['text']);                       
        } catch (AiException $e) {
            $jobs->markFailed($id, 'AI-сервис: ' . \App\Ai\AiGuard::redact($e->getMessage()));
        } catch (\Throwable $e) {
            $jobs->markFailed($id, $e->getMessage());
            throw $e;                                                    
        }
    }
}
