-- Phase 6: single pages, and the fields of every model edited in the admin (内容模型).
-- The model 单页 (code page) for pages such as About us: a column of this model is itself the page, and its content
-- is the one entry in it. Like every model, it has a title in every language; the content is rich text.
INSERT INTO models (key, name, kind, sort) VALUES ('page', '单页', 'single', (SELECT coalesce(max(sort), 0) + 1 FROM models));
INSERT INTO model_fields (model_id, key, name, type, lang_mode, required, sort) VALUES
  ((SELECT id FROM models WHERE key = 'page'), 'title', '标题', 'text', 'each', 1, 0),
  ((SELECT id FROM models WHERE key = 'page'), 'content', '内容', 'richtext', 'each', 0, 1);

-- The hints of the old product editor become the help texts of the product's fields, which the editor of every
-- model shows under each field.
UPDATE model_fields SET help = '不填就显示大类的简介。要填就每种语言都填。'
  WHERE key = 'intro' AND model_id = (SELECT id FROM models WHERE key = 'product');
UPDATE model_fields SET help = '可以用段落、小标题、列表、加粗、链接和表格。不填就显示“产品说明即将更新”。'
  WHERE key = 'details' AND model_id = (SELECT id FROM models WHERE key = 'product');
UPDATE model_fields SET help = '第一张是主图。'
  WHERE key = 'photos' AND model_id = (SELECT id FROM models WHERE key = 'product');

-- The title comes first in every model: the fields after it are reordered among themselves.
UPDATE model_fields SET sort = -1 WHERE key = 'title';
