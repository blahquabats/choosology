<?php
declare(strict_types=1);

/**
 * Column defaults for `advscreens`.
 *
 * The old schema made colours, name, created and wordcount NOT NULL with no
 * default, so in strict SQL mode any insert that left one out failed (the
 * graph editor's add-screen save did). The owner and story (`user`,
 * `advused`) stay required: a screen without them is a bug.
 *
 * Schema: sql/screen_defaults_setup.sql / choosology_screen_defaults_ensure_schema().
 */

/** @return array<string,string> column => default, as the setup SQL sets them */
function choosology_screen_column_defaults(): array
{
	return array(
		'name' => '',
		'screenbgcolor' => '#ffffff',
		'screenboxcolor' => '#ccddff',
		'screenbordercolor' => '#9999cc',
		'wordcount' => '0',
		'created' => 'CURRENT_TIMESTAMP',
	);
}

function choosology_screen_defaults_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$res = @mysqli_query($db, "SHOW COLUMNS FROM advscreens LIKE 'screenbgcolor'");
	$col = $res ? mysqli_fetch_assoc($res) : null;
	if (!is_array($col) || $col['Default'] !== null) {
		return;
	}
	@mysqli_query($db, "ALTER TABLE advscreens
		ALTER COLUMN `name` SET DEFAULT '',
		ALTER COLUMN `screenbgcolor` SET DEFAULT '#ffffff',
		ALTER COLUMN `screenboxcolor` SET DEFAULT '#ccddff',
		ALTER COLUMN `screenbordercolor` SET DEFAULT '#9999cc',
		ALTER COLUMN `wordcount` SET DEFAULT 0,
		MODIFY `created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
}
