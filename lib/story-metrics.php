<?php
/**
 * Story length and shape, measured when a story is published (and when its
 * Experiment Settings are saved while it is listed).
 *
 * Over the screens a reader can reach from the start:
 *   words_total  W  all screen text plus choice labels
 *   words_play   P  median words read by simulated readers who pick at random
 *                   until they reach an end screen (a loop is a reread)
 *   endings      E  reachable end screens
 * Only these numbers are stored (advs.read_*). The labels are worked out from
 * them when shown, so the thresholds below can change without re-measuring.
 *
 * Length, from P at CHOOSOLOGY_READ_WPM: "< 3 min", "3–10 min", "10+ min".
 * Shape, from E and W / P (about how many playthroughs it takes to see
 * everything): Linear / Branching / Wide / Sprawling, or Looping for a story
 * with no reachable ending (then P is one pass through everything, P = W).
 *
 * Bands were set from the local library (Dec 2026, 188 listed stories): the
 * median playthrough is about 160 words, the 90th percentile about 680, so
 * anything under 3 minutes is one band: it is not worth splitting further.
 *
 * Schema: sql/story_metrics_setup.sql / choosology_story_metrics_ensure_schema().
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/choosology-core.php';

const CHOOSOLOGY_READ_WPM = 230;
const CHOOSOLOGY_READ_WALKS = 500;
const CHOOSOLOGY_READ_WALK_STEPS = 200;

/** Minutes for one playthrough => upper bound for each length label. */
function choosology_story_length_bands(): array
{
	return array(
		'< 3 min' => 3,
		'3–10 min' => 10,
		'10+ min' => PHP_INT_MAX,
	);
}

/** W / P ratio => upper bound for each shape label (after the Linear check). */
function choosology_story_shape_bands(): array
{
	return array(
		'Linear' => 1.3,
		'Branching' => 3.0,
		'Wide' => 8.0,
		'Sprawling' => PHP_FLOAT_MAX,
	);
}

function choosology_story_text_words(string $html): int
{
	$text = htmlspecialchars_decode(htmlspecialchars_decode($html));
	$text = preg_replace('/<[^>]*>/', ' ', $text);
	$text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$text = str_replace("\xC2\xA0", ' ', $text);
	$m = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
	return is_array($m) ? count($m) : 0;
}

/**
 * Turn advscreens rows into the graph the measurement walks: for each live
 * screen, its word count and the live screens its choices lead to. Choices
 * back to the starting screen are left out, as the play views leave them out.
 *
 * @param list<array<string,mixed>> $rows
 * @return array<string,array{words:int,next:list<string>}>
 */
function choosology_story_metrics_graph(array $rows, string $begin): array
{
	$live = array();
	foreach ($rows as $row) {
		if ((string) ($row['deleted'] ?? '0') === '1') {
			continue;
		}
		$live[(string) $row['id']] = $row;
	}
	$delim = choosology_choice_delimiter();
	$graph = array();
	foreach ($live as $id => $row) {
		$words = choosology_story_text_words((string) ($row['text'] ?? ''));
		$next = array();
		for ($i = 1; $i <= 8; $i++) {
			$raw = (string) ($row['choice' . $i] ?? '');
			if ($raw === '') {
				continue;
			}
			$parts = explode($delim, $raw, 2);
			$label = (string) ($parts[0] ?? '');
			$target = (string) ($parts[1] ?? '');
			if ($label === '' || $target === '' || $target === $begin || !isset($live[$target])) {
				continue;
			}
			$words += choosology_story_text_words($label);
			$next[] = $target;
		}
		$graph[(string) $id] = array('words' => $words, 'next' => $next);
	}
	return $graph;
}

/**
 * Measure a story graph. Deterministic for a given seed, so a story's
 * labels do not change between measurements unless the story does.
 *
 * @param array<string,array{words:int,next:list<string>}> $graph
 * @return array{words_total:int,words_play:int,endings:int,screens:int}
 */
