SELECT setseed(0.42);
INSERT INTO equipment (category_id,employee_id,inventory_number,title,description,status,created_at)
SELECT 1 + (i % 3), 1 + (i % 3), 'LOAD-' || i, 'Тестовое оборудование №' || i, '',
       (ARRAY['in_use','in_repair','archived'])[1 + (i % 3)],
       NOW() - (i % 365) * INTERVAL '1 day'
FROM generate_series(1,500000) AS i;
ANALYZE equipment;
