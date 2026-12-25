<?php
declare(strict_types=1);

/**
 * The part of the publish check (lib/publish-check.php) that asks about content labels. It looks
 * for words that usually go with one and asks the author whether the label fits. It never labels
 * a story, and finding nothing says nothing: these lists miss a great deal, so the answer readers
 * see is always the author's.
 *
 * Only two things keep a story back for a person to look at (choosology_label_check_hold()):
 *   - plenty of explicit words in a story its author didn't label as explicit
 *   - explicit words and somebody under 18 in the same story, whatever the labels say
 * Everything else only asks, because its words turn up in too many stories that need no label.
 */

/** How many different explicit words, or how many in all, make "plenty". */
const CHOOSOLOGY_LABEL_CHECK_SURE_WORDS = 3;
const CHOOSOLOGY_LABEL_CHECK_SURE_COUNT = 6;

/** @return array<string,string> label id (and 'minor') => one pattern */
function choosology_label_check_patterns(): array
{
	static $made = null;
	if ($made === null) {
		$made = array();
		foreach (require __DIR__ . '/label-check-words.php' as $label => $words) {
			$made[$label] = '~(?<![\p{L}\p{N}])(?:' . strtr(implode('|', $words), array(
				'{self}' => '(?:my|your|him|her|it|our|them)sel(?:f|ves)',
				'{own}' => '(?:my|your|his|her|its|our|their)',
				' ?' => '\s*',
				' ' => '\s+',
			)) . ')(?![\p{L}\p{N}])~iu';
		}
	}
	return $made;
}

/**
 * Pure: every match for one label, each word once with its count and places.
 *
 * @param list<array{place:array<string,mixed>,text:string}> $story from choosology_publish_check_story()
 * @return array{items:list<array<string,mixed>>,count:int}
 */
function choosology_label_check_find(array $story, string $pattern): array
{
	$items = array();
	$count = 0;
	foreach ($story as $part) {
		$text = str_replace("\u{2019}", "'", mb_convert_encoding((string) $part['text'], 'UTF-8', 'UTF-8'));
		if (preg_match_all($pattern, $text, $m) === false) {
			throw new RuntimeException('Label check failed: ' . preg_last_error_msg());
		}
		foreach ($m[0] as $as) {
			$word = mb_strtolower(preg_replace('/\s+/u', ' ', $as) ?? $as, 'UTF-8');
			$items[$word] = $items[$word] ?? array('word' => $word, 'count' => 0, 'places' => array());
			$items[$word]['count']++;
			$count++;
			if (!in_array($part['place'], $items[$word]['places'], true)) {
				$items[$word]['places'][] = $part['place'];
			}
		}
	}
	return array('items' => array_values($items), 'count' => $count);
}

/** Check: subjects that readers can choose to avoid. */
function choosology_publish_check_labels(array $story): array
{
	$patterns = choosology_label_check_patterns();
	$out = array();
	foreach ($patterns as $label => $pattern) {
		if ($label === 'explicit' || $label === 'minor') {
			continue;
		}
		$found = choosology_label_check_find($story, $pattern);
		if ($found['count'] > 0) {
			$out[] = array('check' => 'labels', 'category' => 'label', 'label' => $label, 'items' => $found['items']);
		}
	}
	$explicit = choosology_label_check_find($story, $patterns['explicit']);
	if ($explicit['count'] === 1) {
		$out[] = array('check' => 'labels', 'category' => 'label', 'label' => 'sexual', 'items' => $explicit['items']);
	} elseif ($explicit['count'] > 1) {
		$out[] = array(
			'check' => 'labels', 'category' => 'label', 'label' => 'explicit', 'items' => $explicit['items'],
			'sure' => count($explicit['items']) >= CHOOSOLOGY_LABEL_CHECK_SURE_WORDS || $explicit['count'] >= CHOOSOLOGY_LABEL_CHECK_SURE_COUNT,
		);
		$minor = choosology_label_check_find($story, $patterns['minor']);
		if ($minor['count'] > 0) {
			$out[] = array('check' => 'labels', 'category' => 'minor', 'items' => $minor['items'], 'sure' => true);
		}
	}
	return $out;
}

/**
 * Pure: why a person has to look at the story before readers find it; empty when nobody does.
 *
 * @param list<array<string,mixed>> $findings
 * @param list<string> $labels what the author labelled
 * @return list<string> 'unlabelled_explicit', 'minor'
 */
function choosology_label_check_hold(array $findings, array $labels): array
{
	$why = array();
	foreach ($findings as $f) {
		if (empty($f['sure'])) {
			continue;
		}
		if ($f['category'] === 'minor') {
			$why[] = 'minor';
		} elseif (($f['label'] ?? '') === 'explicit' && !in_array('explicit', $labels, true)) {
			$why[] = 'unlabelled_explicit';
		}
	}
	return $why;
}
