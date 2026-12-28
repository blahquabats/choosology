<?php
/**
 * The signed-in member's row, read once per request: connect.php needs it for every page (is the
 * account suspended?), and the pages ask it for dates, tips and the name.
 */

require_once __DIR__ . '/db-helpers.php';

/** Read it now, and keep it. Null when the account no longer exists. */
function choosology_member_load(mysqli $db, string $name): ?array
{
	return $GLOBALS['CHOOSOLOGY_MEMBER'] = $name === '' ? null : choosology_db_one($db, 'SELECT * FROM users WHERE name = ?', array($name));
}

/** The row already read, when it is this member's; otherwise null, and the caller asks the database. */
function choosology_member_known(string $name): ?array
{
	$row = $GLOBALS['CHOOSOLOGY_MEMBER'] ?? null;
	return is_array($row) && strcasecmp((string) $row['name'], trim($name)) === 0 ? $row : null;
}

/** After changing the account: what was read no longer holds. */
function choosology_member_forget(): void
{
	unset($GLOBALS['CHOOSOLOGY_MEMBER']);
}
