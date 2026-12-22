<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Search;

final class SearchIndexJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        if (!config('search')['enabled']) {
            return;
        }
        try {
            $this->update($payload);
        } catch (\RuntimeException $e) {
            if ($e->getCode() !== 503) {
                throw $e;
            }
            error_log('Обновление поиска отложено: ' . $e->getMessage());
        }
    }

    private function update(array $payload): void
    {
        if (isset($payload['category_id'])) {
            $docs = Search::categoryDocuments((int) $payload['category_id']);
            if ($docs) {
                Search::bulk($docs, Search::alias());
                Search::request('POST', '/' . Search::alias() . '/_refresh');
            }
            return;
        }

        $equipmentId = (int) $payload['equipment_id'];
        $doc = Search::equipmentDocument($equipmentId);
        if ($doc === null) {
            Search::deleteDocument($equipmentId);
        } else {
            Search::indexDocument($doc);
        }
    }
}
