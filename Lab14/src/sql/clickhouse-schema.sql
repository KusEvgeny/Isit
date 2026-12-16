-- =====================================================================
-- Лабораторная работа №14. Таблица событий в ClickHouse (база analytics).
-- Выполняется командой php bin/clickhouse-init.php (база создаётся автоматически; повторный запуск ничего не ломает).
-- Таблица — копия журнала событий из PostgreSQL (таблица events) с одним отличием: имя и роль участника хранятся прямо в строке события.
-- В ClickHouse так принято: данные «разворачивают» заранее, чтобы запросам не приходилось соединять таблицы (JOIN), а выборки
-- читали только нужные столбцы.
--
-- Типы столбцов:
--   UInt64 / UInt32          целые числа без знака. Если участник неизвестен (ошибка до входа, неудачный вход), user_id = 0
--                            (в ClickHouse избегают NULL: столбец с NULL хранится и читается медленнее)
--   DateTime64(3, 'UTC')     дата и время с точностью до миллисекунды; хранятся в UTC
--   LowCardinality(String)   строка из небольшого набора значений (тип события, роль): ClickHouse хранит словарь значений и ссылки на него,
--                            поэтому такой столбец занимает в разы меньше места и считается быстрее обычной строки
--   String                   обычная строка (описание, JSON с дополнительными данными)
-- Знак точки с запятой в этом файле ставится только в конце запроса: по нему скрипт разбивает файл на запросы.
-- =====================================================================

CREATE TABLE IF NOT EXISTS events
(
    id           UInt64,
    occurred_at  DateTime64(3, 'UTC'),
    type         LowCardinality(String),
    category     LowCardinality(String),
    user_id      UInt32,
    user_name    LowCardinality(String),
    user_role    LowCardinality(String),
    entity_type  LowCardinality(String),
    entity_id    UInt32,
    description  String,
    details      String,
    ip           String,
    request_id   String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(occurred_at)
ORDER BY (toDate(occurred_at), type, id);
