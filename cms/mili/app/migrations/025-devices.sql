-- The browsers an account has signed in with (admin/session.php): each keeps a random token in a cookie, and here is its
-- sha256. Failures of such a browser count for it alone, so guesses from elsewhere, or through the same address of a CDN,
-- do not lock its owner out. The token opens nothing: the password is asked as always.
CREATE TABLE devices (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  hash TEXT NOT NULL,
  used_at TEXT NOT NULL,
  UNIQUE (user_id, hash)
);
-- The browser a failed sign-in came from; 0 for one not known.
ALTER TABLE logs ADD COLUMN device INTEGER NOT NULL DEFAULT 0;
