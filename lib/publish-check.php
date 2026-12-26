<?php
/**
 * Publish check: looks a story over when it is about to be listed and, if
 * something needs a second look, warns the author before it goes public. The
 * author always decides; what was found goes along to Admin -> Adventure Review.
 *
 * To add a check: write a function that takes the story from
 * choosology_publish_check_story() and returns findings, and list it in
 * choosology_publish_checks(). A finding is
 *   array('check' => id, 'category' => id, 'items' => list of
 *     array('word' => text, 'count' => n, 'places' => list of place))
 * and a place is array('field' => 'title'|'description'|'tags') or
 * array('field' => 'screen', 'id' => n, 'name' => text). A finding about screens rather
 * than words has one item with word '' and the screens as its places. Each category needs its
 * wording in scripts/publish-check.js and choosology_write_check_html() (editor.publish_check.*).
 * A finding that a content label would answer (lib/content-labels.php) names it in 'label'.
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/content-labels.php';
require_once __DIR__ . '/label-check.php';

/** Most different words one finding reports, and most places per word. */
const CHOOSOLOGY_PUBLISH_CHECK_MAX_ITEMS = 12;
const CHOOSOLOGY_PUBLISH_CHECK_MAX_PLACES = 4;

/** @return array<string,callable(array):array> */
function choosology_publish_checks(): array
{
	return array(
		'language' => 'choosology_publish_check_language',
		'labels' => 'choosology_publish_check_labels',
		'empty_screens' => 'choosology_publish_check_empty_screens',
		'back_to_start' => 'choosology_publish_check_back_to_start',
	);
}

/**
 * Pure: whether the author's labels already say what a finding is about. "I'd rather not say"
 * answers for every label but the explicit one, which readers have to be told about.
 *
 * @param list<string> $labels
 */
function choosology_publish_check_answered(array $finding, array $labels, string $stated): bool
{
	$label = $finding['label'] ?? '';
	return $label !== '' && (in_array($label, $labels, true)
		|| ($label === 'sexual' && in_array('explicit', $labels, true))
		|| ($label !== 'explicit' && $stated === 'unsaid'));
}

/** Pure: stored or typed markup as the words a reader sees. */
function choosology_publish_check_plain(string $html): string
{
	$text = choosology_stored_html($html);
	/* Tags that split words become spaces; styling inside a word just goes. */
	$text = preg_replace('#</?(?:p|br|div|li|ul|ol|td|th|tr|table|h[1-6]|blockquote|hr|img)\b[^>]*>#i', ' ', $text) ?? $text;
	$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$text = str_replace(array("\xC2\xAD", "\xE2\x80\x8B"), '', $text);
	return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
}

/**
 * Pure: whether a screen gives readers nothing: no words and no picture or video in
 * its text. The graph editor greys the same screens (ChoosologyPanels.screenIsEmpty()).
 */
function choosology_publish_check_screen_empty(string $html): bool
{
	return choosology_publish_check_plain($html) === ''
		&& !preg_match('/<(?:img|video|audio|iframe|svg|object|embed)\b/i', choosology_stored_html($html));
}

/**
 * The parts of a story the checks read. Title, notes and tags are the ones being
 * saved, not yet in the database.
 *
 * @param list<array<string,mixed>> $screenRows advscreens rows
 * @param int $begin the first screen, or 0 when it isn't known
 * @return list<array{place:array<string,mixed>,text:string,empty?:bool,back?:bool}>
 */
