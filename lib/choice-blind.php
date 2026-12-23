<?php
/**
 * The choice blind: a story's choices (and its end screens) stay behind
 * "Click to reveal choices" until the reader opens them. On by default; an
 * author can turn it off per story in Experiment Settings (advs.choice_blind).
 * Schema: sql/choice_blind_setup.sql.
 */

require_once __DIR__ . '/db-helpers.php';

function choosology_choice_blind_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	if (isset(choosology_db_columns($db, 'advs')['choice_blind'])) {
		return;
	}
	@mysqli_query($db, "ALTER TABLE advs ADD COLUMN choice_blind TINYINT(1) NOT NULL DEFAULT 1");
}

/**
 * Whether this story hides its choices until revealed. Rows without the
 * column (older schema, try-out drafts) keep the blind.
 */
function choosology_choice_blind_on(array $adv): bool
{
	if (!array_key_exists('choice_blind', $adv) || $adv['choice_blind'] === null || $adv['choice_blind'] === '') {
		return true;
	}
	return (int) $adv['choice_blind'] !== 0;
}
