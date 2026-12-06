<?php
declare(strict_types=1);

namespace App\Controllers\Api;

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
        json_response($this->equipment->byCategory((int) $id));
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

        json_response($this->categories->update($category['id'], $this->clean($data)));
    }

                               
    public function destroy(string $id): void
    {
        require_role('manager');
        if ($this->categories->find((int) $id) === null) {
            json_error('Категория не найдена', 404);
        }
        if ($this->equipment->byCategory((int) $id)) {
                                                                                                                    
            json_error('Нельзя удалить категорию: в ней есть оборудование', 409);
        }
        $this->categories->delete((int) $id);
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
