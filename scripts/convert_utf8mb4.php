#!/usr/bin/env php
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command-line only.'); }
/**
 * CLI: move every table to utf8mb4 (lib/charset-helpers.php explains why and how).
 * Usage: php scripts/convert_utf8mb4.php            report what would change (default; changes nothing)
 *        php scripts/convert_utf8mb4.php --convert  convert, table by table
 * Back up first (on DreamHost: run it on staging after refresh-staging, check
 * the site, then production). Safe to re-run: converted tables are skipped.
 */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../lib/charset-helpers.php';

$convert = in_array('--convert', $argv, true);
$schema = (string) (mysqli_fetch_row(mysqli_query($db, 'SELECT DATABASE()'))[0] ?? '');
if ($schema === '') {
	fwrite(STDERR, "No database selected.\n");
	exit(1);
}
$tables = choosology_charset_tables_to_convert($db, $schema);
fwrite(STDOUT, ($convert ? 'Converting' : 'Report for') . " database $schema: " . count($tables) . ' table(s) not yet ' . CHOOSOLOGY_DB_COLLATION . "\n");

$failed = 0;
foreach ($tables as $info) {
	$scan = choosology_charset_scan_table($db, $info);
	$line = sprintf('  %-24s %-20s latin1 text: %d cell(s), double-encoded: %d cell(s)', $info['table'], $info['collation'], $scan['latin1'], $scan['utf8']);
	if ($scan['fixes'] && $info['pk'] === null) {
		$line .= '  [no single-column primary key]';
	}
	fwrite(STDOUT, $line . "\n");
	foreach (array_slice($scan['fixes'], 0, 3) as $fix) {
		$sample = mb_substr(preg_replace('/\s+/', ' ', strip_tags($fix['value'])), 0, 60);
		fwrite(STDOUT, "      e.g. {$fix['column']} #{$fix['pk']}: $sample\n");
	}
	if (!$convert) {
		continue;
	}
	$r = choosology_charset_convert_table($db, $info, $scan);
	if ($r['ok']) {
		fwrite(STDOUT, "      converted; restored {$r['fixed']} double-encoded cell(s)\n");
	} else {
		$failed++;
		fwrite(STDOUT, "      NOT converted: {$r['error']}\n");
	}
}

if ($convert) {
	$escSchema = str_replace('`', '``', $schema);
	mysqli_query($db, "ALTER DATABASE `$escSchema` CHARACTER SET " . CHOOSOLOGY_DB_CHARSET . ' COLLATE ' . CHOOSOLOGY_DB_COLLATION);
	fwrite(STDOUT, $failed === 0 ? "Done. New tables default to " . CHOOSOLOGY_DB_COLLATION . ".\n" : "$failed table(s) need attention (see above).\n");
} else {
	fwrite(STDOUT, "Nothing changed. Run with --convert after a backup.\n");
}
exit($failed === 0 ? 0 : 1);
