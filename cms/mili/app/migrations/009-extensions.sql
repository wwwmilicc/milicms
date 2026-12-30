-- 扩展: what a theme shows besides the columns and their entries. Slides and links come in groups and a form has a
-- code, which the theme names: slides('home'), links('footer'), form('feedback'). Texts per language, one row each.

-- 轮播图片: the photos of a carousel; grp names the carousel. A title and a subtitle may be left out.
CREATE TABLE slides (
  id INTEGER PRIMARY KEY,
  grp TEXT NOT NULL,
  media_id INTEGER NOT NULL REFERENCES media (id),
  link TEXT NOT NULL DEFAULT '',       -- where a click on it goes; '' for nowhere
  sort INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE slide_i18n (
  slide_id INTEGER NOT NULL REFERENCES slides (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  title TEXT NOT NULL DEFAULT '',
  subtitle TEXT NOT NULL DEFAULT '',
  PRIMARY KEY (slide_id, lang)
);

-- 友情链接: one name for every language (usually a company's), the address, and a logo if it has one.
CREATE TABLE links (
  id INTEGER PRIMARY KEY,
  grp TEXT NOT NULL,
  name TEXT NOT NULL,
  url TEXT NOT NULL,
  media_id INTEGER REFERENCES media (id),
  sort INTEGER NOT NULL DEFAULT 0
);

-- 自定义表单: a form the site sends by e-mail through FormSubmit, as the inquiry form; its fields in order.
CREATE TABLE forms (
  id INTEGER PRIMARY KEY,
  code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL                   -- in the admin, and the subject of its e-mails
);

CREATE TABLE form_fields (
  id INTEGER PRIMARY KEY,
  form_id INTEGER NOT NULL REFERENCES forms (id) ON DELETE CASCADE,
  key TEXT NOT NULL,                   -- the name of the value in the e-mail
  type TEXT NOT NULL,                  -- text, textarea, email, tel
  required INTEGER NOT NULL DEFAULT 0,
  sort INTEGER NOT NULL DEFAULT 0,
  UNIQUE (form_id, key)
);

CREATE TABLE form_field_i18n (
  field_id INTEGER NOT NULL REFERENCES form_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  label TEXT NOT NULL DEFAULT '',
  PRIMARY KEY (field_id, lang)
);

-- The MAISOM theme lists the links of the group "footer" in its footer, under a heading, once there are any; its
-- home page arch shows the slides of the group "home" one after another, with a button to pause them.
INSERT OR IGNORE INTO ui_strings (key, lang, value)
  SELECT k.key, l.code, CASE l.code WHEN 'zh' THEN k.zh WHEN 'fr' THEN k.fr ELSE k.en END FROM (
    SELECT 'footer.links' AS key, 'Links' AS en, 'Liens' AS fr, '友情链接' AS zh
    UNION ALL SELECT 'hero.pause', 'Pause the slideshow', 'Mettre le diaporama en pause', '暂停轮播'
    UNION ALL SELECT 'hero.play', 'Play the slideshow', 'Relancer le diaporama', '继续轮播'
  ) k, languages l;
