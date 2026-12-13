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
	return $l['length'] . ' · ' . $l['shape'];
}

function choosology_story_metrics_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$res = @mysqli_query($db, "SHOW COLUMNS FROM advs LIKE 'read_words_total'");
	if ($res && mysqli_num_rows($res) > 0) {
		return;
	}
	@mysqli_query($db, "ALTER TABLE advs
		ADD COLUMN read_words_total INT NULL DEFAULT NULL,
		ADD COLUMN read_words_play INT NULL DEFAULT NULL,
		ADD COLUMN read_endings INT NULL DEFAULT NULL,
		ADD COLUMN read_measured_at DATETIME NULL DEFAULT NULL");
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