function choosology_story_metrics_measure(array $graph, string $begin, int $seed): array
{
	if (!isset($graph[$begin])) {
		return array('words_total' => 0, 'words_play' => 0, 'endings' => 0, 'screens' => 0);
	}
	$seen = array($begin => true);
	$queue = array($begin);
	while ($queue) {
		$id = array_shift($queue);
		foreach ($graph[$id]['next'] as $to) {
			if (!isset($seen[$to])) {
				$seen[$to] = true;
				$queue[] = $to;
			}
		}
	}
	$total = 0;
	$endings = 0;
	foreach (array_keys($seen) as $id) {
		$total += $graph[$id]['words'];
		if (!$graph[$id]['next']) {
			$endings++;
		}
	}

	/* xorshift32: our own generator, so other code's mt_rand() is untouched. */
	$state = ($seed & 0xFFFFFFFF) ?: 0x9E3779B9;
	$rand = function (int $n) use (&$state): int {
		$state ^= ($state << 13) & 0xFFFFFFFF;
		$state ^= $state >> 17;
		$state ^= ($state << 5) & 0xFFFFFFFF;
		$state &= 0xFFFFFFFF;
		return $state % $n;
	};

	$finished = array();
	$capped = array();
	for ($w = 0; $w < CHOOSOLOGY_READ_WALKS; $w++) {
		$at = $begin;
		$words = $graph[$at]['words'];
		$steps = 0;
		while ($graph[$at]['next'] && $steps < CHOOSOLOGY_READ_WALK_STEPS) {
			$opts = $graph[$at]['next'];
			$at = $opts[$rand(count($opts))];
			$words += $graph[$at]['words'];
			$steps++;
		}
		if ($graph[$at]['next']) {
			$capped[] = $words;
		} else {
			$finished[] = $words;
		}
	}
	if ($endings === 0) {
		/* Nowhere to end: count one pass through everything rather than a capped walk. */
		$median = $total;
	} else {
		$sample = $finished ?: $capped;
		sort($sample);
		$n = count($sample);
		$median = $n % 2 ? $sample[intdiv($n, 2)] : (int) round(($sample[$n / 2 - 1] + $sample[$n / 2]) / 2);
	}

	return array(
		'words_total' => $total,
		'words_play' => (int) $median,
		'endings' => $endings,
		'screens' => count($seen),
	);
}

/**
 * Labels for stored numbers. Empty when the story was never measured.
 *
 * @return array{length:string,shape:string,minutes:float}
 */
function choosology_story_metrics_labels(int $wordsTotal, int $wordsPlay, int $endings): array
{
	if ($wordsTotal < 1 || $wordsPlay < 1) {
		return array('length' => '', 'shape' => '', 'minutes' => 0.0);
	}
	$minutes = $wordsPlay / CHOOSOLOGY_READ_WPM;
	$length = '';
	foreach (choosology_story_length_bands() as $label => $max) {
		if ($minutes < $max) {
			$length = $label;
			break;
		}
	}
	$ratio = $wordsTotal / $wordsPlay;
	$shape = '';
	if ($endings === 0) {
		$shape = 'Looping';
	} elseif ($endings === 1) {
		$shape = 'Linear';
	} else {
		foreach (choosology_story_shape_bands() as $label => $max) {
			if ($ratio < $max) {
				$shape = $label;
				break;
			}
		}
	}
	return array('length' => $length, 'shape' => $shape, 'minutes' => $minutes);
}

/**
 * Display text for a length band. The band names in choosology_story_length_bands()
 * are ids (kept in English for the report script); readers see the catalog text.
 */
function choosology_story_length_label(string $id): string
{
	switch ($id) {
		case '< 3 min':
			return t('browse.metrics.under_3');
		case '3–10 min':
			return t('browse.metrics.3_to_10');
		case '10+ min':
			return t('browse.metrics.10_plus');
	}
	return $id;
}