function choosology_publish_check_story(string $title, string $description, string $tags, array $screenRows, int $begin = 0): array
{
	$parts = array(
		array('place' => array('field' => 'title'), 'text' => choosology_publish_check_plain($title)),
		array('place' => array('field' => 'description'), 'text' => choosology_publish_check_plain($description)),
		array('place' => array('field' => 'tags'), 'text' => str_replace(',', ' , ', choosology_publish_check_plain($tags))),
	);
	$delim = choosology_choice_delimiter();
	foreach ($screenRows as $row) {
		$name = choosology_publish_check_plain((string) ($row['name'] ?? ''));
		$text = array($name, choosology_publish_check_plain((string) ($row['text'] ?? '')));
		$back = false;
		for ($i = 1; $i <= 8; $i++) {
			$choice = explode($delim, (string) ($row['choice' . $i] ?? ''), 2);
			$text[] = choosology_publish_check_plain($choice[0]);
			$back = $back || ($begin > 0 && (int) ($choice[1] ?? 0) === $begin);
		}
		$parts[] = array(
			'place' => array('field' => 'screen', 'id' => (int) ($row['id'] ?? 0), 'name' => $name),
			'empty' => choosology_publish_check_screen_empty((string) ($row['text'] ?? '')),
			'back' => $back,
			/* The bar keeps the end of one piece from joining the start of the next. */
			'text' => implode(' | ', array_filter($text, static function (string $t): bool {
				return $t !== '';
			})),
		);
	}
	return $parts;
}

/**
 * Pure: the word list as matching rules, with the site's changes applied.
 *
 * @return array<string,array{id:string,category:string,source:string,inside:bool,exceptions:string,next:string,name:bool}>
 */
function choosology_publish_check_rules(array $list, array $local): array
{
	$source = static function (string $match): string {
		$alts = array();
		foreach (explode('|', $match) as $alt) {
			$re = preg_quote(trim($alt), '~');
			$re = str_replace('\*', '+', $re);
			$alts[] = preg_replace('/(?:\\\\-| )+/', '[\s\-]+', $re);
		}
		usort($alts, static function (string $a, string $b): int {
			return strlen($b) <=> strlen($a);
		});
		return '(?:' . implode('|', $alts) . ')';
	};
	$rules = array();
	foreach (array_merge($list, $local['extra']) as $entry) {
		$id = (string) $entry['id'];
		if (in_array($id, $local['ignore'], true)
			|| ((int) ($entry['severity'] ?? 4) < $local['min_severity'] && !in_array($id, $local['keep'], true))) {
			continue;
		}
		$category = $entry['category'] ?? $local['category'][$id] ?? '';
		foreach ($local['tag_category'] as $tag => $cat) {
			if ($category === '' && in_array($tag, $entry['tags'] ?? array(), true)) {
				$category = $cat;
			}
		}
		$src = $source((string) $entry['match']);
		$inside = in_array($id, $local['inside_words'], true);
		$exceptions = array();
		if ($inside) {
			foreach (array_merge($entry['exceptions'] ?? array(), $local['exceptions'][$id] ?? array()) as $ex) {
				$exceptions[] = str_replace('\*', $src, preg_quote($ex, '~'));
			}
		}
		$rules[$id] = array(
			'id' => $id,
			'category' => $category !== '' ? $category : 'strong',
			'source' => $inside ? '\p{L}*' . $src . '\p{L}*' : $src . 's?',
			'inside' => $inside,
			'exceptions' => $exceptions ? '~^(?:' . implode('|', $exceptions) . ')$~iu' : '',
			'next' => isset($local['unless_next'][$id]) ? '~^[\s\-]+(?:' . implode('|', $local['unless_next'][$id]) . ')\b~iu' : '',
			'name' => in_array($id, $local['names'], true),
		);
	}
	return $rules;
}

/** The rules for the site's own list, and one pattern that finds any of them. */
function choosology_publish_check_language_rules(): array
{
	static $made = null;
	if ($made === null) {
		$list = json_decode((string) file_get_contents(__DIR__ . '/wordlists/profanity-en.json'), true);
		if (!is_array($list) || !$list) {
			throw new RuntimeException('The word list could not be read.');
		}
		$rules = choosology_publish_check_rules($list, require __DIR__ . '/publish-check-words.php');
		$sources = array_column($rules, 'source');
		/* Phrases before the words inside them. */
		usort($sources, static function (string $a, string $b): int {
			return strlen($b) <=> strlen($a);
		});
		$made = array($rules, '~(?<![\p{L}\p{N}])(?:' . implode('|', $sources) . ')(?![\p{L}\p{N}])~iu');
	}
	return $made;
}

