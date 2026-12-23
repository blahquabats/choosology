-- My Experiments bookshelf (lib/shelf-helpers.php, lib/story-metrics.php).
-- Also added automatically by choosology_shelf_ensure_schema() and
-- choosology_story_words_ensure_schema(). words_counted_at says when totalwordcount was
-- last counted; NULL (every row from before) is counted once, when its owner next opens
-- My Experiments or Results. shelf_color is a binder's own color; NULL matches the experiment.
ALTER TABLE advs
	ADD COLUMN words_counted_at DATETIME NULL DEFAULT NULL,
	ADD COLUMN shelf_pos INT NULL DEFAULT NULL,
	ADD COLUMN shelf_color VARCHAR(7) NULL DEFAULT NULL;
ALTER TABLE users
	ADD COLUMN shelf_sort VARCHAR(10) NOT NULL DEFAULT 'edited';