/** Display text for a shape id (Linear, Branching, Wide, Sprawling, Looping). */
function choosology_story_shape_label(string $id): string
{
	switch ($id) {
		case 'Linear':
			return t('browse.metrics.linear');
		case 'Branching':
			return t('browse.metrics.branching');
		case 'Wide':
			return t('browse.metrics.wide');
		case 'Sprawling':
			return t('browse.metrics.sprawling');
		case 'Looping':
			return t('browse.metrics.looping');
	}
	return $id;
}

/** "< 3 min · Branching" for an advs row, or '' if it was never measured. */
function choosology_story_metrics_text(array $adv): string
{
	$l = choosology_story_metrics_labels(
		(int) ($adv['read_words_total'] ?? 0),
		(int) ($adv['read_words_play'] ?? 0),
		(int) ($adv['read_endings'] ?? 0)
	);
	if ($l['length'] === '') {
		return '';
	}
	return t('browse.metrics.label', array(
		'length' => choosology_story_length_label($l['length']),
		'shape' => choosology_story_shape_label($l['shape']),
	));
}

function choosology_story_metrics_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	if (isset(choosology_db_columns($db, 'advs')['read_words_total'])) {
		return;
	}
	@mysqli_query($db, "ALTER TABLE advs
		ADD COLUMN read_words_total INT NULL DEFAULT NULL,
		ADD COLUMN read_words_play INT NULL DEFAULT NULL,
		ADD COLUMN read_endings INT NULL DEFAULT NULL,
		ADD COLUMN read_measured_at DATETIME NULL DEFAULT NULL");
}

/**
 * Words in an experiment: the text and choice labels of every live screen, whether or not
 * a reader can reach it yet (read_words_total counts reachable screens only).
 *
 * @param list<array<string,mixed>> $rows advscreens rows
 */
function choosology_story_words(array $rows): int
{
	$words = 0;
	foreach ($rows as $row) {
		if ((string) ($row['deleted'] ?? '0') === '1') {
			continue;
		}
		$words += choosology_story_text_words((string) ($row['text'] ?? ''));
		for ($i = 1; $i <= 8; $i++) {
			$words += choosology_story_text_words(explode(choosology_choice_delimiter(), (string) ($row['choice' . $i] ?? ''), 2)[0]);
		}
	}
	return $words;
}

function choosology_story_words_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$cols = choosology_db_columns($db, 'advs');
	if ($cols !== null && !isset($cols['words_counted_at'])) {
		@mysqli_query($db, 'ALTER TABLE advs ADD COLUMN words_counted_at DATETIME NULL DEFAULT NULL');
	}
}

/**
 * Count an experiment's words and store them in advs.totalwordcount. Every route that saves
 * an experiment calls this (most through choosology_adv_touch_edited()); pages only read it.
 */
function choosology_story_words_update(mysqli $db, int $advid): int
{
	if ($advid < 1) {
		return 0;
	}
	choosology_story_words_ensure_schema($db);
	$words = choosology_story_words(choosology_db_all(
		$db,
		'SELECT text, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8, deleted FROM advscreens WHERE advused = ?',
		array((string) $advid)
	));
	choosology_db_exec($db, 'UPDATE advs SET totalwordcount = ?, words_counted_at = NOW() WHERE id = ?', array($words, $advid));
	return $words;
}

/** Count a member's experiments that never were (saved before counts were kept): once each. */
function choosology_story_words_fill(mysqli $db, string $user): void
{
	choosology_story_words_ensure_schema($db);
	foreach (choosology_db_all($db, 'SELECT id FROM advs WHERE user = ? AND words_counted_at IS NULL', array($user)) as $row) {
		choosology_story_words_update($db, (int) $row['id']);
	}
}

/**
 * Measure one story from the database (without saving).
 *
 * @return array{words_total:int,words_play:int,endings:int,screens:int}|null
 */
