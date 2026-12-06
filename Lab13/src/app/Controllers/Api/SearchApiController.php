<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Core\Search;
use App\Models\CategoryRepository;
use App\Models\EquipmentRepository;

final class SearchApiController
{
    public function index(): void
    {
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $categoryId = is_string($_GET['category_id'] ?? null) && ctype_digit($_GET['category_id']) ? (int) $_GET['category_id'] : null;
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 100) : 10;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;
        if ($status !== '' && !in_array($status, ['in_use', 'in_repair', 'archived'], true)) {
            json_error('Ошибка проверки данных', 422, ['status' => 'Статус: in_use, in_repair или archived']);
        }

        if ($q === '') {
            json_error('Ошибка проверки данных', 422, ['q' => 'Введите поисковый запрос']);
        }

        $started = microtime(true);
        $found = $this->find($q, $status, $categoryId, $limit, $offset);
        $ms = (int) round((microtime(true) - $started) * 1000);

        $payload = [
            'query'   => $q,
            'engine'  => $found['engine'],
            'total'   => $found['total'],
            'took_ms' => $ms,
            'message' => $found['total'] === 0 ? 'По запросу «' . $q . '» ничего не найдено. Попробуйте другие слова или уберите фильтры.' : null,
            'results' => $found['results'],
        ];

        Events::log('search', 'Поиск: «' . mb_substr($q, 0, 100) . '» (найдено: ' . $found['total'] . ')', [
            'details' => ['q' => mb_substr($q, 0, 200), 'found' => $found['total'], 'took_ms' => $ms, 'engine' => $found['engine'], 'status' => $status, 'category_id' => $categoryId],
        ]);

        header('X-Total-Count: ' . $payload['total']);
        header('X-Search-Engine: ' . $payload['engine']);
        json_response($payload);
    }

    private function find(string $q, string $status, ?int $categoryId, int $limit, int $offset): array
    {
        $forced = config('debug') && ($_SERVER['HTTP_X_SEARCH_MODE'] ?? '') === 'postgres';
        if (!$forced && config('search')['enabled']) {
            try {
                return ['engine' => 'opensearch'] + Search::search($q, $status, $categoryId, $limit, $offset);
            } catch (\RuntimeException $e) {
                if ($e->getCode() !== 503) {
                    throw $e;
                }
                error_log('Поиск: OpenSearch недоступен, ищу в PostgreSQL: ' . $e->getMessage());
            }
        }
        return $this->findInPostgres($q, $status, $categoryId, $limit, $offset);
    }

    private function findInPostgres(string $q, string $status, ?int $categoryId, int $limit, int $offset): array
    {
        $result = (new EquipmentRepository())->list($status, $categoryId, $q, '', $limit, $offset);
        $categories = array_column((new CategoryRepository())->all(), 'title', 'id');
        $results = array_map(fn(array $t): array => [
            'id'            => $t['id'],
            'title'         => $t['title'],
            'description'   => $t['description'],
            'status'        => $t['status'],
            'inventory_number' => $t['inventory_number'],
            'employee_id' => $t['employee_id'] === null ? null : (int) $t['employee_id'],
            'category_id'    => $t['category_id'],
            'category_title' => $categories[$t['category_id']] ?? '',
            'score'         => null,
            'highlight'     => new \stdClass(),
        ], $result['rows']);
        return ['engine' => 'postgres', 'total' => $result['total'], 'results' => $results];
    }
}
