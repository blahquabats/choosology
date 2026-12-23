<?php
/**
 * My Experiments as a bookshelf (mystuff/experiments.php, scripts/shelf.js, ajax/shelf.php):
 * one binder per experiment, unpublished ones on the top shelf.
 *
 *   thickness  from advs.totalwordcount, saved whenever an experiment's screens or settings
 *              are saved (choosology_story_words_update() in lib/story-metrics.php) and only read here
 *   colour     from the experiment's own colours (choosology_shelf_colors()), unless its author
 *              picked one for the binder (advs.shelf_color, NULL = match the experiment)
 *   order      users.shelf_sort: 'edited' (default), 'color', 'title' or 'hand'; the hand-made
 *              order is advs.shelf_pos (NULL = not placed yet, shown first)
 *
 * Schema: sql/shelf_setup.sql / choosology_shelf_ensure_schema().
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/story-metrics.php';
require_once __DIR__ . '/clipboard-helpers.php';
require_once __DIR__ . '/../font-options.php';

/** The palette beside "Binder color"; any other colour can be picked too. */
const CHOOSOLOGY_SHELF_PALETTE = array(
	'red' => '#a63a33',
	'orange' => '#c56a22',
	'yellow' => '#c9a227',
	'green' => '#4f7a46',
	'teal' => '#2f7a78',
	'blue' => '#3f6ea5',
	'navy' => '#2b3a63',
	'purple' => '#6b4f8a',
	'pink' => '#b8567f',
	'brown' => '#7a5230',
	'gray' => '#7a7672',
	'black' => '#2b2b2b',
);
const CHOOSOLOGY_SHELF_SORTS = array('hand', 'color', 'title', 'edited');
/** Spine width in px: an empty experiment, and the most any gets. */
const CHOOSOLOGY_SHELF_MIN_WIDTH = 36;
const CHOOSOLOGY_SHELF_MAX_WIDTH = 130;
/** A binder wears a sticky note while its newest comment from someone else is this recent. */
const CHOOSOLOGY_SHELF_NOTE_DAYS = 14;

function choosology_shelf_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$advs = choosology_db_columns($db, 'advs');
	if ($advs !== null && !isset($advs['shelf_pos'])) {
		@mysqli_query($db, 'ALTER TABLE advs ADD COLUMN shelf_pos INT NULL DEFAULT NULL');
	}
	if ($advs !== null && !isset($advs['shelf_color'])) {
		@mysqli_query($db, 'ALTER TABLE advs ADD COLUMN shelf_color VARCHAR(7) NULL DEFAULT NULL');
	}
	$users = choosology_db_columns($db, 'users');
	if ($users !== null && !isset($users['shelf_sort'])) {
		@mysqli_query($db, "ALTER TABLE users ADD COLUMN shelf_sort VARCHAR(10) NOT NULL DEFAULT 'edited'");
	}
}

/**
 * Spine width for a word count. It grows with the square root, because most experiments run
 * to a few hundred words and a few to many thousands: about 47px at 100 words, 71 at 1,000,
 * 114 at 5,000.
 */
function choosology_shelf_width(int $words): int
{
	return (int) min(CHOOSOLOGY_SHELF_MAX_WIDTH, round(CHOOSOLOGY_SHELF_MIN_WIDTH + 1.1 * sqrt(max(0, $words))));
}

/**
 * Lettering for a spine: bigger on a thick one, and as many lines as fit (three at most).
 *
 * @return array{size:int,lines:int}
 */
function choosology_shelf_lettering(int $width): array
{
	$size = $width >= 90 ? 21 : ($width >= 72 ? 18 : 15);
	return array('size' => $size, 'lines' => max(1, min(3, intdiv($width - 14, $size + 1))));
}

/** @return array{0:float,1:float,2:float} hue 0-360, saturation and lightness 0-1 */
function choosology_rgb_hsl(array $rgb): array
{
	list($r, $g, $b) = array($rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255);
	$max = max($r, $g, $b);
	$min = min($r, $g, $b);
	$d = $max - $min;
	$l = ($max + $min) / 2;
	if ($d < 0.00001) {
		return array(0.0, 0.0, $l);
	}
	$s = $d / (1 - abs(2 * $l - 1));
	if ($max === $r) {
		$h = fmod(($g - $b) / $d + 6, 6);
	} elseif ($max === $g) {
		$h = ($b - $r) / $d + 2;
	} else {
		$h = ($r - $g) / $d + 4;
	}
	return array($h * 60, min(1.0, $s), $l);
}

