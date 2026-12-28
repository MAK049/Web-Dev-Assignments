-- Lost and Found Caseboard, Assignment 2 schema (SQLite).
-- Columns mirror the Assignment 1 case objects: id, type, name, category, location, date, contact, description, resolved.
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT NOT NULL,
    email         TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL DEFAULT 'student' CHECK (role IN ('student', 'staff')),
    created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cases (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    type        TEXT NOT NULL CHECK (type IN ('lost', 'found')),
    name        TEXT NOT NULL,
    category    TEXT NOT NULL,
    location    TEXT NOT NULL,
    date        TEXT NOT NULL,                       -- YYYY-MM-DD
    contact     TEXT NOT NULL,
    description TEXT NOT NULL,
    resolved    INTEGER NOT NULL DEFAULT 0 CHECK (resolved IN (0, 1)),
    created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_cases_type_resolved ON cases (type, resolved);
CREATE INDEX IF NOT EXISTS idx_cases_user ON cases (user_id);
