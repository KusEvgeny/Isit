SELECT setseed(0.37);

WITH new_categories AS (
    INSERT INTO categories (title, description)
    SELECT 'Техника ' || (ARRAY['Альфа','Бета','Гамма','Дельта','Омега','Орион','Сириус','Вега','Атлас','Титан'])[1 + (i - 1) % 10] || ' ' || i,
           'Категория оборудования для проверки поиска'
    FROM generate_series(1,30) AS i
    RETURNING id
), category_ids AS (
    SELECT array_agg(id) AS ids FROM new_categories
), words AS (
    SELECT ARRAY['Лазерный','Цветной','Офисный','Сетевой','Компактный','Многофункциональный','Портативный','Новый'] AS adjs,
           ARRAY['принтер','монитор','компьютер','сканер','ноутбук','проектор','сервер','копир'] AS nouns,
           ARRAY['для бухгалтерии','для отдела кадров','для переговорной','для приёмной','для архива','для руководителя'] AS tails,
           ARRAY['Требуется заменить картридж и проверить качество печати.',
                 'Оборудование установлено в кабинете сотрудника.',
                 'Подключение к локальной сети и настройка доступа.',
                 'Необходимо выполнить профилактику и очистку системы охлаждения.',
                 'Устройство используется для работы с документами.',
                 'Плановая диагностика и обслуживание в сервисном центре.'] AS notes
), numbered AS (
    SELECT i, random() AS r0, random() AS r1, random() AS r2, random() AS r3, random() AS r4, random() AS r5
    FROM generate_series(1,:count) AS g(i)
)
INSERT INTO equipment (category_id,employee_id,inventory_number,title,description,status,created_at)
SELECT c.ids[1 + floor(n.r0 * cardinality(c.ids))::int],
       1 + floor(n.r1 * 3)::int,
       'LOAD-' || lpad((coalesce((SELECT max(id) FROM equipment),0) + n.i)::text,10,'0'),
       w.adjs[1 + floor(n.r2 * 8)::int] || ' ' || w.nouns[1 + floor(n.r3 * 8)::int] || ' ' || w.tails[1 + floor(n.r4 * 6)::int],
       w.notes[1 + floor(n.r5 * 6)::int],
       CASE WHEN n.r1 < 0.60 THEN 'in_use' WHEN n.r1 < 0.85 THEN 'in_repair' ELSE 'archived' END,
       TIMESTAMP '2025-01-01' + n.r5 * INTERVAL '640 days'
FROM numbered n, words w, category_ids c;

ANALYZE;
