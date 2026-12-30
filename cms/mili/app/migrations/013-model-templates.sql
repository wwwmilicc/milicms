-- Each model has the templates of its pages (模型 › 修改): list_template for the page of each of its
-- columns (for a single page, the page itself), item_template for the page of each entry (news and products differ).
-- A column that names no template ('') follows its model; one that names a template keeps its own. Model templates
-- are always named: list, single and item are the theme's generic ones.
ALTER TABLE models ADD COLUMN list_template TEXT NOT NULL DEFAULT '';
ALTER TABLE models ADD COLUMN item_template TEXT NOT NULL DEFAULT '';

-- No page may change: columns that used the generic template ('' until now) name it first.
UPDATE columns SET list_template = CASE (SELECT kind FROM models WHERE id = columns.model_id) WHEN 'single' THEN 'single' ELSE 'list' END
  WHERE is_page = 1 AND list_template = '';
UPDATE columns SET item_template = 'item'
  WHERE item_template = '' AND (SELECT kind FROM models WHERE id = columns.model_id) = 'list';

-- Each model takes the templates most of its columns use, then those columns follow it.
UPDATE models SET list_template = coalesce(
  (SELECT list_template FROM columns c WHERE c.model_id = models.id AND c.is_page = 1 GROUP BY list_template ORDER BY count(*) DESC, min(c.id) LIMIT 1),
  CASE kind WHEN 'single' THEN 'single' ELSE 'list' END);
UPDATE models SET item_template = CASE kind WHEN 'single' THEN '' ELSE coalesce(
  (SELECT item_template FROM columns c WHERE c.model_id = models.id GROUP BY item_template ORDER BY count(*) DESC, min(c.id) LIMIT 1),
  'item') END;
UPDATE columns SET list_template = '' WHERE list_template = (SELECT list_template FROM models WHERE id = columns.model_id);
UPDATE columns SET item_template = '' WHERE item_template = (SELECT item_template FROM models WHERE id = columns.model_id);
