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
 * wording in scripts/publish-check.js (editor.publish_check.*).
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/db-helpers.php';

/** Most different words one finding reports, and most places per word. */
const CHOOSOLOGY_PUBLISH_CHECK_MAX_ITEMS = 12;
const CHOOSOLOGY_PUBLISH_CHECK_MAX_PLACES = 4;

/** @return array<string,callable(array):array> */
function choosology_publish_checks(): array
{
	return array(
		'language' => 'choosology_publish_check_language',
		'empty_screens' => 'choosology_publish_check_empty_screens',
	);
}

/**
 * Categories the author has already declared with a content flag, so there is
 * nothing to warn about. Slurs are never covered by a flag.
 *
 * @param list<string> $contentFlags
 * @return list<string>
 */
function choosology_publish_check_declared(array $contentFlags): array
{
	return in_array('mature', $contentFlags, true) ? array('strong', 'sexual') : array();
}

/** Pure: stored or typed markup as the words a reader sees. */
function choosology_publish_check_plain(string $html): string
{
	$text = htmlspecialchars_decode(htmlspecialchars_decode($html));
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
		&& !preg_match('/<(?:img|video|audio|iframe|svg|object|embed)\b/i', htmlspecialchars_decode(htmlspecialchars_decode($html)));
}

/**
 * The parts of a story the checks read. Title, notes and tags are the ones being
 * saved, not yet in the database.
 *
 * @param list<array<string,mixed>> $screenRows advscreens rows
 * @return list<array{place:array<string,mixed>,text:string,empty?:bool}>
 */
function choosology_publish_check_story(string $title, string $description, string $tags, array $screenRows): array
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
		for ($i = 1; $i <= 8; $i++) {
			$text[] = choosology_publish_check_plain(explode($delim, (string) ($row['choice' . $i] ?? ''))[0]);
		}
		$parts[] = array(
			'place' => array('field' => 'screen', 'id' => (int) ($row['id'] ?? 0), 'name' => $name),
			'empty' => choosology_publish_check_screen_empty((string) ($row['text'] ?? '')),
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
			$out[] = array('check' => 'language', 'category' => $category, 'items' => array_values($found[$category]));
		}
	}
	return $out;
}

/** Check: screens with nothing in them. */
function choosology_publish_check_empty_screens(array $story): array
{
	$places = array();
	foreach ($story as $part) {
		if (!empty($part['empty'])) {
			$places[] = $part['place'];
		}
	}
	return $places ? array(array(
		'check' => 'empty_screens',
		'category' => 'empty',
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
	return $out;
}

/** Findings the author still has to look at (what a content flag declares is left out). */
function choosology_publish_check_to_warn(array $findings, array $contentFlags): array
{
	$declared = choosology_publish_check_declared($contentFlags);
	return array_values(array_filter($findings, static function (array $f) use ($declared): bool {
		return !in_array($f['category'], $declared, true);
	}));
}

/**
 * Pure: names what the author was shown, so "Publish anyway" covers those words
 * and not ones added since. Counts and places don't matter.
 */
function choosology_publish_check_fingerprint(array $findings): string
{
	$keys = array();
	foreach ($findings as $f) {
		foreach ($f['items'] as $item) {
			/* With no word, the places are what was found. */
			$keys[] = $f['check'] . '/' . $f['category'] . '/' . ($item['word'] !== '' ? $item['word'] : json_encode(array_column($item['places'], 'id')));
		}
	}
	sort($keys);
	return $keys ? substr(hash('sha256', implode("\n", $keys)), 0, 24) : '';
}

/**
 * Whether an "I've seen this" from the browser covers everything there is to warn
 * about. The author may have ticked Mature themes in the warning itself, which
 * leaves less to warn about than they saw, so the full set counts too.
 */
function choosology_publish_check_acknowledged(array $toWarn, array $all, string $ack): bool
{
	return !$toWarn
		|| hash_equals(choosology_publish_check_fingerprint($toWarn), $ack)
		|| hash_equals(choosology_publish_check_fingerprint($all), $ack);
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
function choosology_publish_check_for(mysqli $db, int $advid, string $title, string $description, string $tags): array
{
	$screens = choosology_db_all(
		$db,
		'SELECT id, name, text, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8
		 FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) <> 1 ORDER BY id',
		array((string) $advid)
	);
	return choosology_publish_check_run(choosology_publish_check_story($title, $description, $tags, $screens));
}

/** Keep the result with the story for Adventure Review; null clears it. */
function choosology_publish_check_store(mysqli $db, int $advid, ?array $findings): void
{
	$json = $findings
		? json_encode(array('at' => date('Y-m-d H:i:s'), 'findings' => choosology_publish_check_trim($findings)), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
		: null;
	choosology_db_exec($db, 'UPDATE advs SET publish_check = ? WHERE id = ? LIMIT 1', array($json, $advid));
}
