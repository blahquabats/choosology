-- Story length/shape measurements (lib/story-metrics.php). Written when a story is
-- published or its settings are saved while listed; labels are derived on display.
-- Also added automatically by choosology_story_metrics_ensure_schema().
ALTER TABLE advs
	ADD COLUMN read_words_total INT NULL DEFAULT NULL,
	ADD COLUMN read_words_play INT NULL DEFAULT NULL,
	ADD COLUMN read_endings INT NULL DEFAULT NULL,
	ADD COLUMN read_measured_at DATETIME NULL DEFAULT NULL;
