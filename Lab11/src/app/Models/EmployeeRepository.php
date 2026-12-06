<?php
// Здесь есть password_hash: наружу (клиенту) запись отдаётся только через public_user().

declare(strict_types=1);

namespace App\Models;

final class EmployeeRepository extends PgRepository
{
    protected string $table = 'employees';
    protected string $columns = 'id, name, email, role, password_hash';

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM employees WHERE lower(email) = lower(:email)");
        $stmt->execute(['email' => $email]);
        return $stmt->fetch() ?: null;
    }
}