function choosology_story_metrics_for(mysqli $db, int $advid): ?array
{
	$res = mysqli_query($db, 'SELECT `begin` FROM advs WHERE id = ' . (int) $advid . ' LIMIT 1');
	$adv = $res ? mysqli_fetch_assoc($res) : null;
	if (!is_array($adv)) {
		return null;
	}
	$rows = array();
	$sr = mysqli_query($db, "SELECT * FROM advscreens WHERE advused = '" . (int) $advid . "'");
	while ($sr && ($row = mysqli_fetch_assoc($sr))) {
		$rows[] = $row;
	}
	$begin = (string) (int) ($adv['begin'] ?? 0);
	return choosology_story_metrics_measure(choosology_story_metrics_graph($rows, $begin), $begin, (int) $advid);
}

/** Measure a story and store the numbers. Returns them, or null. */
function choosology_story_metrics_update(mysqli $db, int $advid): ?array
{
	choosology_story_metrics_ensure_schema($db);
	$m = choosology_story_metrics_for($db, $advid);
	if ($m === null) {
		return null;
	}
	mysqli_query($db, 'UPDATE advs SET read_words_total = ' . (int) $m['words_total']
		. ', read_words_play = ' . (int) $m['words_play']
		. ', read_endings = ' . (int) $m['endings']
		. ', read_measured_at = NOW() WHERE id = ' . (int) $advid . ' LIMIT 1');
	return $m;
}

/**
 * Small icon for a shape label, drawn in the text colour. Classic uses line
 * and dot glyphs on a 24-unit grid (shown at 16px); Lite uses pixel art on a
 * 12-pixel grid (shown at actual size). Each icon is a tiny map of the
 * story: the start on the left, endings on the right. Decorative only: the
 * shape word always follows it.
 */
function choosology_story_shape_icon_svg(string $shape, string $surface): string
{
	if ($surface === 'lite') {
		$pixels = array(
			'Linear' => 'M0 5h2v1h-2zM5 5h2v1h-2zM10 5h2v1h-2zM0 6h12v1h-12z',
			'Branching' => 'M9 1h2v1h-2zM8 2h3v1h-3zM7 3h1v1h-1zM6 4h1v1h-1zM0 5h2v1h-2zM5 5h1v1h-1zM0 6h5v1h-5zM5 7h1v1h-1zM6 8h1v1h-1zM7 9h1v1h-1zM9 9h2v1h-2zM8 10h3v1h-3z',
			'Wide' => 'M4 1h8v1h-8zM4 2h1v1h-1zM4 3h1v1h-1zM4 4h8v1h-8zM0 5h2v1h-2zM4 5h1v1h-1zM0 6h5v1h-5zM4 7h8v1h-8zM4 8h1v1h-1zM4 9h1v1h-1zM4 10h8v1h-8z',
			'Sprawling' => 'M6 1h6v1h-6zM3 2h4v1h-4zM3 3h1v1h-1zM6 3h6v1h-6zM3 4h1v1h-1zM0 5h2v1h-2zM3 5h1v1h-1zM0 6h4v1h-4zM3 7h1v1h-1zM3 8h1v1h-1zM6 8h6v1h-6zM3 9h4v1h-4zM6 10h6v1h-6z',
			'Looping' => 'M3 2h6v1h-6zM2 3h1v7h-1zM9 3h1v7h-1zM3 9h6v1h-6z',
		);
		if (!isset($pixels[$shape])) {
			return '';
		}
		return '<svg class="story-shape-icon story-shape-icon--pixel" width="12" height="12" viewBox="0 0 12 12" shape-rendering="crispEdges" aria-hidden="true" focusable="false"><path d="' . $pixels[$shape] . '" fill="currentColor"/></svg>';
	}

	$glyphs = array(
		'Linear' => array(array(array(3, 12, 21, 12)), array(array(3, 12), array(12, 12), array(21, 12))),
		'Branching' => array(
			array(array(3, 12, 11, 12), array(11, 12, 20, 5), array(11, 12, 20, 19)),
			array(array(3, 12), array(20, 5), array(20, 19)),
		),
		'Wide' => array(
			array(array(3, 12, 9, 12), array(9, 12, 20, 3), array(9, 12, 20, 9), array(9, 12, 20, 15), array(9, 12, 20, 21)),
			array(array(3, 12), array(20, 3), array(20, 9), array(20, 15), array(20, 21)),
		),
		'Sprawling' => array(
			array(array(2, 12, 10, 6), array(2, 12, 10, 18), array(10, 6, 21, 3), array(10, 6, 21, 9), array(10, 18, 21, 15), array(10, 18, 21, 21)),
			array(array(2, 12), array(10, 6), array(10, 18), array(21, 3), array(21, 9), array(21, 15), array(21, 21)),
		),
		'Looping' => array(array(), array(array(12, 4), array(18.9, 16), array(5.1, 16))),
	);
	if (!isset($glyphs[$shape])) {
		return '';
	}
	$svg = '<svg class="story-shape-icon" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
		. '<g stroke="currentColor" stroke-width="2.1" stroke-linecap="round" fill="none">';
	if ($shape === 'Looping') {
		$svg .= '<circle cx="12" cy="12" r="8"/>';
	}
	foreach ($glyphs[$shape][0] as $l) {
		$svg .= '<line x1="' . $l[0] . '" y1="' . $l[1] . '" x2="' . $l[2] . '" y2="' . $l[3] . '"/>';
	}
	$svg .= '</g><g fill="currentColor">';
	foreach ($glyphs[$shape][1] as $d) {
		$svg .= '<circle cx="' . $d[0] . '" cy="' . $d[1] . '" r="2.1"/>';
	}
	return $svg . '</g></svg>';
}

