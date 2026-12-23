<?php
declare(strict_types=1);

/**
 * Whether the database has everything this version of the site needs.
 *
 * connect.php asks once per request, with one small query. Everything the site added to
 * choosology-schema.sql is listed in lib/schema-upgrade.php; when that list (or the built-in
 * office items or Lab guide rows) differs from what was last applied, the upgrade runs, one
 * request at a time. deploy/deploy.sh runs it before new code goes live
 * (scripts/upgrade_database.php), so visitors normally never wait for it.
 */

/** Changes whenever the upgrade has something to look at. */
function choosology_schema_fingerprint(): string
{
	$sum = '';
	foreach (array('schema-upgrade.php', 'office-helpers.php', 'guide-helpers.php') as $f) {
		$sum .= (string) md5_file(__DIR__ . '/' . $f);
	}
	return md5($sum);
}

/** A stored fact about this database ('' when there is none, or no table for them yet). */
function choosology_schema_state(mysqli $db, string $name): string
{
	try {
		$r = mysqli_query($db, "SELECT value FROM site_state WHERE name = '" . mysqli_real_escape_string($db, $name) . "'");
		$row = $r instanceof mysqli_result ? mysqli_fetch_row($r) : null;
		return is_array($row) ? (string) $row[0] : '';
	} catch (mysqli_sql_exception $e) {
		return '';
	}
}

/** Bring the database up to date if it isn't. Safe with any number of requests at once. */
function choosology_schema_check(mysqli $db): void
{
	$want = choosology_schema_fingerprint();
	if (choosology_schema_state($db, 'schema') === $want) {
		return;
	}
	require_once __DIR__ . '/schema-upgrade.php';
	choosology_schema_upgrade($db, $want);
}
