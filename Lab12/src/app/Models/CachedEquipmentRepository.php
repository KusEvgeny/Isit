<?php
//

// Схема «cache-aside»: сначала смотрим в кеш, при промахе берём из базы и кладём в кеш, а при любом изменении

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedEquipmentRepository extends EquipmentRepository
{
    private const TTL_ITEM = 60;
    private const TTL_LIST = 60;

    public function find(int $id): ?array
    {
        return Cache::remember("equipment:item:$id", self::TTL_ITEM, fn(): ?array => parent::find($id));
    }

    // поэтому ключ строится из ВСЕХ параметров: у разных запросов разные ключи.

    // и все старые списки разом перестают использоваться (см. invalidate()).
    public function list(string $status, ?int $categoryId, string $q, string $sort, int $limit = 100, int $offset = 0): array
    {
        $key = 'equipment:list:v' . Cache::version('equipment:version') . ':' . md5(json_encode([$status, $categoryId, $q, $sort, $limit, $offset]));
        return Cache::remember($key, self::TTL_LIST, fn(): array => parent::list($status, $categoryId, $q, $sort, $limit, $offset));
    }

    public function add(array $data): array
    {
        $equipment = parent::add($data);
        $this->invalidate();
        return $equipment;
    }

    public function update(int $id, array $data): ?array
    {
        $equipment = parent::update($id, $data);
        $this->invalidate($id);
        return $equipment;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        $this->invalidate($id);
        return $deleted;
    }

    private function invalidate(?int $id = null): void
    {
        Cache::bump('equipment:version');                       // все списки устарели: их ключи содержат номер версии
        Cache::forget('report:summary');
        if ($id !== null) {
            Cache::forget("equipment:item:$id");
        }
    }
}
