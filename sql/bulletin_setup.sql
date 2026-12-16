-- The Lab bulletin (lib/bulletin-helpers.php). Also applied at runtime by choosology_bulletin_ensure_schema().
-- newsletter (existing, from signup) is the opt-in; these let each member shape their own bulletin.
ALTER TABLE users
  ADD COLUMN bulletin_prefs VARCHAR(64) NOT NULL DEFAULT 'activity,drafts,notes,picks',
  ADD COLUMN bulletin_freq VARCHAR(16) NOT NULL DEFAULT 'biweekly',
  ADD COLUMN bulletin_last_sent DATETIME NULL DEFAULT NULL,
  ADD COLUMN bulletin_token CHAR(32) NULL DEFAULT NULL;
