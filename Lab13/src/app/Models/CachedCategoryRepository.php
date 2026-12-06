<?php
//

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedCategoryRepository extends CategoryRepository
{
    private const TTL = 300;                                // 5 минут: на случай, если инвалидация где-то не сработает

    public function all(): array
    {
        return Cache::remember('categories:all', self::TTL, fn(): array => parent::all());
    }

    public function add(array $data): array
    {
        $category = parent::add($data);
        $this->invalidate();
        return $category;
    }

    public function update(int $id, array $data): ?array
    {
        $category = parent::update($id, $data);
        $this->invalidate();
        return $category;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        $this->invalidate();
        return $deleted;
    }

    private function invalidate(): void
    {
        Cache::forget('categories:all', 'report:summary');
    }
}
