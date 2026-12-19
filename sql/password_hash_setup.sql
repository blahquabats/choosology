-- users.pass holds password_hash() output (60+ characters) from now on.
-- The app widens the column by itself on first use
-- (choosology_password_ensure_schema() in lib/password-helpers.php); this does
-- the same by hand. Old md5 digests keep working and are replaced with a modern
-- hash when their owner next signs in. Safe to re-run.
ALTER TABLE users MODIFY pass VARCHAR(255) NOT NULL;
