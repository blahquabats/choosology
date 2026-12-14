#!/usr/bin/env php
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command-line only.'); }
/**
 * CLI: recompute every story's stored average rating (advs.rating) from readers'
 * ratings only, leaving out ratings authors gave their own stories. Nothing is deleted.
 * Usage: php scripts/recompute_ratings.php           recompute and save
 *        php scripts/recompute_ratings.php --report  list what would change
 */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/rating-helpers.php';

$save = !in_array('--report', $argv, true);
$res = mysqli_query($db, 'SELECT id, rating FROM advs');
$changed = 0;
$total = 0;
while ($res && ($row = mysqli_fetch_assoc($res))) {
	$total++;
	$id = (int) $row['id'];
	$sum = choosology_rating_summary($db, $id);
	$next = $sum['count'] > 0 ? (string) $sum['average'] : 'NA';
	$prev = (string) ($row['rating'] ?? '');
	if ($prev === $next || ($next === 'NA' && $prev === '')) {
		continue;
	}
	if (is_numeric($prev) && is_numeric($next) && abs((float) $prev - (float) $next) < 0.001) {
		continue;
	}
	$changed++;
	fwrite(STDOUT, "#$id: " . ($prev === '' ? '(none)' : $prev) . " -> $next\n");
	if ($save) {
		mysqli_query($db, "UPDATE advs SET rating = '" . mysqli_real_escape_string($db, $next) . "' WHERE id = $id LIMIT 1");
	}
}
fwrite(STDOUT, ($save ? 'Updated' : 'Would update') . " $changed of $total stories\n");
exit(0);
