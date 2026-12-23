#!/usr/bin/env php
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command-line only.'); }
/**
 * CLI: bring the database up to date with this copy of the site (lib/schema-upgrade.php).
 * The site does this by itself when needed; deploy/deploy.sh runs it before new code goes live.
 *
 * Usage: php scripts/upgrade_database.php           do what is due
 *        php scripts/upgrade_database.php --force   look at everything again (after importing an older copy of the data)
 */
define('CHOOSOLOGY_SKIP_SCHEMA_CHECK', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../lib/schema-upgrade.php';

$r = choosology_schema_upgrade($db, choosology_schema_fingerprint(), in_array('--force', $argv, true));
foreach ($r['log'] as $line) {
	fwrite(STDOUT, "  $line\n");
}
if (!$r['ok']) {
	fwrite(STDERR, 'Database upgrade failed: ' . $r['error'] . "\n");
	exit(1);
}
fwrite(STDOUT, $r['log'] ? "Database upgraded.\n" : "Database is up to date.\n");
exit(0);
