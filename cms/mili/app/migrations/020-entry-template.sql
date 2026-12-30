-- 页面模板 of one entry (plan §26.36): a file in the template's pages/, without .twig, chosen on its edit page; '' is the page of
-- its own the theme has for its URL name (product-network-access), else the item template of its column.
ALTER TABLE entries ADD COLUMN template TEXT NOT NULL DEFAULT '';
