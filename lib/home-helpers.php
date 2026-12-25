<?php
/**
 * What Home shows, Classic (home.php, ajax/homestory.php) and Lite (lite/index.php):
 *
 *   visitors  the Experiment of the Day with its first page open, and more to read beside it
 *   members   their binders (one click from the editor), the Experiment of the Day, more to read
 *
 * The open story is only ever one an admin approved (lib/daily-adventure.php). The cards beside
 * it fill themselves: mostly top rated, some just published, some nobody has rated yet.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/adventure-review-helpers.php';
require_once __DIR__ . '/daily-adventure.php';
require_once __DIR__ . '/story-cards.php';
require_once __DIR__ . '/story-metrics.php';
require_once __DIR__ . '/shelf-helpers.php';
require_once __DIR__ . '/publish-check.php';
require_once __DIR__ . '/play-surface.php';
require_once __DIR__ . '/../font-options.php';

/** Lab news older than this is reached by a plain link: an old headline on Home makes the place look shut. */
const CHOOSOLOGY_HOME_NEWS_DAYS = 90;
/** Room for binders on Home's shelf, in px; it never wraps. */
const CHOOSOLOGY_HOME_SHELF_WIDTH = 430;

/**
 * Pure: up to $n ids, taking 3 from the first list for every 1 from each of the others
 * (top rated, just published, unrated), no id twice. A short list's places go to the rest.
 *
 * @param list<list<int>> $lists
 * @return list<int>
 */
function choosology_home_mix(array $lists, int $n): array
{
	$turns = array(0, 1, 0, 2, 0);
	$out = array();
	for ($i = 0; count($out) < $n && array_filter($lists); $i++) {
		$from = $turns[$i % count($turns)];
		while (!empty($lists[$from])) {
			$id = array_shift($lists[$from]);
			if (!in_array($id, $out, true)) {
				$out[] = $id;
				break;
			}
		}
	}
	return $out;
}

/**
 * Stories to offer on Home, a different handful each time: findable ones with no content labels
 * (nobody asked for these), nothing this reader keeps back, and not the member's own.
 *
 * @param list<int> $without ids shown elsewhere on the page
 * @return list<array<string,mixed>> card rows (choosology_story_card_rows())
 */
function choosology_home_reading(mysqli $db, int $n, array $without = array(), string $user = ''): array
{
	$where = choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a', true) . " AND a.content_labels = '' AND a.labels_suggested = '' AND IFNULL(a.content_flags, '') = ''";
	if ($without) {
		$where .= ' AND a.id NOT IN (' . implode(',', array_map('intval', $without)) . ')';
	}
	if ($user !== '') {
		$where .= " AND a.user <> '" . mysqli_real_escape_string($db, $user) . "'";
	}
	$ids = static function (string $more, string $order, int $limit) use ($db, $where): array {
		$rows = choosology_db_all($db, "SELECT a.id FROM advs a INNER JOIN advscreens s ON s.id = a.`begin` WHERE $where $more ORDER BY $order LIMIT $limit");
		$found = array_map('intval', array_column($rows, 'id'));
		shuffle($found);
		return $found;
	};
	$picked = choosology_home_mix(array(
		$ids("AND a.rating NOT IN ('NA', '') AND " . choosology_top_rated_min_sql('a'), 'CAST(a.rating AS DECIMAL(4,2)) DESC, a.id DESC', 24),
		$ids('', 'COALESCE(a.published, a.created) DESC, a.id DESC', 12),
		$ids('AND ' . choosology_archives_sql('a'), 'RAND()', $n),
	), $n);
	if (!$picked) {
		return array();
	}
	$list = implode(',', $picked);
	return choosology_story_card_rows($db, "a.id IN ($list)", "ORDER BY FIELD(a.id, $list)");
}

