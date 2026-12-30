-- Site content: languages, settings, interface text, categories, products, specifications and photos.
-- Texts in several languages live in the *_i18n tables, one row per language. '' means "not written yet".

CREATE TABLE languages (
  id INTEGER PRIMARY KEY,
  code TEXT NOT NULL UNIQUE,           -- en, zh, fr; also the URL folder of every language but the default one
  name TEXT NOT NULL,                  -- in the language itself, for the language menu: English, 中文, Français
  short TEXT NOT NULL,                 -- on the header button: EN, 中文, FR
  hreflang TEXT NOT NULL,              -- en, zh-Hans, fr
  html_lang TEXT NOT NULL,             -- en, zh-CN, fr
  og_locale TEXT NOT NULL,             -- en_US, zh_CN, fr_FR
  sort INTEGER NOT NULL DEFAULT 0,
  enabled INTEGER NOT NULL DEFAULT 0 CHECK (enabled IN (0, 1)),
  is_default INTEGER NOT NULL DEFAULT 0 CHECK (is_default IN (0, 1))  -- at the site root, without a URL folder; one language has it
);

-- siteUrl, email, whatsapp, formsubmitId, social.facebook, social.linkedin, social.x, social.instagram, social.youtube, social.tiktok
CREATE TABLE settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

-- Menus, buttons and the fixed text of every page; key like "nav.products".
CREATE TABLE ui_strings (
  key TEXT NOT NULL,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  value TEXT NOT NULL,
  PRIMARY KEY (key, lang)
);

-- A photo in upload/media/<file>; the site shows it at /upload/media/<file>.
CREATE TABLE media (
  id INTEGER PRIMARY KEY,
  file TEXT NOT NULL UNIQUE,
  width INTEGER,
  height INTEGER,
  size INTEGER NOT NULL,
  sha256 TEXT NOT NULL,
  created_at TEXT NOT NULL
);

-- Categories (parent_id NULL) and their subcategories (parent_id = the category).
CREATE TABLE categories (
  id INTEGER PRIMARY KEY,
  parent_id INTEGER REFERENCES categories (id) ON DELETE RESTRICT,
  slug TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0,
  cover_media_id INTEGER REFERENCES media (id) ON DELETE SET NULL
);
CREATE INDEX categories_parent ON categories (parent_id);

CREATE TABLE category_i18n (
  category_id INTEGER NOT NULL REFERENCES categories (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  intro TEXT NOT NULL DEFAULT '',      -- categories only
  PRIMARY KEY (category_id, lang)
);

CREATE TABLE products (
  id INTEGER PRIMARY KEY,
  category_id INTEGER NOT NULL REFERENCES categories (id) ON DELETE RESTRICT,  -- its subcategory
  slug TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'published')),
  updated_at TEXT NOT NULL
);
CREATE INDEX products_category ON products (category_id);

CREATE TABLE product_i18n (
  product_id INTEGER NOT NULL REFERENCES products (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  intro TEXT NOT NULL DEFAULT '',      -- '' shows the category's intro
  details TEXT NOT NULL DEFAULT '',    -- filtered HTML, one <p> per paragraph
  PRIMARY KEY (product_id, lang)
);

-- The rows of the specification table, the same on every product page.
CREATE TABLE spec_fields (
  id INTEGER PRIMARY KEY,
  key TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE spec_field_i18n (
  field_id INTEGER NOT NULL REFERENCES spec_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL,
  PRIMARY KEY (field_id, lang)
);

-- lang '' is one text for every language (a model number); otherwise one row per language. No row: "to be confirmed".
CREATE TABLE product_specs (
  product_id INTEGER NOT NULL REFERENCES products (id) ON DELETE CASCADE,
  field_id INTEGER NOT NULL REFERENCES spec_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL DEFAULT '',
  value TEXT NOT NULL,
  PRIMARY KEY (product_id, field_id, lang)
);

CREATE TABLE product_media (
  product_id INTEGER NOT NULL REFERENCES products (id) ON DELETE CASCADE,
  media_id INTEGER NOT NULL REFERENCES media (id) ON DELETE RESTRICT,
  sort INTEGER NOT NULL,
  PRIMARY KEY (product_id, media_id)
);
