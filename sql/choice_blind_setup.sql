-- Per-story choice blind ("Click to reveal choices"). 1 = on (default), 0 = choices shown at once.
-- Also added automatically by choosology_choice_blind_ensure_schema() (lib/choice-blind.php).
ALTER TABLE advs ADD COLUMN choice_blind TINYINT(1) NOT NULL DEFAULT 1;
