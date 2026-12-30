-- 列表设置: how many entries a page of a paged list ({list page}) shows (每页条数, 0: not set) and in which order lists are
-- (列表排序, a key of LIST_ORDERS, '': not set). A column's own win over its model's; neither set, the template decides.
-- users.list_lang: 显示语言, the language of the site the account's lists of the admin show titles and column names in.
ALTER TABLE models ADD COLUMN per_page INTEGER NOT NULL DEFAULT 0;
ALTER TABLE models ADD COLUMN list_order TEXT NOT NULL DEFAULT '';
ALTER TABLE columns ADD COLUMN per_page INTEGER NOT NULL DEFAULT 0;
ALTER TABLE columns ADD COLUMN list_order TEXT NOT NULL DEFAULT '';
ALTER TABLE users ADD COLUMN list_lang TEXT NOT NULL DEFAULT '';

-- The templates by their names: the plain page of a single page is page, no longer single; the pages of the news are
-- newslist and news.
UPDATE models SET list_template = 'page' WHERE list_template = 'single';
UPDATE models SET item_template = 'page' WHERE item_template = 'single';
UPDATE models SET list_template = 'newslist' WHERE key = 'news' AND kind = 'list' AND list_template IN ('', 'list');
UPDATE models SET item_template = 'news' WHERE key = 'news' AND kind = 'list' AND item_template IN ('', 'item');
UPDATE columns SET list_template = 'page' WHERE list_template = 'single';
UPDATE columns SET item_template = 'page' WHERE item_template = 'single';
UPDATE entries SET template = 'page' WHERE template = 'single';

-- The editor takes pictures and videos too.
UPDATE model_fields SET help = '可以写文字、小标题和列表，插入图片、表格和视频。' WHERE help = '可以用段落、小标题、列表、加粗、链接和表格。不填就显示“产品说明即将更新”。';
