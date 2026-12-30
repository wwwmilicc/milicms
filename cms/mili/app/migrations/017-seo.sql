-- SEO (plan §26.15): what search engines and share cards show for the page of a column or of an entry, in each
-- language, when it should not be what the page template writes. title takes the place of the whole <title>,
-- description of the page's description; keywords not filled in are those of the columns above, then the site's.
-- Empty is the template's. The share image of a page is its own photo, else 站点信息 › 分享图片 (the setting image.share).
ALTER TABLE column_i18n ADD COLUMN seo_title TEXT NOT NULL DEFAULT '';
ALTER TABLE column_i18n ADD COLUMN seo_keywords TEXT NOT NULL DEFAULT '';
ALTER TABLE column_i18n ADD COLUMN seo_description TEXT NOT NULL DEFAULT '';

-- A row only for a language with something filled in.
CREATE TABLE entry_seo (
  entry_id INTEGER NOT NULL REFERENCES entries (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  title TEXT NOT NULL DEFAULT '',
  keywords TEXT NOT NULL DEFAULT '',
  description TEXT NOT NULL DEFAULT '',
  PRIMARY KEY (entry_id, lang)
);
