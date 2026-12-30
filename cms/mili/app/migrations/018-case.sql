-- 案例 (plan §26.30): the menu 内容 lists the entries of each model by itself (单页内容, 产品内容, 新闻内容, 案例内容), and
-- a site starts with those four models. case has the templates cases (its list) and case (an entry); a theme without
-- them shows its generic list and item (render_pages). A site that has a model of the same code or name keeps its own;
-- news is left out as well where 文章 (article, of the starter of the theme mili until now) does its work.
INSERT INTO models (key, name, kind, list_template, item_template, sort)
  SELECT 'news', '新闻', 'list', 'list', 'item', (SELECT coalesce(max(sort), -1) + 1 FROM models)
  WHERE NOT EXISTS (SELECT 1 FROM models WHERE key IN ('news', 'article') OR name IN ('新闻', '文章'));
INSERT INTO model_fields (model_id, key, name, type, lang_mode, required, sort)
  SELECT m.id, f.column1, f.column2, f.column3, 'each', f.column4, f.column5
  FROM models m, (SELECT 'title' AS column1, '标题' AS column2, 'text' AS column3, 1 AS column4, -1 AS column5
    UNION ALL SELECT 'summary', '摘要', 'textarea', 0, 0 UNION ALL SELECT 'body', '正文', 'richtext', 0, 1) f
  WHERE m.key = 'news' AND NOT EXISTS (SELECT 1 FROM model_fields WHERE model_id = m.id);

INSERT INTO models (key, name, kind, list_template, item_template, sort)
  SELECT 'case', '案例', 'list', 'cases', 'case', (SELECT coalesce(max(sort), -1) + 1 FROM models)
  WHERE NOT EXISTS (SELECT 1 FROM models WHERE key = 'case' OR name = '案例');
INSERT INTO model_fields (model_id, key, name, type, lang_mode, required, help, sort)
  SELECT m.id, f.column1, f.column2, f.column3, f.column4, f.column5, f.column6, f.column7
  FROM models m, (SELECT 'title' AS column1, '标题' AS column2, 'text' AS column3, 'each' AS column4, 1 AS column5, '' AS column6, -1 AS column7
    UNION ALL SELECT 'summary', '摘要', 'textarea', 'each', 0, '', 0 UNION ALL SELECT 'body', '正文', 'richtext', 'each', 0, '', 1
    UNION ALL SELECT 'photos', '图片', 'images', 'shared', 0, '第一张是主图。', 2) f
  WHERE m.key = 'case' AND NOT EXISTS (SELECT 1 FROM model_fields WHERE model_id = m.id);

-- 标签 and 扩展 moved from the group 内容 to 网站. A role that has one of the two groups, not both, opens what it did:
-- with 内容 it keeps them by name, with 网站 it gets the pages 网站 had, by name, and not these two.
UPDATE roles SET menus = trim(replace(',' || menus || ',', ',site,', ',settings,columns,models,themes,'), ',')
  WHERE instr(',' || menus || ',', ',site,') AND NOT instr(',' || menus || ',', ',content,') AND menus <> '*';
UPDATE roles SET menus = menus || ',texts,slides'
  WHERE instr(',' || menus || ',', ',content,') AND NOT instr(',' || menus || ',', ',site,') AND menus <> '*';
