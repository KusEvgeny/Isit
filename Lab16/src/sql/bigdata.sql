SELECT setseed(0.42);
INSERT INTO equipment (category_id,employee_id,inventory_number,title,description,status,created_at)
SELECT 1 + (i % 3), 1 + (i % 3), 'LOAD-' || i, 'Тестовое оборудование №' || i, '',
       (ARRAY['in_use','in_repair','archived'])[1 + (i % 3)],
       NOW() - (i % 365) * INTERVAL '1 day'
FROM generate_series(1,500000) AS i;
ANALYZE equipment;

INSERT INTO auth_tokens (token_hash, user_id, expires_at)
SELECT md5('token-' || i) || md5('lab16-' || i), 1 + (i % 3), NOW() + INTERVAL '1 day'
FROM generate_series(1,100000) AS i;

INSERT INTO report_requests (user_id, status, error)
SELECT CASE WHEN i % 1000 = 0 THEN 1 ELSE 2 + i % 2 END, 'failed', 'Учебные данные'
FROM generate_series(1,100000) AS i;

INSERT INTO ai_jobs (user_id, kind, entity_id, status, error)
SELECT CASE WHEN i % 1000 = 0 THEN 1 ELSE 2 + i % 2 END, 'category_summary', 1, 'failed', 'Учебные данные'
FROM generate_series(1,100000) AS i;

ANALYZE auth_tokens;
ANALYZE report_requests;
ANALYZE ai_jobs;
