-- 标签 with a type and a description (标签 › 新增标签). A text (单行文本, 多行文本,
-- 编辑器) is written in every language and stays in ui_strings. A 时间, 开关, 图片 or 附件 is one value for every
-- language and is kept here: value holds a date or a switch, media_id the photo or the file. A label with no row here
-- is a 多行文本, as every label was before.
CREATE TABLE labels (
  key TEXT PRIMARY KEY,
  type TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  value TEXT NOT NULL DEFAULT '',
  media_id INTEGER REFERENCES media (id)
);
