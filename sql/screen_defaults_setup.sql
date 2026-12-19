-- Defaults for advscreens columns that were NOT NULL with no default, so an
-- insert that leaves them out works in strict SQL mode (lib/screen-schema.php).
-- Also applied automatically by choosology_screen_defaults_ensure_schema().
ALTER TABLE advscreens
	ALTER COLUMN `name` SET DEFAULT '',
	ALTER COLUMN `screenbgcolor` SET DEFAULT '#ffffff',
	ALTER COLUMN `screenboxcolor` SET DEFAULT '#ccddff',
	ALTER COLUMN `screenbordercolor` SET DEFAULT '#9999cc',
	ALTER COLUMN `wordcount` SET DEFAULT 0,
	MODIFY `created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