/** #rrggbb for a hue (0-360), saturation and lightness (0-1). */
function choosology_hsl_hex(float $h, float $s, float $l): string
{
	$a = $s * min($l, 1 - $l);
	$out = '#';
	foreach (array(0, 8, 4) as $n) {
		$k = fmod($n + $h / 30, 12);
		$out .= sprintf('%02x', (int) round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1)))));
	}
	return $out;
}

/**
 * A binder's colours, distilled from an experiment's page, panel and border colours.
 * The spine takes the hue of the most colourful of the three (the thin border counts
 * for half), brought to a binder's depth so that pale panels still make a solid spine;
 * with no colour anywhere it is grey, as dark as the border. The band is the author's own
 * colour that differs most from it. "sort" orders binders around the colour wheel, greys last.
 * A colour picked for the binder ($picked) is used for the spine exactly as it is.
 *
 * @return array{spine:string,band:string,sort:float}
 */
function choosology_shelf_colors(string $page, string $panel, string $border, string $picked = ''): array
{
	$found = array();
	foreach (array(array($panel, 1.0), array($page, 0.9), array($border, 0.5)) as $pair) {
		$rgb = choosology_hex_rgb($pair[0]);
		if ($rgb !== null) {
			$found[] = array('rgb' => $rgb, 'chroma' => (max($rgb) - min($rgb)) / 255, 'weight' => $pair[1]);
		}
	}
	if (!$found) {
		$found[] = array('rgb' => array(119, 119, 119), 'chroma' => 0.0, 'weight' => 1.0);
	}
	$main = $found[0];
	foreach ($found as $c) {
		if ($c['chroma'] * $c['weight'] > $main['chroma'] * $main['weight']) {
			$main = $c;
		}
	}
	if ($main['chroma'] < 0.06) {
		/* All greys: the border carries the depth (black on white makes a black binder). */
		$main = $found[count($found) - 1];
		$l = max(0.2, min(0.46, choosology_rgb_hsl($main['rgb'])[2]));
		$spine = choosology_hsl_hex(0, 0, $l);
		$sort = 1000 + $l;
	} else {
		list($h, , $l) = choosology_rgb_hsl($main['rgb']);
		$l = max(0.24, min(0.44, $l));
		/* Saturation from how colourful it looked, not HSL's own, which calls any pastel vivid. */
		$s = min(0.55, 1.1 * $main['chroma'] / (max($main['rgb']) / 255));
		$spine = choosology_hsl_hex($h, $s, $l);
		$sort = round($h) + $l;
	}
	$pickedRgb = choosology_hex_rgb($picked);
	if ($pickedRgb !== null) {
		$spine = strtolower($picked);
		list($h, , $l) = choosology_rgb_hsl($pickedRgb);
		$sort = (max($pickedRgb) - min($pickedRgb)) / 255 < 0.06 ? 1000 + $l : round($h) + $l;
	}

	$spineRgb = choosology_hex_rgb($spine);
	$band = null;
	$best = -1.0;
	foreach ($found as $c) {
		$d = 0;
		foreach ($c['rgb'] as $i => $v) {
			$d += ($v - $spineRgb[$i]) ** 2;
		}
		/* Plain white pages are everywhere: any colour says more about the experiment. */
		$score = sqrt($d) * (min($c['rgb']) > 244 ? 0.2 : 1);
		if ($score > $best) {
			$best = $score;
			$band = $c['rgb'];
		}
	}
	return array('spine' => $spine, 'band' => vsprintf('#%02x%02x%02x', $band), 'sort' => (float) $sort);
}

/** An experiment's binder colours from its advs row. */
function choosology_shelf_colors_for(array $adv): array
{
	return choosology_shelf_colors((string) ($adv['bg'] ?? ''), (string) ($adv['box'] ?? ''), (string) ($adv['border'] ?? ''), (string) ($adv['shelf_color'] ?? ''));
}

