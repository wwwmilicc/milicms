-- Each account may choose the admin's look and language for itself (the icons at the top right); '' follows
-- 系统配置 › 基础配置. ui_theme: light, dark or auto (as the computer is set); ui_lang: zh or en.
ALTER TABLE users ADD COLUMN ui_theme TEXT NOT NULL DEFAULT '';
ALTER TABLE users ADD COLUMN ui_lang TEXT NOT NULL DEFAULT '';
