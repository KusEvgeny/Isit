<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;

final class ReportRepository
{
                                                                             
    public function summary(): array
    {
        return Database::connection()->query("
            SELECT c.id AS category_id, c.title, COUNT(e.id) AS total,
                COUNT(e.id) FILTER (WHERE e.status = 'in_use') AS in_use,
                COUNT(e.id) FILTER (WHERE e.status = 'in_repair') AS in_repair,
                COUNT(e.id) FILTER (WHERE e.status = 'archived') AS archived
            FROM categories c LEFT JOIN equipment e ON e.category_id = c.id
            GROUP BY c.id, c.title ORDER BY c.id
        ")->fetchAll();
    }
}