function choosology_shelf_palette_label(string $key): string
{
	switch ($key) {
		case 'red':
			return t('editor.shelf.color_red');
		case 'orange':
			return t('editor.shelf.color_orange');
		case 'yellow':
			return t('editor.shelf.color_yellow');
		case 'green':
			return t('editor.shelf.color_green');
		case 'teal':
			return t('editor.shelf.color_teal');
		case 'blue':
			return t('editor.shelf.color_blue');
		case 'navy':
			return t('editor.shelf.color_navy');
		case 'purple':
			return t('editor.shelf.color_purple');
		case 'pink':
			return t('editor.shelf.color_pink');
		case 'brown':
			return t('editor.shelf.color_brown');
		case 'gray':
			return t('editor.shelf.color_gray');
		case 'black':
			return t('editor.shelf.color_black');
	}
	return $key;
}

/**
 * Give one of the member's binders its own colour (#rrggbb), or '' to match the experiment again.
 *
 * @return array{spine:string,band:string,sort:float}|null what it looks like now, null if refused
 */
function choosology_shelf_save_color(mysqli $db, string $user, int $id, string $color): ?array
{
	if ($color !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $color)) {
		return null;
	}
	choosology_shelf_ensure_schema($db);
	if (choosology_db_exec($db, 'UPDATE advs SET shelf_color = ? WHERE id = ? AND user = ?', array($color === '' ? null : strtolower($color), $id, $user)) < 0) {
		return null;
	}
	$row = choosology_db_one($db, "SELECT bg, box, border, shelf_color FROM advs WHERE id = ? AND user = ? AND avail <> 'removed' LIMIT 1", array($id, $user));
	return $row === null ? null : choosology_shelf_colors_for($row);
}

function choosology_shelf_sort_or_default(string $sort): string
{
	return in_array($sort, CHOOSOLOGY_SHELF_SORTS, true) ? $sort : 'edited';
}

/**
 * Give every binder its place under each order, so the page can rearrange without asking
 * the server. Expects the binders last edited first. Pure.
 *
 * @param list<array{id:int,title:string,color:float,pos:?int}> $binders
 * @return array<int,array{hand:int,color:int,title:int,edited:int}> by id
 */
function choosology_shelf_ranks(array $binders): array
{
	$keys = array(
		'edited' => static function (array $b, int $i): array { return array($i); },
		'color' => static function (array $b, int $i): array { return array($b['color'], $i); },
		'title' => static function (array $b, int $i): array { return array(0, $i); },
		'hand' => static function (array $b, int $i): array { return array($b['pos'] === null ? -1 : $b['pos'], $i); },
	);
	$ranks = array();
	foreach ($keys as $sort => $key) {
		$order = array();
		foreach ($binders as $i => $b) {
			$order[] = array($key($b, $i), $b);
		}
		usort($order, static function (array $a, array $b) use ($sort): int {
			$byTitle = $sort === 'title' ? strnatcasecmp($a[1]['title'], $b[1]['title']) : 0;
			return $byTitle !== 0 ? $byTitle : $a[0] <=> $b[0];
		});
		foreach ($order as $n => $row) {
			$ranks[$row[1]['id']][$sort] = $n;
		}
	}
	return $ranks;
}

/**
 * Everything the shelf shows, in the member's chosen order.
 *
 * @return array{sort:string,by_hand:bool,binders:list<array<string,mixed>>}
 */
