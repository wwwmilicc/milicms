-- Label clean-up (plan §18, 2026-12-01). Of the 108 labels the MAISOM site had, only the texts of its own stay labels
-- (the hero, the heading of the home product categories, the OEM band). The others move to what the CMS already has:
-- - the texts 站点信息 and 公司信息 edited become settings per language ("title.en"), as keywords are;
-- - what repeated the products column (its name three times, its intro) is the column's;
-- - about us, our service, work with us and contact become single pages without a page of their own, shown on the
--   home page, and the menu is made of the columns;
-- - the interface words of the theme (buttons, form, menu, photo viewer) are the theme's, in template/maisom/lang/.
-- Only texts are moved; the one dropped is the search description of the products page, which now uses the column's
-- intro like every other column. Plain SQL that SQLITE_MIN (app/db.php) runs.

-- 1. 站点信息 and 公司信息: one setting per language.
INSERT OR IGNORE INTO settings (key, value)
  SELECT CASE key
      WHEN 'meta.home.title' THEN 'title'
      WHEN 'meta.home.description' THEN 'description'
      WHEN 'footer.tagline' THEN 'tagline'
      WHEN 'footer.rights' THEN 'copyright'
      WHEN 'footer.company' THEN 'company.name'
      ELSE 'company.address'
    END || '.' || lang, value
  FROM ui_strings
  WHERE key IN ('meta.home.title', 'meta.home.description', 'footer.tagline', 'footer.rights', 'footer.company', 'footer.address');

-- 2. The intro of the products page is the products column's, where it has none yet.
UPDATE column_i18n SET intro = (SELECT value FROM ui_strings WHERE key = 'products.intro' AND lang = column_i18n.lang)
  WHERE intro = ''
    AND column_id = (SELECT id FROM columns WHERE slug = 'products' AND parent_id IS NULL)
    AND EXISTS (SELECT 1 FROM ui_strings WHERE key = 'products.intro' AND lang = column_i18n.lang);

-- 3. The single pages, last among the top columns in this order. Each one is made only where its labels are there and
-- its address is free; only the labels of a page that was made are deleted below.
CREATE TEMP TABLE new_page (slug TEXT, nav TEXT, title TEXT, intro TEXT, sort INTEGER);
INSERT INTO new_page VALUES
  ('about', 'nav.about', 'about.title', 'about.sub', 1),
  ('service', 'nav.service', 'service.title', 'service.sub', 2),
  ('work-with-us', 'nav.work', 'work.title', 'work.sub', 3),
  ('contact', 'nav.contact', 'nav.contact', '', 4);
DELETE FROM new_page
  WHERE NOT EXISTS (SELECT 1 FROM ui_strings WHERE key = new_page.nav)
    OR NOT EXISTS (SELECT 1 FROM ui_strings WHERE key = new_page.title)
    OR EXISTS (SELECT 1 FROM columns WHERE slug = new_page.slug)
    OR EXISTS (SELECT 1 FROM entries WHERE slug = new_page.slug)
    OR NOT EXISTS (SELECT 1 FROM models WHERE key = 'page' AND kind = 'single');
UPDATE new_page SET sort = sort + (SELECT coalesce(max(sort), -1) FROM columns WHERE parent_id IS NULL);

INSERT INTO columns (parent_id, model_id, slug, sort, is_page, in_nav)
  SELECT NULL, (SELECT id FROM models WHERE key = 'page'), slug, sort, 0, 1 FROM new_page ORDER BY sort;
-- Named as the menu was; the line under the heading is the intro.
INSERT INTO column_i18n (column_id, lang, name, intro)
  SELECT c.id, s.lang, s.value, coalesce((SELECT value FROM ui_strings WHERE key = p.intro AND lang = s.lang), '')
  FROM new_page p JOIN columns c ON c.slug = p.slug JOIN ui_strings s ON s.key = p.nav;
INSERT INTO entries (column_id, slug, status, created_at, updated_at)
  SELECT c.id, p.slug, 'published', strftime('%Y-%m-%dT%H:%M:%SZ', 'now'), strftime('%Y-%m-%dT%H:%M:%SZ', 'now')
  FROM new_page p JOIN columns c ON c.slug = p.slug;
INSERT INTO entry_values (entry_id, field_id, lang, value)
  SELECT e.id, f.id, s.lang, s.value
  FROM new_page p JOIN entries e ON e.slug = p.slug JOIN ui_strings s ON s.key = p.title
    JOIN model_fields f ON f.key = 'title' AND f.model_id = (SELECT id FROM models WHERE key = 'page');

