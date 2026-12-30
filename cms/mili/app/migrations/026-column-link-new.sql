-- How the 跳转链接 of a column opens (修改栏目): 0 in the page the visitor is on, 1 in a new one (link! of render.php).
ALTER TABLE columns ADD COLUMN link_new INTEGER NOT NULL DEFAULT 0;
