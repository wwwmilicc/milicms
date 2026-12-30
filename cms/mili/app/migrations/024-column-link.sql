-- 跳转链接 of a column (修改栏目): where it leads instead of to its own page; '' for nowhere else (column_jumps(), app/addresses.php).
ALTER TABLE columns ADD COLUMN link TEXT NOT NULL DEFAULT '';