function choosology_shelf_for(mysqli $db, string $user): array
{
	choosology_shelf_ensure_schema($db);
	choosology_story_metrics_ensure_schema($db);
	choosology_story_words_fill($db, $user);
	$sort = choosology_shelf_sort_or_default((string) choosology_db_value($db, 'SELECT shelf_sort FROM users WHERE name = ? LIMIT 1', array($user)));

	$rows = choosology_db_all($db, "SELECT * FROM advs WHERE user = ? AND avail <> 'removed' ORDER BY edited DESC, id DESC", array($user));
	if (!$rows) {
		return array('sort' => $sort, 'by_hand' => false, 'binders' => array());
	}
	$ids = array_map(static function (array $r): string { return (string) (int) $r['id']; }, $rows);
	$boards = array_map(static function (string $id): string { return 'adv' . $id; }, $ids);
	$marks = implode(',', array_fill(0, count($ids), '?'));

	$screens = array();
	foreach (choosology_db_all($db, "SELECT advused, COUNT(*) AS n FROM advscreens WHERE advused IN ($marks) AND IFNULL(deleted, 0) NOT IN (1, '1') GROUP BY advused", $ids) as $r) {
		$screens[(int) $r['advused']] = (int) $r['n'];
	}
	$todos = array();
	foreach (choosology_clipboard_list_todos($db, $user) as $todo) {
		if ($todo['adv_id'] > 0 && !$todo['done']) {
			$todos[$todo['adv_id']][] = $todo;
		}
	}
	/* The newest comment on each from someone else, and how many there are. */
	$comments = array();
	foreach (choosology_db_all(
		$db,
		"SELECT c.author, c.date, c.text, g.whichboard, g.n
		 FROM (SELECT whichboard, COUNT(*) AS n, MAX(id) AS latest FROM comments WHERE whichboard IN ($marks) AND author <> ? GROUP BY whichboard) g
		 INNER JOIN comments c ON c.id = g.latest",
		array_merge($boards, array($user))
	) as $r) {
		$comments[(int) substr((string) $r['whichboard'], 3)] = $r;
	}

	$binders = array();
	foreach ($rows as $row) {
		$id = (int) $row['id'];
		$title = choosology_title_text($row['title']);
		$colors = choosology_shelf_colors_for($row);
		$comment = $comments[$id] ?? null;
		$binders[] = array(
			'id' => $id,
			'title' => $title !== '' ? $title : t('browse.card.untitled', array('id' => $id)),
			'color' => $colors['sort'],
			'pos' => $row['shelf_pos'] === null ? null : (int) $row['shelf_pos'],
			'spine' => $colors['spine'],
			'band' => $colors['band'],
			'picked' => (string) ($row['shelf_color'] ?? ''),
			'words' => (int) $row['totalwordcount'],
			'width' => choosology_shelf_width((int) $row['totalwordcount']),
			'draft' => (string) $row['avail'] === 'none',
			'screens' => $screens[$id] ?? 0,
			'todos' => $todos[$id] ?? array(),
			'comment' => $comment,
			'fresh' => $comment !== null && strtotime((string) $comment['date']) > time() - 86400 * CHOOSOLOGY_SHELF_NOTE_DAYS,
			'adv' => $row,
		);
	}
	$ranks = choosology_shelf_ranks($binders);
	foreach ($binders as $i => $b) {
		$binders[$i]['ranks'] = $ranks[$b['id']];
	}
	usort($binders, static function (array $a, array $b) use ($sort): int {
		return $a['ranks'][$sort] <=> $b['ranks'][$sort];
	});
	return array('sort' => $sort, 'by_hand' => array_filter(array_column($binders, 'pos'), 'is_int') !== array(), 'binders' => $binders);
}

/** The stamp on an open binder's page: [style name, words]. */
function choosology_shelf_state(array $adv): array
{
	if (!empty($adv['review_hold'])) {
		return array('held', t('editor.shelf.state_held'));
	}
	switch ((string) ($adv['avail'] ?? '')) {
		case 'public':
			return array('public', t('editor.shelf.state_public'));
		case 'restricted':
			return array('public', t('editor.shelf.state_restricted'));
		case 'private':
			return array('private', t('editor.shelf.state_private'));
	}
	return array('draft', t('editor.shelf.state_draft'));
}

/**
 * Remember how the member arranges their shelf. An order (experiment ids, left to right,
 * the top shelf first) makes it hand-made; ids that aren't theirs are ignored.
 */
function choosology_shelf_save(mysqli $db, string $user, string $sort, array $order = array()): bool
{
	if (!in_array($sort, CHOOSOLOGY_SHELF_SORTS, true)) {
		return false;
	}
	choosology_shelf_ensure_schema($db);
	mysqli_begin_transaction($db);
	$ok = true;
	if ($sort === 'hand') {
		$place = 0;
		foreach (array_slice(array_values(array_unique(array_map('intval', array_filter($order, 'is_numeric')))), 0, 2000) as $id) {
			$ok = $ok && choosology_db_exec($db, 'UPDATE advs SET shelf_pos = ? WHERE id = ? AND user = ?', array($place++, $id, $user)) >= 0;
		}
	}
	$ok = $ok && choosology_db_exec($db, 'UPDATE users SET shelf_sort = ? WHERE name = ?', array($sort, $user)) >= 0;
	if ($ok) {
		mysqli_commit($db);
	} else {
		mysqli_rollback($db);
	}
	return $ok;
}
