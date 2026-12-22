-- "Follow Career With Interest" (lib/follow-helpers.php). Also applied at runtime by
-- choosology_follow_ensure_schema(). Run once, after sql/adventure_review_setup.sql.
CREATE TABLE IF NOT EXISTS career_follows (
	follower VARCHAR(45) NOT NULL,
	followed VARCHAR(45) NOT NULL,
	created_at DATETIME NOT NULL,
	PRIMARY KEY (follower, followed),
	KEY followed (followed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- When an experiment was announced to its author's followers; NULL = not yet.
ALTER TABLE advs ADD COLUMN followers_notified DATETIME NULL DEFAULT NULL;

-- Everything published before this existed counts as announced.
UPDATE advs SET followers_notified = NOW()
WHERE IFNULL(review_hold, 0) = 0
  AND (avail IN ('public', 'restricted') OR published IS NOT NULL);
