-- Phase 5: content in generic tables, so the admin can define kinds of content without changing the database.
-- A model is a kind of content and its fields (product, news, case study). Columns are the tree of the site (the
-- product overview, its categories and subcategories). An entry is one piece of content in a column, with a page of
-- its own; the value of each of its fields is a row of entry_values. Defining a model or a field adds rows only:
-- the admin never creates or alters a table, so the codes of models and fields never reach SQL.
-- The second half moves the product catalogue of schema 2 into these tables and drops the old ones.

CREATE TABLE models (
  id INTEGER PRIMARY KEY,
  key TEXT NOT NULL UNIQUE,            -- the code templates use, such as product
  name TEXT NOT NULL,                  -- in the admin, such as 产品
  kind TEXT NOT NULL CHECK (kind IN ('list', 'single')),  -- list: entries with a page each; single: the column is the page
  sort INTEGER NOT NULL DEFAULT 0
);

-- Every model has a field title (the name of an entry, in every language); the admin adds the others.
CREATE TABLE model_fields (
  id INTEGER PRIMARY KEY,
  model_id INTEGER NOT NULL REFERENCES models (id) ON DELETE CASCADE,
  key TEXT NOT NULL,                   -- the code templates use: a lowercase letter, then lowercase letters, digits or _
  name TEXT NOT NULL,                  -- in the admin, such as 产品说明
  type TEXT NOT NULL CHECK (type IN ('text', 'textarea', 'richtext', 'number', 'date', 'url', 'select', 'switch', 'image', 'images')),
  lang_mode TEXT NOT NULL DEFAULT 'each' CHECK (lang_mode IN ('each', 'shared', 'either')),  -- per language, one for all, or the entry chooses
  required INTEGER NOT NULL DEFAULT 0 CHECK (required IN (0, 1)),
  grp TEXT NOT NULL DEFAULT '',        -- a group a template lists as a whole, such as specs
  help TEXT NOT NULL DEFAULT '',       -- shown under the field in the admin
  options TEXT NOT NULL DEFAULT '{}',  -- JSON: the choices of a select, the size of an image
  sort INTEGER NOT NULL DEFAULT 0,
  UNIQUE (model_id, key)
);

-- The name of a field on the site in each language, such as the row heading of the specification table.
CREATE TABLE field_i18n (
  field_id INTEGER NOT NULL REFERENCES model_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  label TEXT NOT NULL,
  PRIMARY KEY (field_id, lang)
);

CREATE TABLE columns (
  id INTEGER PRIMARY KEY,
  parent_id INTEGER REFERENCES columns (id) ON DELETE RESTRICT,
  model_id INTEGER NOT NULL REFERENCES models (id) ON DELETE RESTRICT,
  slug TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0,
  is_page INTEGER NOT NULL DEFAULT 1 CHECK (is_page IN (0, 1)),  -- 0: only groups its entries, has no page and no part in the URL
  in_nav INTEGER NOT NULL DEFAULT 1 CHECK (in_nav IN (0, 1)),
  list_template TEXT NOT NULL DEFAULT '',  -- its page: a file in the template's pages/, without .twig; '' is list (single for a single page)
  item_template TEXT NOT NULL DEFAULT '',  -- the page of each of its entries; '' is item
  cover_media_id INTEGER REFERENCES media (id) ON DELETE SET NULL
);
CREATE INDEX columns_parent ON columns (parent_id);

CREATE TABLE column_i18n (
  column_id INTEGER NOT NULL REFERENCES columns (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  intro TEXT NOT NULL DEFAULT '',
  PRIMARY KEY (column_id, lang)
);

CREATE TABLE entries (
  id INTEGER PRIMARY KEY,
  column_id INTEGER NOT NULL REFERENCES columns (id) ON DELETE RESTRICT,
  slug TEXT NOT NULL UNIQUE,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'published')),
  sort INTEGER NOT NULL DEFAULT 0,
  date TEXT NOT NULL DEFAULT '',       -- YYYY-MM-DD, or '' when the model does not use dates
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX entries_column ON entries (column_id);

-- lang '' is one value for every language; otherwise one row per language. A value not filled in has no row.
CREATE TABLE entry_values (
  entry_id INTEGER NOT NULL REFERENCES entries (id) ON DELETE CASCADE,
  field_id INTEGER NOT NULL REFERENCES model_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL DEFAULT '',
  value TEXT NOT NULL,
  PRIMARY KEY (entry_id, field_id, lang)
);

