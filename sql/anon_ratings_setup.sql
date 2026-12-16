-- Anonymous (signed-out) ratings: rows with who = '' carry a per-browser key so a
-- browser can change its rating instead of adding another. Also applied at runtime by
-- choosology_rating_ensure_schema() (lib/rating-helpers.php).
ALTER TABLE ratings
  ADD COLUMN anon_key CHAR(32) NULL DEFAULT NULL,
  ADD KEY ratings_adv_anon (adv, anon_key);
