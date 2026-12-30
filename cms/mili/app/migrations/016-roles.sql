-- 角色 (用户 › 角色, plan §21): what an account may open in the admin, by the menu at the left. menus: the groups
-- (一级: content, site, system) and pages (二级: columns, entries, …, the routes of ADMIN_MENU in mili/app/admin/core.php)
-- the role may open, separated by commas; a group stands for every page in it, also one added later; * is everything.
-- 管理员 (id 1) may do everything and cannot be changed or deleted, so someone can always manage the accounts. Every
-- account there was keeps doing everything; 普通用户 may open 内容 and 网站, not 系统.
CREATE TABLE roles (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL UNIQUE,
  menus TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
INSERT INTO roles (id, name, menus, created_at) VALUES
  (1, '管理员', '*', strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
  (2, '普通用户', 'content,site', strftime('%Y-%m-%dT%H:%M:%SZ', 'now'));
ALTER TABLE users ADD COLUMN role_id INTEGER NOT NULL DEFAULT 1;