-- The photos of an image or images field, in order.
CREATE TABLE entry_media (
  entry_id INTEGER NOT NULL REFERENCES entries (id) ON DELETE CASCADE,
  field_id INTEGER NOT NULL REFERENCES model_fields (id) ON DELETE CASCADE,
  media_id INTEGER NOT NULL REFERENCES media (id) ON DELETE RESTRICT,
  sort INTEGER NOT NULL,
  PRIMARY KEY (entry_id, field_id, media_id)
);
CREATE INDEX entry_media_media ON entry_media (media_id);

-- The product catalogue of schema 2. The model "product": its four fields, then one field per row of the
-- specification table (group specs), with the codes made valid: lead-time becomes lead_time.
INSERT INTO models (id, key, name, kind, sort) VALUES (1, 'product', '产品', 'list', 0);
INSERT INTO model_fields (id, model_id, key, name, type, lang_mode, required, sort) VALUES
  (1, 1, 'title', '名称', 'text', 'each', 1, 0),
  (2, 1, 'intro', '简介', 'textarea', 'each', 0, 1),
  (3, 1, 'details', '产品说明', 'richtext', 'each', 0, 2),
  (4, 1, 'photos', '图片', 'images', 'shared', 0, 3);
INSERT INTO model_fields (id, model_id, key, name, type, lang_mode, grp, sort)
  SELECT s.id + 4, 1,
    substr(CASE WHEN replace(s.key, '-', '_') IN ('title', 'intro', 'details', 'photos') OR s.key GLOB '[^a-z]*'
      THEN 'spec_' ELSE '' END || replace(s.key, '-', '_'), 1, 32),
    coalesce((SELECT n.name FROM spec_field_i18n n WHERE n.field_id = s.id AND n.lang = 'zh' AND n.name <> ''),
      (SELECT n.name FROM spec_field_i18n n JOIN languages l ON l.code = n.lang WHERE n.field_id = s.id AND l.is_default = 1 AND n.name <> ''), s.key),
    'text', 'either', 'specs', 10 + s.sort
  FROM spec_fields s;
INSERT INTO field_i18n (field_id, lang, label) SELECT field_id + 4, lang, name FROM spec_field_i18n;

-- The product overview is the top column; the categories are pages below it; the subcategories only group products.
INSERT INTO columns (id, parent_id, model_id, slug, sort, is_page, list_template, item_template)
  SELECT coalesce(max(id), 0) + 1, NULL, 1, 'products', 0, 1, 'products', 'product' FROM categories;
INSERT INTO column_i18n (column_id, lang, name)
  SELECT (SELECT id FROM columns WHERE slug = 'products'), lang, value FROM ui_strings WHERE key = 'products.title';
INSERT INTO columns (id, parent_id, model_id, slug, sort, is_page, list_template, item_template, cover_media_id)
  SELECT id, coalesce(parent_id, (SELECT id FROM columns WHERE slug = 'products')), 1, slug, sort,
    parent_id IS NULL, CASE WHEN parent_id IS NULL THEN 'category' ELSE '' END, 'product', cover_media_id
  FROM categories;
INSERT INTO column_i18n (column_id, lang, name, intro) SELECT category_id, lang, name, intro FROM category_i18n;

INSERT INTO entries (id, column_id, slug, status, sort, created_at, updated_at)
  SELECT id, category_id, slug, status, sort, updated_at, updated_at FROM products;
INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT product_id, 1, lang, name FROM product_i18n WHERE name <> '';
INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT product_id, 2, lang, intro FROM product_i18n WHERE intro <> '';
INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT product_id, 3, lang, details FROM product_i18n WHERE details <> '';
INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT product_id, field_id + 4, lang, value FROM product_specs WHERE value <> '';
INSERT INTO entry_media (entry_id, field_id, media_id, sort) SELECT product_id, 4, media_id, sort FROM product_media;

-- Children first. A subcategory's parent is cleared first: a RESTRICT key would stop the implicit delete of DROP TABLE.
DROP TABLE product_media;
DROP TABLE product_specs;
DROP TABLE product_i18n;
DROP TABLE products;
DROP TABLE category_i18n;
UPDATE categories SET parent_id = NULL;
DROP TABLE categories;
DROP TABLE spec_field_i18n;
DROP TABLE spec_fields;