/**
 * "< 3 min · [icon] Branching" as HTML for Classic ('classic') or Lite
 * ('lite'), or '' if the story was never measured.
 */
function choosology_story_metrics_html(array $adv, string $surface): string
{
	$l = choosology_story_metrics_labels(
		(int) ($adv['read_words_total'] ?? 0),
		(int) ($adv['read_words_play'] ?? 0),
		(int) ($adv['read_endings'] ?? 0)
	);
	if ($l['length'] === '') {
		return '';
	}
	$shapeHtml = '<span class="story-shape">' . choosology_story_shape_icon_svg($l['shape'], $surface)
		. htmlspecialchars(choosology_story_shape_label($l['shape']), ENT_QUOTES, 'UTF-8') . '</span>';
	return th('browse.metrics.label', array('length' => choosology_story_length_label($l['length'])), array('shape' => $shapeHtml));
}

/**
 * Clarifying line for a story's length and shape label (story pages only).
 */
function choosology_story_metrics_hint_text(array $adv): string
{
	$l = choosology_story_metrics_labels(
		(int) ($adv['read_words_total'] ?? 0),
		(int) ($adv['read_words_play'] ?? 0),
		(int) ($adv['read_endings'] ?? 0)
	);
	if ($l['length'] === '') {
		return '';
	}
	$lengths = array(
		'< 3 min' => t('browse.metrics.hint_under_3'),
		'3–10 min' => t('browse.metrics.hint_3_to_10'),
		'10+ min' => t('browse.metrics.hint_10_plus'),
	);
	$shapes = array(
		'Linear' => t('browse.metrics.hint_linear'),
		'Branching' => t('browse.metrics.hint_branching'),
		'Wide' => t('browse.metrics.hint_wide'),
		'Sprawling' => t('browse.metrics.hint_sprawling'),
		'Looping' => t('browse.metrics.hint_looping'),
	);
	return trim(($lengths[$l['length']] ?? '') . ' ' . ($shapes[$l['shape']] ?? ''));
}

