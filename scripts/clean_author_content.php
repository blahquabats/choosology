#!/usr/bin/env php
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command-line only.'); }
/**
 * CLI: run the author-content rules (lib/html-sanitizer.php) over rows saved
 * before they existed, so every page shows clean data even where a page does
 * not clean it again. Pages already clean screen text, choices and profile
 * notes when they show them; this makes the stored rows match.
 *
 *   php scripts/clean_author_content.php           report what would change (default)
 *   php scripts/clean_author_content.php --apply   write the cleaned values
 *
 * Covers: screen text and choice labels (allowlisted HTML), screen labels,
 * experiment titles, notes and tags (plain text), profile notes (allowlisted
 * HTML), and stored colours/styles (only plain colours and allowed CSS).
 * Safe to re-run: clean rows are left alone.
 */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';

$apply = in_array('--apply', $argv, true);

/** Plain text: entities undone until stable, then tags removed. */
function clean_plain($v): string
{
	$s = (string) ($v ?? '');
	for ($i = 0; $i < 4; $i++) {
		$d = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		if ($d === $s) {
			break;
		}
		$s = $d;
	}
	return trim(strip_tags($s));
}

function clean_choice($v): string
{
	$v = (string) ($v ?? '');
	if ($v === '') {
		return '';
	}
	$parts = explode('|Q-D-|', $v, 2);
	if (count($parts) < 2) {
		return $v;
	}
	$label = choosology_html_sanitize(htmlspecialchars_decode(htmlspecialchars_decode($parts[0])), 'inline');
	return str_replace('|Q-D-|', '', $label) . '|Q-D-|' . preg_replace('/\D/', '', $parts[1]);
}

function clean_color($v): ?string
{
	if ($v === null || $v === '') {
		return $v;
	}
	return choosology_css_color_safe((string) $v, '');
}

$jobs = array(
	array('advscreens', 'id', array(
		'text' => static fn($v) => choosology_html_sanitize(htmlspecialchars_decode(htmlspecialchars_decode((string) $v)), 'block'),
		'name' => 'clean_plain',
		'choice1' => 'clean_choice', 'choice2' => 'clean_choice', 'choice3' => 'clean_choice', 'choice4' => 'clean_choice',
		'choice5' => 'clean_choice', 'choice6' => 'clean_choice', 'choice7' => 'clean_choice', 'choice8' => 'clean_choice',
		'screenbgcolor' => 'clean_color', 'screenboxcolor' => 'clean_color', 'screenbordercolor' => 'clean_color',
	)),
	array('advs', 'id', array(
		'title' => 'clean_plain', 'description' => 'clean_plain',
		'tags' => static fn($v) => implode(',', array_filter(array_map('trim', explode(',', clean_plain($v))), 'strlen')),
		'bg' => 'clean_color', 'box' => 'clean_color', 'border' => 'clean_color',
		'textcolor' => 'clean_color', 'linkcolor' => 'clean_color',
		'titlestyle' => static fn($v) => choosology_css_decl_safe(htmlspecialchars_decode((string) $v)),
		'textstyle' => static fn($v) => choosology_css_decl_safe(htmlspecialchars_decode((string) $v)),
		'linkstyle' => static fn($v) => choosology_css_decl_safe(htmlspecialchars_decode((string) $v)),
	)),
	array('users', 'id', array(
		'about' => static fn($v) => choosology_html_sanitize((string) $v, 'bio'),
	)),
);

$total = 0;
foreach ($jobs as list($table, $pk, $cols)) {
	$existing = array_column(choosology_db_all($db, "SHOW COLUMNS FROM `$table`"), 'Field');
	$cols = array_intersect_key($cols, array_flip($existing));
	$changed = array_fill_keys(array_keys($cols), 0);
	$rows = choosology_db_all($db, "SELECT `$pk`, `" . implode('`, `', array_keys($cols)) . "` FROM `$table`");
	foreach ($rows as $row) {
		$sets = array();
		$params = array();
		foreach ($cols as $col => $fn) {
			$old = $row[$col];
			if ($old === null || $old === '') {
				continue;
			}
			$new = $fn($old);
			if ($new !== $old && $new !== null) {
				$changed[$col]++;
				$sets[] = "`$col` = ?";
				$params[] = $new;
			}
		}
		if ($sets && $apply) {
			$params[] = $row[$pk];
			choosology_db_exec($db, "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE `$pk` = ?", $params);
		}
	}
	foreach ($changed as $col => $n) {
		if ($n > 0) {
			fwrite(STDOUT, sprintf("  %-12s %-14s %d row(s)\n", $table, $col, $n));
			$total += $n;
		}
	}
}
fwrite(STDOUT, $total === 0 ? "Everything is already clean.\n" : ($apply ? "Cleaned $total value(s).\n" : "$total value(s) would change. Run with --apply after a backup.\n"));
