-- The admin: accounts, the log of logins, changes and builds, and the admin's own state.
-- Times are UTC, like 2026-11-30T08:00:00Z, so they sort as text.

CREATE TABLE users (
  id INTEGER PRIMARY KEY,
  username TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  created_at TEXT NOT NULL,
  last_login_at TEXT
);

CREATE TABLE logs (
  id INTEGER PRIMARY KEY,
  type TEXT NOT NULL,                  -- login_ok, login_failed, login_blocked, logout, setup, password, change, build, backup
  username TEXT NOT NULL DEFAULT '',
  message TEXT NOT NULL DEFAULT '',
  ip TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE INDEX logs_type_time ON logs (type, created_at);

-- content_version: raised by every change; published_version: the content_version of the last successful build;
-- last_build: the report of the last build, as JSON. Not in settings, because every setting goes into the pages.
CREATE TABLE state (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);
