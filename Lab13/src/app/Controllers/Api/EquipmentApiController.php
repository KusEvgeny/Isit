<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Jobs\Jobs;
use App\Core\Events;
use App\Models\CachedEquipmentRepository;
use App\Models\CategoryRepository;
use App\Models\EquipmentRepository;
use App\Models\EmployeeRepository;

final class EquipmentApiController
{
    private EquipmentRepository $equipment;
    private CategoryRepository $categories;

    public function __construct()
    {
        $this->equipment = new CachedEquipmentRepository();
        $this->categories = new CategoryRepository();
    }

    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $categoryId = is_string($_GET['category_id'] ?? null) && $_GET['category_id'] !== '' ? (int) $_GET['category_id'] : null;
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 500) : 100;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;

        $result = $this->equipment->list($status, $categoryId, $q, $sort, $limit, $offset);
        header('X-Total-Count: ' . $result['total']);
        json_response($result['rows']);
    }

    public function show(string $id): void
    {
        $equipment = $this->equipment->find((int) $id);
        if ($equipment === null) {
            json_error('Оборудование не найдено', 404);
        }
        json_response($equipment);
    }

    public function store(): void
    {
        $data = json_input();
        $data += ['description' => '', 'status' => 'in_use', 'employee_id' => null];   // значения по умолчанию

        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $equipment = $this->equipment->add($this->clean($data));
        Events::log('equipment_created', 'Добавлено оборудование «' . $equipment['title'] . '»', [
            'entity_type' => 'equipment', 'entity_id' => $equipment['id'],
            'details' => ['title' => $equipment['title'], 'category_id' => $equipment['category_id'], 'inventory_number' => $equipment['inventory_number']],
        ]);
        Jobs::dispatch('search_index', ['equipment_id' => $equipment['id']]);
        header('Location: /api/equipment/' . $equipment['id']);
        json_response($equipment, 201);
    }

    public function update(string $id): void
    {
        $equipment = $this->equipment->find((int) $id);
        if ($equipment === null) {
            json_error('Оборудование не найдено', 404);
        }

        $data = array_merge($equipment, json_input());
        $errors = $this->validate($data, $equipment['id']);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $updated = $this->equipment->update($equipment['id'], $this->clean($data));

        if ($updated['status'] !== $equipment['status']) {
            $actor = current_user();
            $jobId = Jobs::dispatch('notification', [
                'equipment_id'    => $updated['id'],
                'title'      => $updated['title'],
                'old_status' => $equipment['status'],
                'new_status' => $updated['status'],
                'actor_id'   => $actor['id'],
                'actor_name' => $actor['name'],
            ]);
            if ($jobId !== null) {
                header('X-Job-Id: ' . $jobId);
            }
        }

        $changed = [];
        foreach (['category_id', 'title', 'description', 'status', 'inventory_number', 'employee_id'] as $field) {
            if (($equipment[$field] ?? null) != ($updated[$field] ?? null)) {
                $changed[] = $field;
            }
        }
        $details = ['changed' => $changed];
        if (in_array('status', $changed, true)) {
            $details['status'] = [$equipment['status'], $updated['status']];
        }
        Events::log('equipment_updated', 'Изменено оборудование №' . $updated['id'] . ' (' . implode(', ', $changed) . ')', [
            'entity_type' => 'equipment', 'entity_id' => $updated['id'], 'details' => $details,
        ]);
        Jobs::dispatch('search_index', ['equipment_id' => $updated['id']]);
        json_response($updated);
    }

    public function destroy(string $id): void
    {
        require_role('manager');
        $equipment = $this->equipment->find((int) $id);
        if ($equipment === null || !$this->equipment->delete((int) $id)) {
            json_error('Оборудование не найдено', 404);
        }
        Events::log('equipment_deleted', 'Удалено оборудование №' . (int) $id, [
            'entity_type' => 'equipment', 'entity_id' => (int) $id,
            'details' => ['title' => $equipment['title'], 'inventory_number' => $equipment['inventory_number']],
        ]);
        Jobs::dispatch('search_index', ['equipment_id' => (int) $id]);
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'category_id'  => (int) $data['category_id'],
            'title'       => trim($data['title']),
            'description' => trim((string) ($data['description'] ?? '')),
            'status'      => $data['status'],
            'inventory_number' => trim($data['inventory_number']),
            'employee_id' => $data['employee_id'],
        ];
    }

    // Проверка данных: массив ошибок «поле => сообщение»
    private function validate(array $data, ?int $id = null): array
    {
        $errors = [];
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            $errors['title'] = 'Название — не короче 3 символов';
        }
        if (isset($data['description']) && (!is_string($data['description']) || mb_strlen($data['description']) > 1000)) {
            $errors['description'] = 'Описание — строка не длиннее 1000 символов';
        }
        if (!is_int($data['category_id'] ?? null) || $this->categories->find($data['category_id']) === null) {
            $errors['category_id'] = 'Категории с таким номером нет';
        }
        if (!in_array($data['status'] ?? null, ['in_use', 'in_repair', 'archived'], true)) {
            $errors['status'] = 'Статус: in_use, in_repair или archived';
        }

        if (!is_string($data['inventory_number'] ?? null) || trim($data['inventory_number']) === '' || mb_strlen(trim($data['inventory_number'])) > 50) {
            $errors['inventory_number'] = 'Инвентарный номер обязателен, не длиннее 50 символов';
        } else {
            $existing = $this->equipment->findByInventoryNumber(trim($data['inventory_number']));
            if ($existing !== null && $existing['id'] !== $id) {
                $errors['inventory_number'] = 'Оборудование с таким инвентарным номером уже есть';
            }
        }
        $employeeId = $data['employee_id'] ?? null;
        if ($employeeId !== null && (!is_int($employeeId) || (new EmployeeRepository())->find($employeeId) === null)) {
            $errors['employee_id'] = 'Сотрудника с таким номером нет';
        }
        return $errors;
    }
}
