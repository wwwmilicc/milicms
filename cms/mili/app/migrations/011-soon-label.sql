-- A product subcategory with no products yet says so: the MAISOM theme shows this label there, beside the
-- subcategory's cover when it has one (栏目 › 封面), instead of common.soon, which is about missing photos.
INSERT OR IGNORE INTO ui_strings (key, lang, value)
  SELECT k.key, l.code, CASE l.code WHEN 'zh' THEN k.zh WHEN 'fr' THEN k.fr ELSE k.en END FROM (
    SELECT 'category.soon' AS key, 'Products coming soon' AS en, 'Produits bientôt disponibles' AS fr, '产品即将推出' AS zh
  ) k, languages l;
