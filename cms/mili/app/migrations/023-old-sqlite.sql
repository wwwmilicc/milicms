-- The SQLite of hosts with CentOS 7 (SQLITE_MIN, app/db.php) knows no index of a part of a table, and refuses a database
-- that has one. The only default language is what 语言 › 设为默认 and a restore see to.
DROP INDEX IF EXISTS languages_one_default;
DROP INDEX IF EXISTS entries_publish_at;
CREATE INDEX entries_publish_at ON entries (publish_at);