-- The content: about us is its paragraphs, then its facts as a list; our service is a list of its four points. The
-- bold start of an item is its title, as the theme shows it. Label texts are plain, so they are escaped for HTML.
CREATE TEMP TABLE label_html AS
  SELECT key, lang, replace(replace(replace(value, '&', '&amp;'), '<', '&lt;'), '>', '&gt;') AS html FROM ui_strings;
INSERT INTO entry_values (entry_id, field_id, lang, value)
  SELECT e.id, f.id, h.lang,
    '<p>' || h.p1 || '</p>' || char(10) || '<p>' || h.p2 || '</p>' || char(10) || '<p>' || h.p3 || '</p>' || char(10)
      || '<p>' || h.p4 || '</p>' || char(10) || '<ul><li><strong>' || h.l1 || '</strong> ' || h.f1 || '</li>' || char(10)
      || '<li><strong>' || h.l2 || '</strong> ' || h.f2 || '</li>' || char(10)
      || '<li><strong>' || h.l3 || '</strong> ' || h.f3 || '</li>' || char(10) || '</ul>'
  FROM (SELECT lang,
      coalesce(max(CASE key WHEN 'about.p1' THEN html END), '') AS p1,
      coalesce(max(CASE key WHEN 'about.p2' THEN html END), '') AS p2,
      coalesce(max(CASE key WHEN 'about.p3' THEN html END), '') AS p3,
      coalesce(max(CASE key WHEN 'about.p4' THEN html END), '') AS p4,
      coalesce(max(CASE key WHEN 'about.fact1Label' THEN html END), '') AS l1,
      coalesce(max(CASE key WHEN 'about.fact1' THEN html END), '') AS f1,
      coalesce(max(CASE key WHEN 'about.fact2Label' THEN html END), '') AS l2,
      coalesce(max(CASE key WHEN 'about.fact2' THEN html END), '') AS f2,
      coalesce(max(CASE key WHEN 'about.fact3Label' THEN html END), '') AS l3,
      coalesce(max(CASE key WHEN 'about.fact3' THEN html END), '') AS f3
    FROM label_html WHERE key LIKE 'about.%' GROUP BY lang HAVING max(key = 'about.p1')) h
  JOIN new_page p ON p.slug = 'about' JOIN entries e ON e.slug = p.slug
  JOIN model_fields f ON f.key = 'content' AND f.model_id = (SELECT id FROM models WHERE key = 'page');
INSERT INTO entry_values (entry_id, field_id, lang, value)
  SELECT e.id, f.id, h.lang,
    '<ul><li><strong>' || h.t1 || '</strong> ' || h.d1 || '</li>' || char(10)
      || '<li><strong>' || h.t2 || '</strong> ' || h.d2 || '</li>' || char(10)
      || '<li><strong>' || h.t3 || '</strong> ' || h.d3 || '</li>' || char(10)
      || '<li><strong>' || h.t4 || '</strong> ' || h.d4 || '</li>' || char(10) || '</ul>'
  FROM (SELECT lang,
      coalesce(max(CASE key WHEN 'service.range.title' THEN html END), '') AS t1,
      coalesce(max(CASE key WHEN 'service.range.desc' THEN html END), '') AS d1,
      coalesce(max(CASE key WHEN 'service.materials.title' THEN html END), '') AS t2,
      coalesce(max(CASE key WHEN 'service.materials.desc' THEN html END), '') AS d2,
      coalesce(max(CASE key WHEN 'service.support.title' THEN html END), '') AS t3,
      coalesce(max(CASE key WHEN 'service.support.desc' THEN html END), '') AS d3,
      coalesce(max(CASE key WHEN 'service.payments.title' THEN html END), '') AS t4,
      coalesce(max(CASE key WHEN 'service.payments.desc' THEN html END), '') AS d4
    FROM label_html WHERE key LIKE 'service.%' GROUP BY lang HAVING max(key = 'service.range.title')) h
  JOIN new_page p ON p.slug = 'service' JOIN entries e ON e.slug = p.slug
  JOIN model_fields f ON f.key = 'content' AND f.model_id = (SELECT id FROM models WHERE key = 'page');

-- 4. The photo of about us, set in 站点信息 until now, is the cover of its column.
UPDATE columns SET cover_media_id = (SELECT m.id FROM media m JOIN settings s ON s.value = m.file WHERE s.key = 'image.about')
  WHERE slug = 'about' AND cover_media_id IS NULL AND slug IN (SELECT slug FROM new_page);
