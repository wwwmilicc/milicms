-- 置顶 and 推荐 (plan §26.31): the switches of the content lists. A pinned entry comes first in every list of the site,
-- a featured one is in {list featured} as well.
ALTER TABLE entries ADD COLUMN pinned INTEGER NOT NULL DEFAULT 0 CHECK (pinned IN (0, 1));
ALTER TABLE entries ADD COLUMN featured INTEGER NOT NULL DEFAULT 0 CHECK (featured IN (0, 1));
