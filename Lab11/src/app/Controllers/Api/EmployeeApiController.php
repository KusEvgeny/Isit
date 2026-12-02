<?php
// Смотреть список может любой вошедший участник, добавлять, изменять и удалять — только руководитель.
// Пароль хранится в виде хеша (password_hash) и клиенту никогда не отдаётся.

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\EmployeeRepository;

final class EmployeeApiController
{
    private EmployeeRepository $employees;

    public function __construct()
    {
        $this->employees = new EmployeeRepository();
    }

    public function index(): void
    {
        json_response(array_map('public_user', $this->employees->all()));
    }

    public function show(string $id): void
    {
        $user = $this->employees->find((int) $id);
        if ($user === null) {
            json_error('Сотрудник не найден', 404);
        }
        json_response(public_user($user));
    }

    public function store(): void
    {
        require_role('manager');
        $data = json_input();
        $errors = $this->validate($data, true);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        if ($this->employees->findByEmail(trim($data['email'])) !== null) {
            json_error('Сотрудник с такой почтой уже есть', 409);   // почта — это логин, она не должна повторяться
        }

        $user = $this->employees->add([
            'name'          => trim($data['name']),
            'email'         => trim($data['email']),
            'role'          => $data['role'],
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),   // в файле — только хеш
        ]);
        header('Location: /api/employees/' . $user['id']);
        json_response(public_user($user), 201);
    }

    public function update(string $id): void
    {
        require_role('manager');
        $user = $this->employees->find((int) $id);
        if ($user === null) {
            json_error('Сотрудник не найден', 404);
        }

        $input = json_input();
        $data = array_merge($user, $input);
        $errors = $this->validate($data, false);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }
        $other = $this->employees->findByEmail(trim($data['email']));
        if ($other !== null && $other['id'] !== $user['id']) {
            json_error('Сотрудник с такой почтой уже есть', 409);
        }

        $updated = $this->employees->update($user['id'], [
            'name'          => trim($data['name']),
            'email'         => trim($data['email']),
            'role'          => $data['role'],
            'password_hash' => isset($input['password']) ? password_hash($input['password'], PASSWORD_DEFAULT) : $user['password_hash'],
        ]);
        json_response(public_user($updated));
    }

    public function destroy(string $id): void
    {
        require_role('manager');
        if (!$this->employees->delete((int) $id)) {
            json_error('Сотрудник не найден', 404);
        }
        no_content();
    }

    // Проверка данных. $isNew — создание: пароль обязателен.
    private function validate(array $data, bool $isNew): array
    {
        $errors = [];
        if (!is_string($data['name'] ?? null) || mb_strlen(trim($data['name'])) < 2) {
            $errors['name'] = 'Имя — не короче 2 символов';
        }
        if (!is_string($data['email'] ?? null) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Некорректный адрес электронной почты';
        }
        if (!in_array($data['role'] ?? null, ['manager', 'user'], true)) {
            $errors['role'] = 'Роль: manager или user';
        }
        if (($isNew || isset($data['password'])) && (!is_string($data['password'] ?? null) || mb_strlen($data['password']) < 6)) {
            $errors['password'] = 'Пароль — не короче 6 символов';
        }
        return $errors;
    }
}
