<?php
declare(strict_types=1);

namespace App\Models;

class EquipmentRepository extends PgRepository
{
    protected string $table = 'equipment';
    protected string $columns = 'id, category_id, title, description, status, inventory_number, employee_id';

    public function findByInventoryNumber(string $number): ?array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM equipment WHERE inventory_number = :number");
        $stmt->execute(['number' => $number]);
        return $stmt->fetch() ?: null;
    }

    public function byCategory(int $categoryId): array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM equipment WHERE category_id = :category_id ORDER BY id");
        $stmt->execute(['category_id' => $categoryId]);
        return $stmt->fetchAll();
    }

    //   $q         — часть названия или '' (без поиска)

    //   $limit, $offset — сколько строк взять и сколько пропустить (постраничный вывод)

    public function categoryPage(int $categoryId, int $limit, int $offset): array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM equipment WHERE category_id = :category_id ORDER BY id LIMIT :limit OFFSET :offset");
        $stmt->execute(['category_id' => $categoryId, 'limit' => $limit, 'offset' => $offset]);
        return $stmt->fetchAll();
    }

    public function countByCategory(int $categoryId): int
    {
        $stmt = $this->pdo()->prepare("SELECT COUNT(*) FROM equipment WHERE category_id = :category_id");
        $stmt->execute(['category_id' => $categoryId]);
        return (int) $stmt->fetchColumn();
    }

    public function list(string $status, ?int $categoryId, string $q, string $sort, int $limit = 100, int $offset = 0): array
    {
        $where = ' WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($categoryId !== null) {
            $where .= ' AND category_id = :category_id';
            $params['category_id'] = $categoryId;
        }
        if ($q !== '') {
            // ILIKE — поиск без учёта регистра; знаки % и _ экранируем, чтобы они искались как обычные символы
            $where .= ' AND title ILIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        // Имя столбца в ORDER BY нельзя передать параметром, поэтому проверяем его по списку допустимых
        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'inventory_number', 'created_at'], true)) {
            $field = 'id';
        }
        $order = " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';

        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM equipment" . $where . $order . ' LIMIT :limit OFFSET :offset');
        $stmt->execute($params + ['limit' => $limit, 'offset' => $offset]);
        $rows = $stmt->fetchAll();

        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM equipment' . $where);
        $stmt->execute($params);

        return ['rows' => $rows, 'total' => (int) $stmt->fetchColumn()];
    }
}
