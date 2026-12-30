-- An account handed over with an initial password, chosen by someone else, has to set its own password before it can
-- use any other page (ASVS 6.4.1). Set to 1 when such an account is made; a password change sets it back to 0.
ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0;