/** Check: strong language, sexual words and slurs. */
function choosology_publish_check_language(array $story): array
{
	list($rules, $any) = choosology_publish_check_language_rules();
	$ruleFor = array();
	$found = array();
	foreach ($story as $part) {
		$text = mb_convert_encoding((string) $part['text'], 'UTF-8', 'UTF-8');
		$n = preg_match_all($any, $text, $m, PREG_OFFSET_CAPTURE);
		if ($n === false) {
			throw new RuntimeException('Language check failed: ' . preg_last_error_msg());
		}
		foreach ($m[0] as $hit) {
			list($as, $at) = $hit;
			$word = mb_strtolower(preg_replace('/[\s\-]+/u', ' ', $as) ?? $as, 'UTF-8');
			if (!array_key_exists($word, $ruleFor)) {
				$ruleFor[$word] = null;
				foreach ($rules as $rule) {
					if (preg_match('~^' . $rule['source'] . '$~iu', $as)
						&& !($rule['exceptions'] !== '' && preg_match($rule['exceptions'], $as))) {
						$ruleFor[$word] = $rule;
						break;
					}
				}
			}
			$rule = $ruleFor[$word];
			if ($rule === null
				|| ($rule['name'] && preg_match('/^\p{Lu}\p{Ll}/u', $as))
				|| ($rule['next'] !== '' && preg_match($rule['next'], substr($text, $at + strlen($as), 40)))) {
				continue;
			}
			$item = &$found[$rule['category']][$word];
			$item = $item ?? array('word' => $word, 'count' => 0, 'places' => array());
			$item['count']++;
			if (!in_array($part['place'], $item['places'], true)) {
				$item['places'][] = $part['place'];
			}
			unset($item);
		}
	}
	$out = array();
	foreach (array('slur', 'strong', 'sexual') as $category) {
		if (!empty($found[$category])) {
			$out[] = array(
				'check' => 'language', 'category' => $category, 'items' => array_values($found[$category]),
				'label' => array('slur' => 'hate', 'strong' => 'language', 'sexual' => 'sexual')[$category],
			);
		}
	}
	return $out;
}

/** Check: screens with nothing in them. */
function choosology_publish_check_empty_screens(array $story): array
{
	return choosology_publish_check_marked_screens($story, 'empty', 'empty_screens', 'empty');
}

/** Check: choices that lead back to the first screen. Readers never see one: "Start over" does that. */
function choosology_publish_check_back_to_start(array $story): array
{
	return choosology_publish_check_marked_screens($story, 'back', 'back_to_start', 'back');
}

/** One finding naming every screen that choosology_publish_check_story() marked $mark. */
function choosology_publish_check_marked_screens(array $story, string $mark, string $check, string $category): array
{
	$places = array_column(array_filter($story, static fn(array $part): bool => !empty($part[$mark])), 'place');
	return $places ? array(array(
		'check' => $check,
		'category' => $category,
		'items' => array(array('word' => '', 'count' => count($places), 'places' => $places)),
	)) : array();
}

/**
 * Run every check. One that breaks is logged and skipped: a fault here must
 * never stop someone publishing.
 *
 * @return list<array<string,mixed>>
 */
function choosology_publish_check_run(array $story, ?array $checks = null): array
{
	$out = array();
	foreach ($checks ?? choosology_publish_checks() as $id => $check) {
		try {
			foreach ($check($story) as $finding) {
				$out[] = $finding;
			}
		} catch (Throwable $e) {
			error_log('Publish check "' . $id . '" failed: ' . $e->getMessage());
		}
	}
	return choosology_publish_check_merge($out);
}

/**
 * Pure: one finding per label, so two checks that hear the same thing ask once. Sexual words say
 * nothing more once the story looks explicit.
 */
