<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Jobs\Jobs;
use App\Models\CachedCategoryRepository;
use App\Models\CategoryRepository;
use App\Models\EquipmentRepository;

final class CategoryApiController
{
    private CategoryRepository $categories;
    private EquipmentRepository $equipment;

    public function __construct()
    {
        $this->categories = new CachedCategoryRepository();
        $this->equipment = new EquipmentRepository();
    }

    public function index(): void
    {
        json_response($this->categories->all());
    }

    public function show(string $id): void
    {
        $category = $this->categories->find((int) $id);
        if ($category === null) {
            json_error('Категория не найдена', 404);
        }
        json_response($category);
    }

    public function equipment(string $id): void
    {
        if ($this->categories->find((int) $id) === null) {
            json_error('Категория не найдена', 404);
        }
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 500) : 100;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;
        header('X-Total-Count: ' . $this->equipment->countByCategory((int) $id));
        json_response($this->equipment->categoryPage((int) $id, $limit, $offset));
    }

    public function store(): void
    {
        require_role('manager');
        $data = json_input();
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $category = $this->categories->add($this->clean($data));
        Events::log('category_created', 'Создана категория «' . $category['title'] . '»', [
            'entity_type' => 'category', 'entity_id' => $category['id'], 'details' => ['title' => $category['title']],
        ]);
        header('Location: /api/categories/' . $category['id']);
        json_response($category, 201);
    }

    public function update(string $id): void
    {
        require_role('manager');
        $category = $this->categories->find((int) $id);
        if ($category === null) {
            json_error('Категория не найдена', 404);
        }

        $data = array_merge($category, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $updated = $this->categories->update($category['id'], $this->clean($data));
        Events::log('category_updated', 'Изменена категория №' . $updated['id'], [
            'entity_type' => 'category', 'entity_id' => $updated['id'], 'details' => ['title' => $updated['title']],
        ]);
        if ($updated['title'] !== $category['title']) {
            Jobs::dispatch('search_index', ['category_id' => $updated['id']]);
        }
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('manager');
        $category = $this->categories->find((int) $id);
        if ($category === null) {
            json_error('Категория не найдена', 404);
        }
        if ($this->equipment->countByCategory((int) $id) > 0) {
            json_error('Нельзя удалить категорию: в ней есть оборудование', 409);
        }
        $this->categories->delete((int) $id);
        Events::log('category_deleted', 'Удалена категория №' . (int) $id, [
            'entity_type' => 'category', 'entity_id' => (int) $id, 'details' => ['title' => $category['title']],
        ]);
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'title'       => trim($data['title']),
            'description' => trim((string) ($data['description'] ?? '')),
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            $errors['title'] = 'Название — не короче 3 символов';
        }
        if (isset($data['description']) && !is_string($data['description'])) {
            $errors['description'] = 'Описание должно быть строкой';
        }
        return $errors;
    }
}
