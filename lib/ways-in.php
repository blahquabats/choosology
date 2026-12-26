<?php
declare(strict_types=1);

/**
 * How readers get to the screen being written: over its text in both editors
 * (vised/screeneditor.php, lite/screen.php). One line, which opens to every screen with a choice
 * that leads here, the last words of it, and the choice: what the reader has just read.
 * A "story" is as in lib/write-helpers.php; only its screens and begin are used.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/write-helpers.php';

/** Ways in shown at once; the rest are behind "more". */
const CHOOSOLOGY_WAYS_IN_SHOWN = 6;
const CHOOSOLOGY_WAYS_IN_WORDS = 200;

/** Pure: how a screen's text ends, as plain text, from the start of a sentence when there is one near. */
function choosology_ways_in_ending(string $stored, int $max = CHOOSOLOGY_WAYS_IN_WORDS): string
{
	/* Blocks and line breaks part words; bold and the like don't. */
	$text = preg_replace(array('~</?(?:p|div|br|hr|h[1-6]|ul|ol|li|table|t[rdh]|blockquote|pre|img|iframe|video)\b[^>]*>~i', '/<[^>]*>/'), array(' ', ''), choosology_stored_html($stored));
	$text = str_replace("\u{A0}", ' ', html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	$text = trim((string) preg_replace('/\s+/u', ' ', $text));
	if (mb_strlen($text, 'UTF-8') <= $max) {
		return $text;
	}
	$end = mb_substr($text, -$max, null, 'UTF-8');
	if (preg_match('/^(.{0,' . intdiv($max, 2) . '}?[.!?…][”’"\')]*) (.+)$/us', $end, $m)) {
		return '… ' . $m[2];
	}
	return '…' . (preg_match('/^\S* (.+)$/us', $end, $m) ? $m[1] : $end);
}

/** The story as far as a screen's ways in go: that screen and the ones with a choice to it. @param array<string,mixed> $screen its advscreens row */
function choosology_ways_in_story(mysqli $db, array $adv, array $screen): array
{
	$where = implode(' OR ', array_map(static fn(int $i): string => "choice$i LIKE ?", range(1, CHOOSOLOGY_WRITE_CHOICES)));
	$rows = choosology_db_all(
		$db,
		"SELECT id, name, text, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8 FROM advscreens
		 WHERE advused = ? AND IFNULL(deleted, 0) NOT IN (1, '1') AND ($where) ORDER BY id",
		array_merge(array((string) $adv['id']), array_fill(0, CHOOSOLOGY_WRITE_CHOICES, '%' . choosology_choice_delimiter() . (int) $screen['id'] . '%'))
	);
	return array('begin' => (int) $adv['begin'], 'screens' => array_column($rows, null, 'id') + array((int) $screen['id'] => $screen));
}

/** @param callable(int,string):string $open the button that opens a screen, given its id and name */
function choosology_ways_in_html(array $story, int $sid, callable $open): string
{
	if ($sid === $story['begin']) {
		return '<p class="ways-line">' . th('write.screen.starts') . '</p>';
	}
	/* A choice that comes back to the same screen isn't how anyone first gets to it. */
	$ways = array_values(array_filter(choosology_write_ways_in($story, $sid), static fn(array $w): bool => $w['from'] !== $sid));
	if (!$ways) {
		return '<p class="ways-line">' . th('write.screen.no_way_in') . '</p>';
	}
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$items = array();
	foreach ($ways as $way) {
		$from = $story['screens'][$way['from']];
		$name = choosology_write_name($from);
		$ending = choosology_ways_in_ending((string) $from['text']);
		$items[] = '<li><p class="ways-from"><b>' . $h($name) . '</b>' . (choosology_write_is_empty($from) ? ' <span class="ways-empty">' . th('write.list.empty') . '</span>' : '') . '</p>'
			. ($ending !== '' ? '<p class="ways-ending">' . $h($ending) . '</p>' : '')
			. '<p class="ways-choice"><span aria-hidden="true">&rarr;</span> “' . $h($way['text']) . '”</p>' . $open((int) $way['from'], $name) . '</li>';
	}
	$more = array_slice($items, CHOOSOLOGY_WAYS_IN_SHOWN);
	return '<details class="ways-in" data-ways-in><summary>' . th('write.screen.way_in', array('choice' => $ways[0]['text'], 'more' => count($ways) - 1), array(
		'screen' => '<b>' . $h(choosology_write_name($story['screens'][$ways[0]['from']])) . '</b>',
	)) . '</summary><ul>' . implode('', array_slice($items, 0, CHOOSOLOGY_WAYS_IN_SHOWN)) . '</ul>'
		. ($more ? '<details class="ways-more"><summary>' . th('write.screen.ways_more', array('n' => count($more))) . '</summary><ul>' . implode('', $more) . '</ul></details>' : '')
		. '</details>';
}