/** How many experiments this reader can find in Browse. */
function choosology_home_story_count(mysqli $db): int
{
	return (int) choosology_db_value($db, 'SELECT COUNT(*) FROM advs a INNER JOIN advscreens s ON s.id = a.`begin` WHERE ' . choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a'));
}

/**
 * A story's first page, ready to show with its choices open; null if it has none.
 *
 * @return array{id:int,title:string,user:string,adv:array<string,mixed>,begin:int,read:array<string,string>,text:string,excerpt:string,long:bool,choices:list<array{label:string,target:int}>}|null
 */
function choosology_home_story(mysqli $db, ?int $id): ?array
{
	$adv = $id === null ? null : choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
	$screen = $adv === null ? null : choosology_db_one($db, 'SELECT * FROM advscreens WHERE id = ? AND advused = ?', array((int) $adv['begin'], (string) $id));
	if ($screen === null) {
		return null;
	}
	$choices = array();
	for ($i = 1; $i <= 8; $i++) {
		$parts = explode(choosology_choice_delimiter(), (string) ($screen['choice' . $i] ?? ''));
		if ($parts[0] !== '' && (int) ($parts[1] ?? 0) > 0 && (int) $parts[1] !== (int) $adv['begin']) {
			$choices[] = array('label' => choosology_choice_label_html($parts[0]), 'target' => (int) $parts[1]);
		}
	}
	$text = choosology_screen_body_html($screen['text'] ?? '');
	$plain = choosology_publish_check_plain((string) ($screen['text'] ?? ''));
	$title = choosology_title_text($adv['title']);
	return array(
		'id' => (int) $id,
		'title' => $title !== '' ? $title : t('browse.card.untitled', array('id' => (int) $id)),
		'user' => (string) $adv['user'],
		'adv' => $adv,
		'begin' => (int) $adv['begin'],
		'read' => choosology_adv_reading_presentation($adv, $screen),
		'text' => $text,
		'excerpt' => mb_strlen($plain) > 260 ? rtrim(mb_substr($plain, 0, 259)) . '…' : $plain,
		/* Lite can't measure: more words than fit its box, or anything with a picture, gets "Keep reading". */
		'long' => mb_strlen($plain) > 700 || preg_match('/<(?:img|video|iframe)\b/i', $text) === 1,
		'choices' => $choices,
	);
}

/**
 * The member's most recently edited binders that fit on Home's shelf, last edited first,
 * and how many screens of the first are still empty. No binders: nothing written yet.
 *
 * @return array{binders:list<array<string,mixed>>,empty:int}
 */
function choosology_home_shelf(mysqli $db, string $user): array
{
	$binders = array();
	$room = CHOOSOLOGY_HOME_SHELF_WIDTH;
	foreach (choosology_shelf_for($db, $user, 8)['binders'] as $b) {
		$room -= $b['width'] + 4;
		if ($binders && $room < 0) {
			break;
		}
		$binders[] = $b;
	}
	$empty = 0;
	if ($binders) {
		foreach (choosology_db_all($db, "SELECT text FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) NOT IN (1, '1')", array((string) $binders[0]['id'])) as $s) {
			$empty += choosology_publish_check_screen_empty((string) ($s['text'] ?? '')) ? 1 : 0;
		}
	}
	return array('binders' => $binders, 'empty' => $empty);
}

/**
 * The newest lab note, while it is recent enough to be news.
 *
 * @param list<array<string,mixed>> $feed choosology_build_recent_feed()
 * @return array<string,mixed>|null
 */
function choosology_home_news(array $feed, ?int $now = null): ?array
{
	$item = $feed[0] ?? null;
	$at = $item === null ? false : strtotime((string) $item['whenposted']);
	return $at !== false && $at > ($now ?? time()) - 86400 * CHOOSOLOGY_HOME_NEWS_DAYS ? $item : null;
}

/** Notes as one plain line for a card. */
function choosology_home_card_note(array $row): string
{
	$note = choosology_publish_check_plain((string) ($row['description'] ?? ''));
	return mb_strlen($note) > 120 ? rtrim(mb_substr($note, 0, 119)) . '…' : $note;
}

/** One of Classic Home's cards: the story's binder colour on its edge, title, author, notes, length. */
function choosology_home_card_html(array $row): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$id = (int) $row['aid'];
	$title = choosology_title_text($row['advtitle']);
	$colors = choosology_shelf_colors_for($row);
	$length = choosology_story_metrics_html($row, 'classic');
	return '<a class="home-card" href="#/view/' . $id . '" style="--spine: ' . $colors['spine'] . '; --band: ' . $colors['band'] . '">'
		. '<span class="home-card-title">' . $h($title !== '' ? $title : t('browse.card.untitled', array('id' => $id))) . '</span>'
		. '<span class="home-card-by">' . th('browse.by', array('author' => (string) $row['advuser'])) . '</span>'
		. '<span class="home-card-note">' . $h(choosology_home_card_note($row)) . '</span>'
		. ($length !== '' ? '<span class="home-card-length">' . $length . '</span>' : '') . '</a>';
}

/**
 * Classic Home's open story: the page as its readers see it, with every choice a link into it.
 *
 * @param array<string,mixed> $story choosology_home_story()
 * @param bool $another whether another approved story can take its place
 */
function choosology_home_story_html(array $story, bool $today, bool $another): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$id = $story['id'];
	$style = static fn(string $css): string => $css === '' ? '' : ' style="' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '"';
	$choices = '';
	foreach ($story['choices'] as $c) {
		$choices .= '<a class="home-choice" href="#/view/' . $id . '/' . $c['target'] . '"' . $style($story['read']['choice']) . '>' . $c['label'] . '</a>';
	}
	if ($choices === '') {
		$choices = '<a class="home-choice" href="#/view/' . $id . '"' . $style($story['read']['choice']) . '>' . th('browse.home.start_reading') . '</a>';
	}
	return '<section class="home-story" data-story="' . $id . '" aria-labelledby="home_story_title">'
		. '<header class="home-bar"><div><p class="home-bar-small">' . ($today ? th('browse.home.daily') : th('browse.home.also_picked')) . '</p>'
		. '<h2 id="home_story_title">' . $h($story['title']) . '</h2>'
		. choosology_home_facts_html($story) . '</div>'
		. ($another ? '<button type="button" class="home-btn" data-home-another>' . th('browse.home.another') . '</button>' : '') . '</header>'
		. '<div class="home-page"' . $style($story['read']['background']) . '>'
		. '<div class="home-page-text"' . $style($story['read']['panel']) . '><div' . $style($story['read']['text']) . '>' . $story['text'] . '</div></div>'
		. '<a class="home-page-more" href="#/view/' . $id . '" hidden>' . th('browse.home.keep_reading') . '</a>'
		. '<nav class="home-choices"' . $style($story['read']['panel']) . ' aria-label="' . ta('reader.choices.label') . '">' . $choices . '</nav></div></section>';
}

/** The line under an open story's title: who wrote it, how long it takes and its shape. */
function choosology_home_facts_html(array $story, bool $yours = false): string
{
	$length = choosology_story_metrics_html($story['adv'], 'classic');
	return '<p class="home-facts"><span>'
		. ($yours ? th('browse.home.daily_yours') : th('browse.home.byline', array(), array('author' => choosology_author_byline_html($story['user'], 'classic', 'home-author')))) . '</span>'
		. ($length !== '' ? '<span class="home-card-length">' . $length . '</span>' : '') . '</p>';
}
