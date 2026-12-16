-- Returning members (lib/visit-helpers.php). Also applied at runtime by choosology_visit_ensure_schema().
-- prev_login: the login before the current one, kept on each sign-in, for "since your last visit".
-- clipboard_auto: 1 = the Clipboard opens by itself on a first visit or after a few days away.
ALTER TABLE users
  ADD COLUMN prev_login DATETIME NULL DEFAULT NULL,
  ADD COLUMN clipboard_auto TINYINT(1) NOT NULL DEFAULT 1;

-- When a rating was last given or changed (lib/rating-helpers.php); NULL for older ratings.
ALTER TABLE ratings ADD COLUMN rated_at DATETIME NULL DEFAULT NULL;
