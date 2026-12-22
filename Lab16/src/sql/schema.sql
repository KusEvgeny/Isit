SET client_min_messages = warning;
DROP TABLE IF EXISTS ai_jobs, events_big, events, notifications, report_requests, auth_tokens, equipment, categories, employees CASCADE;
CREATE TABLE employees (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    role VARCHAR(20) NOT NULL DEFAULT 'user' CHECK (role IN ('manager','user')),
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);
CREATE TABLE categories (
    id SERIAL PRIMARY KEY,
    title VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);
CREATE TABLE equipment (
    id SERIAL PRIMARY KEY,
    category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE RESTRICT,
    employee_id INTEGER REFERENCES employees(id) ON DELETE SET NULL,
    inventory_number VARCHAR(50) NOT NULL UNIQUE,
    title VARCHAR(200) NOT NULL CHECK (char_length(title) >= 3),
    description TEXT NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'in_use' CHECK (status IN ('in_use','in_repair','archived')),
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);
CREATE TABLE auth_tokens (
    token_hash CHAR(64) PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    expires_at TIMESTAMPTZ NOT NULL
);
CREATE TABLE notifications (
    id SERIAL PRIMARY KEY,
    job_id VARCHAR(32) NOT NULL,
    user_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    equipment_id INTEGER REFERENCES equipment(id) ON DELETE SET NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE(job_id,user_id)
);
CREATE TABLE report_requests (
    id SERIAL PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    status VARCHAR(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','processing','done','failed')),
    file_name VARCHAR(100),
    rows_count INTEGER,
    error TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    finished_at TIMESTAMP
);
CREATE INDEX idx_equipment_category_id ON equipment(category_id);
CREATE INDEX idx_equipment_employee_id ON equipment(employee_id);
CREATE INDEX idx_auth_tokens_user_id ON auth_tokens(user_id);
CREATE INDEX idx_notifications_user_id ON notifications(user_id);

CREATE TABLE events (
    id           BIGSERIAL PRIMARY KEY,
    occurred_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    type         VARCHAR(40) NOT NULL,
    category     VARCHAR(20) NOT NULL CHECK (category IN ('auth', 'data', 'system', 'search', 'ai')),
    user_id      INTEGER REFERENCES employees (id) ON DELETE SET NULL,
    entity_type  VARCHAR(30),
    entity_id    INTEGER,
    description  TEXT NOT NULL,
    details      JSONB NOT NULL DEFAULT '{}',
    ip           VARCHAR(45),
    request_id   VARCHAR(16)
);

CREATE INDEX idx_events_occurred_at ON events (occurred_at);
CREATE INDEX idx_events_type_time ON events (type, occurred_at);
CREATE INDEX idx_events_user_id ON events (user_id);

CREATE TABLE ai_jobs (
    id           SERIAL PRIMARY KEY,
    user_id      INTEGER NOT NULL REFERENCES employees (id) ON DELETE CASCADE,
    kind         VARCHAR(30) NOT NULL,
    entity_id    INTEGER,
    status       VARCHAR(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'processing', 'done', 'failed')),
    result       TEXT,
    error        TEXT,
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    finished_at  TIMESTAMP
);


CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE INDEX idx_equipment_title_trgm ON equipment USING gin (title gin_trgm_ops);
CREATE INDEX idx_equipment_created_at ON equipment (created_at, id);
CREATE INDEX idx_auth_tokens_expires_at ON auth_tokens (expires_at);
CREATE INDEX idx_report_requests_user_id ON report_requests (user_id);
CREATE INDEX idx_ai_jobs_user_id ON ai_jobs (user_id);
