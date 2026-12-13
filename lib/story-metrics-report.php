<?php
/**
 * Measure every listed story, for calibrating the length/shape thresholds
 * (report) or filling in stories published before measuring existed (save).
 * Used by ajax/storymetrics.php (admins) and scripts/measure_stories.php.
 */

require_once __DIR__ . '/story-metrics.php';

/**
 * @return array{count:int,length:array<string,int>,shape:array<string,int>,minutes:array<string,float>,ratio:array<string,float>,endings:array<string,float>,stories:list<array>}
 */
function choosology_story_metrics_report(mysqli $db, bool $save): array
{
	choosology_story_metrics_ensure_schema($db);
	@set_time_limit(600);
	$ids = array();
	$res = mysqli_query($db, "SELECT id, title FROM advs WHERE avail IN ('public', 'restricted') ORDER BY id");
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$ids[(int) $row['id']] = trim(decode((string) ($row['title'] ?? ''), 1));
	}
	$length = array_fill_keys(array_keys(choosology_story_length_bands()), 0);
	$shape = array_fill_keys(array_merge(array_keys(choosology_story_shape_bands()), array('Looping')), 0);
	$minutes = array();
	$ratios = array();
	$endings = array();
	$stories = array();
	foreach ($ids as $id => $title) {
		$m = $save ? choosology_story_metrics_update($db, $id) : choosology_story_metrics_for($db, $id);
		if ($m === null || $m['words_play'] < 1) {
			continue;
		}
		$l = choosology_story_metrics_labels($m['words_total'], $m['words_play'], $m['endings']);
		$length[$l['length']]++;
		$shape[$l['shape']]++;
		$minutes[] = $l['minutes'];
		$ratios[] = $m['words_total'] / $m['words_play'];
		$endings[] = $m['endings'];
		$stories[] = array('id' => $id, 'title' => $title) + $m + array('length' => $l['length'], 'shape' => $l['shape']);
	}
	$pct = function (array $v): array {
		if (!$v) {
			return array();
		}
		sort($v);
		$out = array();
		foreach (array(10, 25, 50, 75, 90, 99) as $p) {
			$out['p' . $p] = round($v[(int) floor(($p / 100) * (count($v) - 1))], 2);
		}
		return $out;
	};
	return array(
		'count' => count($stories),
		'length' => $length,
		'shape' => $shape,
		'minutes' => $pct($minutes),
		'ratio' => $pct($ratios),
		'endings' => $pct($endings),
		'stories' => $stories,
	);
}
