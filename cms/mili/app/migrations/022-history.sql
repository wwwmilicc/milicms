-- 回收站 and 修改历史 (admin/history.php). A row is one entry (or, deleted, one section) as it was, with everything needed to
-- put it back: kind 'version' is what an entry was before a change, 'entry' and 'column' are what was deleted. data is JSON,
-- deflated and in base64 where PHP can (history_pack()). ref is the id the entry or the section had: the versions of a
-- deleted entry wait for it to come back.
CREATE TABLE history (
  id INTEGER PRIMARY KEY,
  kind TEXT NOT NULL CHECK (kind IN ('version', 'entry', 'column')),
  ref INTEGER NOT NULL,
  model TEXT NOT NULL,                 -- the code of its model
  slug TEXT NOT NULL,
  data TEXT NOT NULL,
  reason TEXT NOT NULL DEFAULT '',     -- what was done to it then, such as 修改
  username TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE INDEX history_ref ON history (kind, ref, id);
-- The photos such a row shows stay in the media folder as long as it does.
CREATE TABLE history_media (
  history_id INTEGER NOT NULL REFERENCES history (id) ON DELETE CASCADE,
  media_id INTEGER NOT NULL REFERENCES media (id) ON DELETE RESTRICT,
  PRIMARY KEY (history_id, media_id)
);
CREATE INDEX history_media_media ON history_media (media_id);

-- 自动保存: what an account typed into the form of an entry and has not saved, as the form sends it (JSON); entry_id 0 is a new
-- entry of the section column_id.
CREATE TABLE drafts (
  user_id INTEGER NOT NULL,
  entry_id INTEGER NOT NULL,
  column_id INTEGER NOT NULL,
  data TEXT NOT NULL,
  saved_at TEXT NOT NULL,
  PRIMARY KEY (user_id, entry_id, column_id)
);

-- 定时发布: when a draft goes online by itself (UTC, as every time here); '' for never.
ALTER TABLE entries ADD COLUMN publish_at TEXT NOT NULL DEFAULT '';

-- 旧网址自动跳转: every address a build put online (path as /products/fan/, with its language), and the page it was: e12 for an
-- entry, c3 for a section. now is 1 for those of the last build; the others lead to where their page is now (build.php).
CREATE TABLE addresses (
  path TEXT PRIMARY KEY,
  lang TEXT NOT NULL,
  page TEXT NOT NULL,
  now INTEGER NOT NULL DEFAULT 1
);

-- 登录两步验证 (admin/totp.php): the key shared with the app on the phone, sealed with mili/config.php's install_key; the number of
-- the last code used, which is not taken twice; and the hashes of the recovery codes not used yet (JSON). '' is off.
ALTER TABLE users ADD COLUMN totp TEXT NOT NULL DEFAULT '';
ALTER TABLE users ADD COLUMN totp_step INTEGER NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN totp_codes TEXT NOT NULL DEFAULT '[]';
CREATE INDEX entries_publish_at ON entries (publish_at);
