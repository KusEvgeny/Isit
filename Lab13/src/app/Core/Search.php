<?php

declare(strict_types=1);

namespace App\Core;

final class Search
{
    public static function alias(): string
    {
        return config('search')['index'];
    }

    public static function request(string $method, string $path, array|string|null $body = null, array $query = []): array
    {
        $c = config('search');
        $url = $c['url'] . $path . ($query ? '?' . http_build_query($query) : '');

        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: ' . (is_string($body) ? 'application/x-ndjson' : 'application/json');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => $c['connect_timeout'],
            CURLOPT_TIMEOUT        => $c['timeout'],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $text = curl_exec($ch);
        if ($text === false) {
            $error = curl_error($ch);
            throw new \RuntimeException('Поиск недоступен: OpenSearch не отвечает (' . $c['url'] . '): ' . $error, 503);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return ['status' => $status, 'json' => json_decode($text, true)];
    }

    public static function ping(): bool
    {
        try {
            $r = self::request('GET', '/');
            return $r['status'] === 200 && isset($r['json']['version']['number']);
        } catch (\RuntimeException $e) {
            return false;
        }
    }

    public static function version(): string
    {
        try {
            return (string) (self::request('GET', '/')['json']['version']['number'] ?? '?');
        } catch (\RuntimeException $e) {
            return '?';
        }
    }

    public static function mapping(): array
    {
        return [
            'settings' => [
                'number_of_shards'   => 1,
                'number_of_replicas' => 0,
            ],
            'mappings' => [
                'properties' => [
                    'id'            => ['type' => 'integer'],
                    'title'         => [
                        'type'     => 'text',
                        'analyzer' => 'russian',
                        'fields'   => ['raw' => ['type' => 'keyword', 'ignore_above' => 256]],
                    ],
                    'description'   => ['type' => 'text', 'analyzer' => 'russian'],
                    'category_title' => ['type' => 'text', 'analyzer' => 'russian'],
                    'category_id'    => ['type' => 'integer'],
                    'status'        => ['type' => 'keyword'],
                    'inventory_number' => ['type' => 'keyword'],
                    'employee_id' => ['type' => 'integer'],
                    'created_at'    => ['type' => 'date'],
                ],
            ],
        ];
    }

    public static function createIndex(string $name): void
    {
        $r = self::request('PUT', '/' . $name, self::mapping());
        if ($r['status'] !== 200) {
            throw new \RuntimeException('Не удалось создать индекс «' . $name . '»: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
    }

    public static function bulk(array $docs, string $index): void
    {
        $lines = [];
        foreach ($docs as $doc) {
            $lines[] = json_encode(['index' => ['_id' => $doc['id']]]);
            $lines[] = json_encode($doc, JSON_UNESCAPED_UNICODE);
        }
        $params = $index === self::alias() ? ['require_alias' => 'true'] : [];
        $r = self::request('POST', '/' . $index . '/_bulk', implode("\n", $lines) . "\n", $params);
        if ($r['status'] !== 200 || !empty($r['json']['errors'])) {
            $reason = 'код ' . $r['status'];
            foreach ($r['json']['items'] ?? [] as $item) {
                if (isset($item['index']['error'])) {
                    $reason = $item['index']['error']['reason'] ?? $reason;
                    break;
                }
            }
            throw new \RuntimeException('Пакетная загрузка не удалась: ' . $reason, 502);
        }
    }

    public static function reindexAll(int $batchSize = 500): array
    {
        $started = microtime(true);
        $new = self::alias() . '_v' . (int) (microtime(true) * 1000);
        self::createIndex($new);

        try {
            self::request('PUT', '/' . $new . '/_settings', ['index' => ['refresh_interval' => '-1']]);
            $count = 0;
            $lastId = 0;
            $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.id > :last ORDER BY t.id LIMIT ' . $batchSize);
            do {
                $stmt->execute(['last' => $lastId]);
                $rows = $stmt->fetchAll();
                if ($rows) {
                    self::bulk(array_map([self::class, 'document'], $rows), $new);
                    $lastId = (int) end($rows)['id'];
                    $count += count($rows);
                }
            } while (count($rows) === $batchSize);
            self::request('PUT', '/' . $new . '/_settings', ['index' => ['refresh_interval' => '1s']]);
            self::request('POST', '/' . $new . '/_refresh');

            $old = [];
            $removed = [];
            $r = self::request('GET', '/_alias/' . self::alias());
            if ($r['status'] === 200) {
                $old = array_keys($r['json']);
            }
            $actions = [['add' => ['index' => $new, 'alias' => self::alias()]]];
            foreach ($old as $name) {
                $actions[] = ['remove' => ['index' => $name, 'alias' => self::alias()]];
            }
            $r = self::request('POST', '/_aliases', ['actions' => $actions]);
            if ($r['status'] !== 200) {
                throw new \RuntimeException('Не удалось переключить псевдоним: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
            }

            $r = self::request('GET', '/_cat/indices/' . self::alias() . '_v*?format=json');
            $leftovers = $r['status'] === 200 ? array_column($r['json'], 'index') : [];
            foreach (array_unique(array_merge($old, $leftovers)) as $name) {
                if ($name !== $new) {
                    self::request('DELETE', '/' . $name);
                    $removed[] = $name;
                }
            }
        } catch (\Throwable $e) {
            try {
                self::request('DELETE', '/' . $new);
            } catch (\Throwable $ignored) {
            }
            throw $e;
        }
        return ['index' => $new, 'count' => $count, 'seconds' => microtime(true) - $started, 'removed' => $removed];
    }

    public static function document(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'title'         => $row['title'],
            'description'   => $row['description'],
            'category_id'    => (int) $row['category_id'],
            'category_title' => $row['category_title'],
            'status'        => $row['status'],
            'inventory_number' => $row['inventory_number'],
            'employee_id' => $row['employee_id'] === null ? null : (int) $row['employee_id'],
            'created_at'    => date('c', strtotime((string) $row['created_at'])),
        ];
    }

    private const SELECT = 'SELECT t.id, t.category_id, t.title, t.description, t.status, t.inventory_number, t.employee_id, t.created_at, p.title AS category_title
                            FROM equipment t JOIN categories p ON p.id = t.category_id';

    public static function equipmentDocument(int $equipmentId): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.id = :id');
        $stmt->execute(['id' => $equipmentId]);
        $row = $stmt->fetch();
        return $row ? self::document($row) : null;
    }

    public static function categoryDocuments(int $categoryId): array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.category_id = :id ORDER BY t.id');
        $stmt->execute(['id' => $categoryId]);
        return array_map([self::class, 'document'], $stmt->fetchAll());
    }

    public static function indexDocument(array $doc): void
    {
        $r = self::request('PUT', '/' . self::alias() . '/_doc/' . $doc['id'], $doc, ['refresh' => 'wait_for', 'require_alias' => 'true']);
        if (!in_array($r['status'], [200, 201], true)) {
            throw new \RuntimeException('Не удалось проиндексировать оборудование №' . $doc['id'] . ': ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
    }

    public static function deleteDocument(int $equipmentId): void
    {
        $r = self::request('DELETE', '/' . self::alias() . '/_doc/' . $equipmentId, null, ['refresh' => 'wait_for']);
        if (!in_array($r['status'], [200, 404], true)) {
            throw new \RuntimeException('Не удалось удалить оборудование №' . $equipmentId . ' из поиска: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
    }

    public static function search(string $q, string $status = '', ?int $categoryId = null, int $limit = 10, int $offset = 0): array
    {
        $filter = [];
        if ($status !== '') {
            $filter[] = ['term' => ['status' => $status]];
        }
        if ($categoryId !== null) {
            $filter[] = ['term' => ['category_id' => $categoryId]];
        }

        $body = [
            'from'             => $offset,
            'size'             => $limit,
            'track_total_hits' => true,
            'query' => ['bool' => [
                'must' => [[
                    'multi_match' => [
                        'query'     => $q,
                        'fields'    => ['title^3', 'category_title^2', 'description'],
                        'fuzziness' => 'AUTO',
                    ],
                ]],
                'filter' => $filter,
            ]],
            'sort' => [['_score' => 'desc'], ['id' => 'asc']],
            'highlight' => [
                'encoder'   => 'html',
                'pre_tags'  => ['<mark>'],
                'post_tags' => ['</mark>'],
                'fields'    => [
                    'title'         => ['number_of_fragments' => 0],
                    'category_title' => ['number_of_fragments' => 0],
                    'description'   => ['number_of_fragments' => 1, 'fragment_size' => 150],
                ],
            ],
        ];
        $r = self::request('POST', '/' . self::alias() . '/_search', $body);
        if ($r['status'] !== 200) {
            throw new \RuntimeException('Поиск вернул ошибку: ' . ($r['json']['error']['reason'] ?? 'код ' . $r['status']), 502);
        }
        return [
            'total'   => (int) $r['json']['hits']['total']['value'],
            'took'    => (int) $r['json']['took'],
            'results' => array_map([self::class, 'formatHit'], $r['json']['hits']['hits']),
        ];
    }

    public static function formatHit(array $hit): array
    {
        $doc = $hit['_source'];
        return [
            'id'            => $doc['id'],
            'title'         => $doc['title'],
            'description'   => $doc['description'],
            'status'        => $doc['status'],
            'inventory_number' => $doc['inventory_number'],
            'employee_id' => $doc['employee_id'] === null ? null : (int) $doc['employee_id'],
            'category_id'    => $doc['category_id'],
            'category_title' => $doc['category_title'],
            'score'         => isset($hit['_score']) ? round((float) $hit['_score'], 3) : null,
            'highlight'     => (object) array_map(fn(array $parts): string => implode(' … ', $parts), $hit['highlight'] ?? []),
        ];
    }
}
