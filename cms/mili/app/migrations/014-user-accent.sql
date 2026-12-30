-- Each account may also choose the admin's colours (配色: the menu, the buttons, the links) for itself; '' follows
-- 配置 › 基础配置. ui_accent: one of UI_ACCENTS (mili/app/admin/config.php), such as navy or teal.
ALTER TABLE users ADD COLUMN ui_accent TEXT NOT NULL DEFAULT '';