function choosology_publish_check_merge(array $findings): array
{
	$out = array();
	$at = array();
	$explicit = in_array('explicit', array_column($findings, 'label'), true);
	foreach ($findings as $f) {
		$label = $f['label'] ?? '';
		if ($label === 'sexual' && $explicit) {
			continue;
		}
		if ($label === '' || !isset($at[$label])) {
			$at[$label] = count($out);
			$out[] = $f;
			continue;
		}
		$words = array_column($out[$at[$label]]['items'], 'word');
		foreach ($f['items'] as $item) {
			if (!in_array($item['word'], $words, true)) {
				$out[$at[$label]]['items'][] = $item;
			}
		}
	}
	return $out;
}

/** Pure: findings the author still has to look at (what their labels already say is left out). */
function choosology_publish_check_to_warn(array $findings, array $labels, string $stated = ''): array
{
	return array_values(array_filter($findings, static fn(array $f): bool => !choosology_publish_check_answered($f, $labels, $stated)));
}

/** Pure: findings as the warning shows them: cut to size, with their label's name. */
function choosology_publish_check_shown(array $findings): array
{
	return array_map(static fn(array $f): array => isset($f['label']) ? $f + array('label_name' => choosology_label_text($f['label'])[0]) : $f, choosology_publish_check_trim($findings));
}

/**
 * Pure: names what the author was shown, one short mark for each thing found, so "Publish anyway"
 * covers those and not ones added since. Counts and places don't matter.
 */
function choosology_publish_check_fingerprint(array $findings): string
{
	$marks = array();
	foreach ($findings as $f) {
		foreach ($f['items'] as $item) {
			/* With no word, the places are what was found. */
			$marks[] = substr(hash('sha256', ($f['label'] ?? $f['category']) . '/' . ($item['word'] !== '' ? $item['word'] : json_encode(array_column($item['places'], 'id')))), 0, 10);
		}
	}
	sort($marks);
	return implode('.', array_unique($marks));
}

/**
 * Pure: whether an "I've seen this" from the browser covers everything there is to warn about.
 * Labels added in the warning itself leave less than the author saw, which is covered too.
 */
function choosology_publish_check_acknowledged(array $toWarn, string $ack): bool
{
	return !$toWarn || !array_diff(explode('.', choosology_publish_check_fingerprint($toWarn)), explode('.', $ack));
}

/** Pure: findings cut to a readable size, with how many were left out. */
function choosology_publish_check_trim(array $findings): array
{
	foreach ($findings as &$f) {
		$f['more'] = max(0, count($f['items']) - CHOOSOLOGY_PUBLISH_CHECK_MAX_ITEMS);
		$f['items'] = array_slice($f['items'], 0, CHOOSOLOGY_PUBLISH_CHECK_MAX_ITEMS);
		foreach ($f['items'] as &$item) {
			$max = $item['word'] !== '' ? CHOOSOLOGY_PUBLISH_CHECK_MAX_PLACES : CHOOSOLOGY_PUBLISH_CHECK_MAX_ITEMS;
			$item['more_places'] = max(0, count($item['places']) - $max);
			$item['places'] = array_slice($item['places'], 0, $max);
		}
		unset($item);
	}
	unset($f);
	return $findings;
}

/** Check a stored story, using the title, notes and tags about to be saved. */
function choosology_publish_check_for(mysqli $db, int $advid, string $title, string $description, string $tags, int $begin): array
{
	$screens = choosology_db_all(
		$db,
		'SELECT id, name, text, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8
		 FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) <> 1 ORDER BY id',
		array((string) $advid)
	);
	return choosology_publish_check_run(choosology_publish_check_story($title, $description, $tags, $screens, $begin));
}

/**
 * Keep the result with the story for Adventure Review; null clears it.
 *
 * @param list<string> $hold why a person has to look first (choosology_label_check_hold())
 */
function choosology_publish_check_store(mysqli $db, int $advid, ?array $findings, array $hold = array()): void
{
	$json = $findings
		? json_encode(array('at' => date('Y-m-d H:i:s'), 'hold' => $hold, 'findings' => choosology_publish_check_trim($findings)), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
		: null;
	choosology_db_exec($db, 'UPDATE advs SET publish_check = ? WHERE id = ? LIMIT 1', array($json, $advid));
}
