DROP TABLE IF EXISTS ai_jobs;
DROP TABLE IF EXISTS events_big;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS notifications, report_requests CASCADE;
DROP TABLE IF EXISTS auth_tokens CASCADE;
DROP TABLE IF EXISTS bookings CASCADE;
DROP TABLE IF EXISTS areas CASCADE;
DROP TABLE IF EXISTS users CASCADE;

CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    role VARCHAR(20) NOT NULL DEFAULT 'user' CHECK (role IN ('manager', 'user')),
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE areas (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    description TEXT,
    area_type VARCHAR(50) NOT NULL DEFAULT 'universal' CHECK (area_type IN ('football', 'basketball', 'tennis', 'universal')),
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE bookings (
    id SERIAL PRIMARY KEY,
    area_id INTEGER NOT NULL REFERENCES areas(id) ON DELETE RESTRICT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    description TEXT NOT NULL DEFAULT '',
    title VARCHAR(200) NOT NULL CHECK (char_length(title) >= 3),
    status VARCHAR(20) NOT NULL DEFAULT 'new' CHECK (status IN ('new', 'confirmed', 'cancelled')),
    priority VARCHAR(10) NOT NULL DEFAULT 'medium' CHECK (priority IN ('low', 'medium', 'high')),
    due_date DATE,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE auth_tokens (
    token_hash VARCHAR(64) PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    expires_at TIMESTAMPTZ NOT NULL
);

-- Уведомления участникам. Их создаёт фоновая задача (воркер), а не обработчик запроса.
-- job_id — номер задачи в очереди. Пара (job_id, user_id) уникальна: если воркер упал после записи и задачу выполнили повторно,
-- второго такого же уведомления не появится (идемпотентность: повтор безопасен).
CREATE TABLE notifications (
    id          SERIAL PRIMARY KEY,
    job_id      VARCHAR(32) NOT NULL,
    user_id     INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    booking_id     INTEGER REFERENCES bookings (id) ON DELETE SET NULL,
    message     TEXT NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (job_id, user_id)
);

-- Заявки на отчёт. Строку создаёт обработчик запроса (статус queued), а заполняет воркер: processing, затем done или failed.
CREATE TABLE report_requests (
    id           SERIAL PRIMARY KEY,
    user_id      INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    status       VARCHAR(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'processing', 'done', 'failed')),
    file_name    VARCHAR(100),
    rows_count   INTEGER,
    error        TEXT,
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    finished_at  TIMESTAMP
);

CREATE INDEX idx_notifications_user_id ON notifications (user_id);

CREATE TABLE events (
    id           BIGSERIAL PRIMARY KEY,
    occurred_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    type         VARCHAR(40) NOT NULL,
    category     VARCHAR(20) NOT NULL CHECK (category IN ('auth', 'data', 'system', 'search', 'ai')),
    user_id      INTEGER REFERENCES users (id) ON DELETE SET NULL,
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
    user_id      INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    kind         VARCHAR(30) NOT NULL,
    entity_id    INTEGER,
    status       VARCHAR(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'processing', 'done', 'failed')),
    result       TEXT,
    error        TEXT,
    created_at   TIMESTAMP NOT NULL DEFAULT NOW(),
    finished_at  TIMESTAMP
);

CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE INDEX idx_bookings_area_id ON bookings(area_id,id);
CREATE INDEX idx_bookings_date ON bookings(due_date,id);
CREATE INDEX idx_bookings_title ON bookings USING gin(title gin_trgm_ops);
CREATE INDEX idx_bookings_user ON bookings(user_id);
CREATE INDEX idx_bookings_status_date ON bookings(status,due_date,id);
