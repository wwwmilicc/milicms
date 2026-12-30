-- 用户管理 can switch an account off without deleting it: it cannot sign in, and a session it has open ends.
ALTER TABLE users ADD COLUMN disabled INTEGER NOT NULL DEFAULT 0;
-- 系统日志 shows which browser and system each event came from, as the browser named itself (its User-Agent).
ALTER TABLE logs ADD COLUMN agent TEXT NOT NULL DEFAULT '';