DELETE FROM settings WHERE key = 'image.about' AND EXISTS (SELECT 1 FROM columns WHERE slug = 'about' AND cover_media_id IS NOT NULL);

-- 5. The labels that moved: to the settings, the products column, the single pages that were made, and the theme's
-- own words (template/maisom/lang/*.json has the same texts). A label kept with a theme word's key would win over it.
DELETE FROM ui_strings WHERE key IN (
  'meta.home.title', 'meta.home.description', 'footer.tagline', 'footer.rights', 'footer.company', 'footer.address',
  'nav.products', 'products.title', 'category.products', 'products.intro', 'meta.products.description',
  'nav.inquiry', 'nav.seeAll', 'nav.menu', 'nav.showCategories', 'nav.skip', 'nav.language',
  'hero.ctaProducts', 'hero.ctaInquiry', 'hero.pause', 'hero.play', 'common.explore', 'common.viewAll', 'common.soon',
  'work.direct', 'contact.email', 'contact.whatsapp', 'contact.person', 'contact.phone', 'contact.mobile', 'contact.fax',
  'contact.qq', 'contact.wechat', 'contact.postcode', 'contact.license',
  'form.name', 'form.email', 'form.company', 'form.country', 'form.phone', 'form.product', 'form.productPlaceholder',
  'form.productOther', 'form.message', 'form.required', 'form.privacy', 'form.submit', 'form.sending', 'form.success',
  'form.error', 'oem.cta', 'footer.productsHeading', 'footer.companyHeading', 'footer.follow', 'footer.links',
  'category.home', 'category.breadcrumb', 'category.inquire', 'category.imageAlt', 'category.soon',
  'product.specs', 'product.tbc', 'product.details', 'product.detailsSoon', 'product.photos', 'product.showImage',
  'product.zoom', 'product.close', 'product.prev', 'product.next');
DELETE FROM ui_strings WHERE key IN ('nav.about', 'about.title', 'about.sub', 'about.p1', 'about.p2', 'about.p3', 'about.p4',
    'about.fact1Label', 'about.fact1', 'about.fact2Label', 'about.fact2', 'about.fact3Label', 'about.fact3')
  AND EXISTS (SELECT 1 FROM new_page WHERE slug = 'about');
DELETE FROM ui_strings WHERE key IN ('nav.service', 'service.title', 'service.sub', 'service.range.title', 'service.range.desc',
    'service.materials.title', 'service.materials.desc', 'service.support.title', 'service.support.desc',
    'service.payments.title', 'service.payments.desc')
  AND EXISTS (SELECT 1 FROM new_page WHERE slug = 'service');
DELETE FROM ui_strings WHERE key IN ('nav.work', 'work.eyebrow', 'work.title', 'work.sub')
  AND EXISTS (SELECT 1 FROM new_page WHERE slug = 'work-with-us');
DELETE FROM ui_strings WHERE key = 'nav.contact' AND EXISTS (SELECT 1 FROM new_page WHERE slug = 'contact');

-- 6. The labels that stay say where they show, now that the 标签 page has no fixed group names.
INSERT OR IGNORE INTO labels (key, type, description)
  SELECT k.key, k.type, k.description
  FROM (SELECT 'hero.eyebrow' AS key, 'text' AS type, '首页大图区：标题上方的小字' AS description
    UNION ALL SELECT 'hero.titleBefore', 'text', '首页大图区：大标题的前半句'
    UNION ALL SELECT 'hero.titleEm', 'text', '首页大图区：大标题里强调的词'
    UNION ALL SELECT 'hero.titleAfter', 'text', '首页大图区：大标题的后半句'
    UNION ALL SELECT 'hero.lead', 'textarea', '首页大图区：大标题下面的一段话'
    UNION ALL SELECT 'cats.title', 'text', '首页产品分类区：标题'
    UNION ALL SELECT 'cats.sub', 'text', '首页产品分类区：标题下面的一句话'
    UNION ALL SELECT 'oem.eyebrow', 'text', '产品页底部 OEM 横幅：标题上方的小字'
    UNION ALL SELECT 'oem.title', 'text', '产品页底部 OEM 横幅：标题') k
  WHERE EXISTS (SELECT 1 FROM ui_strings WHERE key = k.key);

DROP TABLE new_page;
DROP TABLE label_html;
