<?php
declare(strict_types=1);

/**
 * Writing in Lite (lite/write.php, lite/screen.php, lite/try.php): a story as a list of screens,
 * and one screen at a time. The same screens the Classic graph editor draws, so what is saved here
 * shows there. A "story" is an array from choosology_write_open():
 *   id       the experiment's id, 0 for a visitor's try-out draft (kept in the session)
 *   title, begin, avail, adv (its advs row, or the draft's)
 *   screens  its live screens by id, as advscreens rows
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/publish-check.php';
require_once __DIR__ . '/screen-save.php';
require_once __DIR__ . '/screen-choice-add.php';
require_once __DIR__ . '/try-draft.php';
require_once __DIR__ . '/try-draft-save.php';
require_once __DIR__ . '/story-metrics.php';
require_once __DIR__ . '/lite-helpers.php';

const CHOOSOLOGY_WRITE_CHOICES = 8;

/** The story to write in, or null when it isn't this member's. $id 0: the visitor's draft. */
function choosology_write_open(mysqli $db, string $user, int $id): ?array
{
	if ($id === 0) {
		if ($user !== '') {
			return null;
		}
		$draft = choosology_try_draft_get(true);
		$adv = $draft['adv'];
		$rows = array_filter($draft['screens'], static fn($s): bool => is_array($s) && choosology_try_screen_is_active($s));
	} else {
		$adv = $user === '' ? null : choosology_db_one($db, "SELECT * FROM advs WHERE id = ? AND user = ? AND avail <> 'removed'", array($id, $user));
		if ($adv === null) {
			return null;
		}
		$rows = choosology_db_all($db, "SELECT * FROM advscreens WHERE advused = ? AND user = ? AND IFNULL(deleted, 0) NOT IN (1, '1') ORDER BY id", array((string) $id, $user));
	}
	$screens = array();
	foreach ($rows as $row) {
		$screens[(int) $row['id']] = $row;
	}
	$title = choosology_title_text($adv['title'] ?? '');
	return array(
		'id' => $id,
		'user' => $user,
		'title' => $title !== '' ? $title : t('reader.view.untitled', array('id' => $id)),
		'begin' => (int) ($adv['begin'] ?? 0),
		'avail' => (string) ($adv['avail'] ?? 'none'),
		'adv' => $adv,
		'screens' => $screens,
	);
}

/** Pure: a screen's name as plain text. */
function choosology_write_name(array $screen): string
{
	$name = choosology_plain_text($screen['name'] ?? '');
	return $name !== '' ? $name : t('editor.todos.screen_unnamed', array('id' => (int) $screen['id']));
}

function choosology_write_is_empty(array $screen): bool
{
	return choosology_publish_check_screen_empty((string) ($screen['text'] ?? ''));
}

/**
 * Pure: a screen's choices that lead somewhere, by slot (1-8).
 *
 * @return array<int,array{label:string,text:string,target:int}> label as stored (HTML), text plain
 */
function choosology_write_choices(array $story, array $screen): array
{
	$out = array();
	for ($i = 1; $i <= CHOOSOLOGY_WRITE_CHOICES; $i++) {
		$parts = explode(choosology_choice_delimiter(), (string) ($screen['choice' . $i] ?? ''), 2);
		$target = (int) ($parts[1] ?? 0);
		if ($target > 0 && isset($story['screens'][$target])) {
			$out[$i] = array('label' => $parts[0], 'text' => choosology_choice_label_text($parts[0]), 'target' => $target);
		}
	}
	return $out;
}

/**
 * Pure: the story in reading order. Each screen is listed once, under the choice that gets there in
 * the fewest steps; any other choice to it is a "goes to" line. Screens nothing leads to come apart.
 *
 * @return array{tree:?array, loose:list<int>, order:list<int>} tree node: {id, kids: [{slot, text, node?|goes?}]}
 */
function choosology_write_outline(array $story): array
{
	$screens = $story['screens'];
	$begin = $story['begin'];
	$kids = array();
	$seen = array();
	if (isset($screens[$begin])) {
		$seen[$begin] = true;
		for ($queue = array($begin), $at = 0; $at < count($queue); $at++) {
			$id = $queue[$at];
			$kids[$id] = array();
			foreach (choosology_write_choices($story, $screens[$id]) as $slot => $c) {
				$first = !isset($seen[$c['target']]);
				$kids[$id][] = array('slot' => $slot, 'text' => $c['text'], ($first ? 'node' : 'goes') => $c['target']);
				if ($first) {
					$seen[$c['target']] = true;
					$queue[] = $c['target'];
				}
			}
		}
	}
	$order = array();
	$build = static function (int $id) use (&$build, &$order, $kids): array {
		$order[] = $id;
		$out = array('id' => $id, 'kids' => $kids[$id]);
		foreach ($out['kids'] as $i => $kid) {
			if (isset($kid['node'])) {
				$out['kids'][$i]['node'] = $build($kid['node']);
			}
		}
		return $out;
	};
	return array(
		'tree' => isset($screens[$begin]) ? $build($begin) : null,
		'loose' => array_values(array_diff(array_keys($screens), array_keys($seen))),
		'order' => $order,
	);
}

/** Pure: the choices that lead to a screen. @return list<array{from:int,slot:int,text:string}> */
function choosology_write_ways_in(array $story, int $screenId): array
{
	$out = array();
	foreach ($story['screens'] as $id => $screen) {
		foreach (choosology_write_choices($story, $screen) as $slot => $c) {
			if ($c['target'] === $screenId) {
				$out[] = array('from' => $id, 'slot' => $slot, 'text' => $c['text']);
			}
		}
	}
	return $out;
}

/** The screen to carry on with: the last one opened if it's still empty, else the first empty one. 0: none. */
function choosology_write_carry_on(array $story, array $outline): int
{
	$last = (int) ($_SESSION['write_at'][$story['id']] ?? 0);
	foreach (array_merge(array($last), $outline['order'], $outline['loose']) as $id) {
		if (isset($story['screens'][$id]) && choosology_write_is_empty($story['screens'][$id])) {
			return $id;
		}
	}
	return 0;
}

/** Pure: names a screen's saved text, so a save can tell that it changed somewhere else meanwhile. */
function choosology_write_version(array $screen): string
{
	return substr(sha1((string) ($screen['name'] ?? '') . "\0" . (string) ($screen['text'] ?? '')), 0, 16);
}

/**
 * Pure: a screen's text without its paragraphs' tags, for browsers without scripts, or null when it
 * has formatting that a plain box would lose.
 */
function choosology_write_as_plain(string $html): ?string
{
	$html = choosology_stored_html($html);
	if (preg_match('/<(?!\/?(?:p|br)\s*\/?>)[a-z!\/]/i', $html)) {
		return null;
	}
	$html = (string) preg_replace(array('/\s*\n\s*/', '/<br\s*\/?>/i', '/<\/p>\s*/i', '/<p>/i'), array(' ', "\n", "\n\n", ''), $html);
	return trim(html_entity_decode($html, ENT_QUOTES, 'UTF-8'));
}

/** Pure: plain text as paragraphs. */
function choosology_write_from_plain(string $text): string
{
	$out = '';
	foreach (preg_split('/\n\s*\n/', trim(str_replace("\r", '', $text))) ?: array() as $p) {
		$out .= trim($p) === '' ? '' : '<p>' . str_replace("\n", '<br>', htmlspecialchars(trim($p), ENT_NOQUOTES, 'UTF-8')) . '</p>';
	}
	return $out;
}

/** Save a screen's name and text; its choices stay. Returns '' or what went wrong. */
function choosology_write_save_screen(mysqli $db, array $story, int $sid, string $name, string $html): string
{
	if (!isset($story['screens'][$sid])) {
		return t('editor.screen.error_missing');
	}
	if (trim($name) === '') {
		$name = choosology_write_name($story['screens'][$sid]);
	}
	if ($story['id'] !== 0) {
		return choosology_screen_save($db, $story['user'], $sid, $name, $html);
	}
	$res = choosology_try_save_screen(choosology_try_draft_get(true), (string) $sid, $name, $html);
	if ($res['ok']) {
		choosology_try_draft_store($res['draft']);
	}
	return (string) $res['error'];
}

/**
 * Write some of the columns name, deleted, choice1-8 of the story's screens, all or none.
 *
 * @param array<int,array<string,string>> $changes screen id => column => value
 */
function choosology_write_columns(mysqli $db, array $story, array $changes): bool
{
	if ($story['id'] === 0) {
		$draft = choosology_try_draft_get(true);
		foreach ($changes as $sid => $set) {
			$draft['screens'][(string) $sid] = array_merge($draft['screens'][(string) $sid], $set);
		}
		choosology_try_draft_store($draft);
		return true;
	}
	try {
		choosology_db_transaction($db, static function () use ($db, $story, $changes): void {
			foreach ($changes as $sid => $set) {
				choosology_db_must(
					$db,
					'UPDATE advscreens SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE id = ? AND advused = ? AND user = ?',
					array_merge(array_values($set), array($sid, (string) $story['id'], $story['user']))
				);
			}
		});
	} catch (Throwable $e) {
		error_log('[choosology] saving screens of experiment ' . $story['id'] . ' failed: ' . $e->getMessage());
		return false;
	}
	require_once __DIR__ . '/clipboard-helpers.php';
	choosology_adv_touch_edited($db, $story['id'], $story['user']);
	return true;
}

function choosology_write_rename(mysqli $db, array $story, int $sid, string $name): string
{
	$name = choosology_plain_store((string) preg_replace('/\s+/u', ' ', $name), 60);
	if (!isset($story['screens'][$sid])) {
		return t('editor.screen.error_missing');
	}
	if ($name === '') {
		return t('write.error_name');
	}
	return choosology_write_columns($db, $story, array($sid => array('name' => $name))) ? '' : t('editor.screen.error_db');
}

/**
 * Add a choice (slot 0) or change one. $target 0: a new screen called $newName.
 *
 * @return array{error:string, screen?:int} screen: the one the choice leads to
 */
function choosology_write_put_choice(mysqli $db, array $story, int $sid, int $slot, string $words, int $target, string $newName): array
{
	$screen = $story['screens'][$sid] ?? null;
	if ($screen === null) {
		return array('error' => t('editor.screen.error_missing'));
	}
	$had = $slot > 0 ? (choosology_write_choices($story, $screen)[$slot] ?? null) : null;
	if ($slot > 0 && $had === null) {
		return array('error' => t('write.error_choice_gone'));
	}
	/* Words left as they were keep the formatting they have. */
	$label = $had !== null && trim($words) === $had['text'] ? choosology_choice_label_html($had['label']) : htmlspecialchars($words, ENT_NOQUOTES, 'UTF-8');
	$clean = choosology_add_choice_clean($label, $newName);
	if (!$clean['ok']) {
		return array('error' => $clean['error']);
	}
	if ($target > 0) {
		if (!isset($story['screens'][$target])) {
			return array('error' => t('write.error_target'));
		}
		$slot = $slot ?: choosology_first_free_choice_slot($screen);
		if ($slot === 0) {
			return array('error' => t('editor.screen.error_max_choices'));
		}
		$ok = choosology_write_columns($db, $story, array($sid => array('choice' . $slot => $clean['label'] . '|Q-D-|' . $target)));
		return $ok ? array('error' => '', 'screen' => $target) : array('error' => t('editor.screen.error_db'));
	}

	/* A new screen. When changing a choice, its slot is emptied first, for the new one to fill. */
	if ($had !== null && !choosology_write_columns($db, $story, array($sid => array('choice' . $slot => '')))) {
		return array('error' => t('editor.screen.error_db'));
	}
	if ($story['id'] === 0) {
		$res = choosology_try_add_choice_screen(choosology_try_draft_get(true), (string) $sid, $clean['label'], $newName);
		if ($res['ok']) {
			choosology_try_draft_store($res['draft']);
		}
	} else {
		$res = choosology_add_choice_screen($db, $story['user'], $sid, $clean['label'], $newName);
	}
	if (!$res['ok']) {
		if ($had !== null) {
			choosology_write_columns($db, $story, array($sid => array('choice' . $slot => (string) $screen['choice' . $slot])));
		}
		return array('error' => $res['error']);
	}
	$at = (int) $res['slot'];
	if ($had !== null && $at !== $slot) {
		/* It went into an earlier gap: put it back where the choice was. */
		$raw = $clean['label'] . '|Q-D-|' . (int) $res['screen_id'];
		choosology_write_columns($db, $story, array($sid => array('choice' . $at => '', 'choice' . $slot => $raw)));
	}
	return array('error' => '', 'screen' => (int) $res['screen_id']);
}

/** Move a choice up (-1) or down (1) past its neighbour, or take it away (0). */
function choosology_write_shift_choice(mysqli $db, array $story, int $sid, int $slot, int $by): string
{
	$screen = $story['screens'][$sid] ?? null;
	$slots = $screen === null ? array() : array_keys(choosology_write_choices($story, $screen));
	$at = array_search($slot, $slots, true);
	if ($at === false) {
		return t('write.error_choice_gone');
	}
	if ($by === 0) {
		$set = array('choice' . $slot => '');
	} else {
		$other = $slots[$at + $by] ?? 0;
		if ($other === 0) {
			return '';
		}
		$set = array('choice' . $slot => (string) $screen['choice' . $other], 'choice' . $other => (string) $screen['choice' . $slot]);
	}
	return choosology_write_columns($db, $story, array($sid => $set)) ? '' : t('editor.screen.error_db');
}

/** Take a screen away with every choice that leads to it; choosology_write_undo() brings both back. */
function choosology_write_remove(mysqli $db, array $story, int $sid): string
{
	if (!isset($story['screens'][$sid])) {
		return t('editor.screen.error_missing');
	}
	if ($sid === $story['begin']) {
		return t('write.error_start');
	}
	$changes = array($sid => array('deleted' => '1'));
	$undo = array('screen' => $sid, 'name' => choosology_write_name($story['screens'][$sid]), 'choices' => array());
	foreach (choosology_write_ways_in($story, $sid) as $way) {
		$undo['choices'][] = array($way['from'], $way['slot'], (string) $story['screens'][$way['from']]['choice' . $way['slot']], $way['text']);
		if ($way['from'] !== $sid) {
			$changes[$way['from']]['choice' . $way['slot']] = '';
		}
	}
	if (!choosology_write_columns($db, $story, $changes)) {
		return t('editor.screen.error_db');
	}
	$_SESSION['write_undo'][$story['id']] = $undo;
	return '';
}

function choosology_write_undo(mysqli $db, array $story): bool
{
	$undo = $_SESSION['write_undo'][$story['id']] ?? null;
	if (!is_array($undo)) {
		return false;
	}
	unset($_SESSION['write_undo'][$story['id']]);
	if ($story['id'] === 0 && choosology_try_active_count(choosology_try_draft_get(true)) >= choosology_try_screen_cap()) {
		return false;
	}
	$changes = array((int) $undo['screen'] => array('deleted' => '0'));
	foreach ($undo['choices'] as [$from, $slot, $raw]) {
		/* Unless something else has taken its place since. */
		if ($from !== $undo['screen'] && isset($story['screens'][$from]) && trim((string) $story['screens'][$from]['choice' . $slot]) === '') {
			$changes[$from]['choice' . $slot] = $raw;
		}
	}
	return choosology_write_columns($db, $story, $changes);
}

/* ---- Pages (lite/write.php, screen.php, story-settings.php, story-todos.php) ---- */

/** Address of the list of screens ($screen 0) or of one screen, as HTML attribute text. */
function choosology_write_url(array $story, int $screen = 0, string $more = ''): string
{
	return htmlspecialchars(choosology_write_path($story, $screen, $more), ENT_QUOTES, 'UTF-8');
}

function choosology_write_path(array $story, int $screen = 0, string $more = ''): string
{
	$which = $story['id'] === 0 ? 'try=1' : 'id=' . $story['id'];
	if ($screen === 0) {
		return choosology_lite_url($story['id'] === 0 ? 'try.php' : 'write.php?' . $which) . $more;
	}
	return choosology_lite_url('screen.php?' . $which . '&screen=' . $screen) . $more;
}

/** Where to read the story, or carry on from one screen, as HTML attribute text. */
function choosology_write_read_url(array $story, int $screen = 0): string
{
	return htmlspecialchars(choosology_lite_url('view.php?' . ($story['id'] === 0 ? 'try=1' : 'id=' . $story['id']) . ($screen > 0 ? '&screen=' . $screen : '')), ENT_QUOTES, 'UTF-8');
}

/** Token every form that changes a story sends. */
function choosology_write_token(): string
{
	if (empty($_SESSION['write_token'])) {
		$_SESSION['write_token'] = bin2hex(random_bytes(16));
	}
	return (string) $_SESSION['write_token'];
}

function choosology_write_token_field(): string
{
	return '<input type="hidden" name="token" value="' . choosology_write_token() . '">';
}

/**
 * Page header: the story's name in the title bar and one short menu, so a phone's screen is for writing.
 *
 * @param list<array{0:string,1:string,2?:bool}> $menu label, href (HTML attribute text), whether it is this page
 */
function choosology_write_header(string $title, string $bar, array $menu, bool $wide = false, string $help = '', string $next = 'index.php'): void
{
	choosology_lite_header(array('title' => $title, 'compact' => array('bar' => $bar, 'menu' => $menu, 'wide' => $wide), 'help' => $help, 'guide_next' => $next));
}

/**
 * The lab guide on a story's pages: about the page the first time, then about what a first
 * experiment has reached. $next: the page itself, to come back to.
 */
function choosology_write_guide(mysqli $db, array $story, string $feature, string $next): void
{
	if (($feature === '' || !choosology_lite_guide_panel($feature, $next)) && $story['id'] > 0) {
		$reached = choosology_guide_story_feature($db, (string) $story['user'], (int) $story['id']);
		if ($reached !== '') {
			choosology_lite_guide_panel($reached, $next);
		}
	}
}

/**
 * The menu over a member's story, or a visitor's draft. $page: which page it is on ('screens' the
 * list, 'screen' one of them, 'settings', 'todos').
 *
 * @return list<array{0:string,1:string,2?:bool}> label, href, whether it is this page
 */
function choosology_write_menu(mysqli $db, array $story, string $page): array
{
	$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
	$menu = array($page !== 'screens'
		? array(t('write.menu.screens'), choosology_write_url($story))
		: ($story['id'] === 0 ? array(t('common.nav.home'), $url('index.php')) : array(t('write.menu.experiments'), $url('write.php'))));
	$menu[] = array(t('write.menu.preview'), choosology_write_read_url($story));
	if ($story['id'] === 0) {
		$menu[] = array(t('auth.nav.sign_in'), $url('login.php'));
		return $menu;
	}
	if ($page !== 'screen') {
		$menu[] = array(t('write.menu.settings'), $url('story-settings.php?id=' . $story['id']), $page === 'settings');
	}
	require_once __DIR__ . '/clipboard-helpers.php';
	$open = choosology_clipboard_open_todo_counts($db, $story['user'])[$story['id']] ?? 0;
	$menu[] = array(t('write.menu.todos', array('n' => (int) $open)), $url('story-todos.php?id=' . $story['id']), $page === 'todos');
	return $menu;
}

/** Scripts for the writing pages. */
function choosology_write_scripts_html(): string
{
	$src = static fn(string $file): string => htmlspecialchars(choosology_site_url(choosology_asset($file)), ENT_QUOTES, 'UTF-8');
	return choosology_i18n_script_html(array('write')) . '<script src="' . $src('scripts/i18n.js') . '"></script><script src="' . $src('lite/write.js') . '"></script>' . "\n";
}

/** "Empty", "Ending · 41 words", "Start · 86 words" beside a screen's name. */
function choosology_write_tag_html(array $story, int $id): string
{
	$screen = $story['screens'][$id];
	if (choosology_write_is_empty($screen)) {
		return '<span class="write-empty">' . th('write.list.empty') . '</span>';
	}
	$words = choosology_story_text_words((string) $screen['text']);
	$tag = $id === $story['begin']
		? th('write.list.tag_start', array('n' => $words))
		: (choosology_write_choices($story, $screen) ? th('write.list.tag_words', array('n' => $words)) : th('write.list.tag_ending', array('n' => $words)));
	return '<span class="write-tag">' . $tag . '</span>';
}

/**
 * The screens as an indented list. A page that is one of them is marked. With $anchors, each
 * line can be named in an address (#s12).
 */
function choosology_write_tree_html(array $story, array $outline, int $current = 0, bool $anchors = false): string
{
	if ($outline['tree'] === null) {
		return '';
	}
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$row = static fn(int $id, string $via, string $kids): string => choosology_write_row_html($story, $id, $via, $current, $anchors, $kids);
	$walk = static function (array $node, string $via, array $above, int $depth) use (&$walk, $story, $h, $row): string {
		$above[] = $node['id'];
		$inside = '';
		$indent = $depth < 8; /* further in, a phone has no room left */
		foreach ($node['kids'] as $kid) {
			if (isset($kid['node'])) {
				$inside .= $walk($kid['node'], $kid['text'], $above, $depth + 1);
			} else {
				$to = array('screen' => choosology_write_name($story['screens'][$kid['goes']]));
				$inside .= '<li class="write-goes"><span class="write-via">' . $h($kid['text']) . '</span> '
					. (in_array($kid['goes'], $above, true) ? th('write.list.returns', $to) : th('write.list.goes', $to)) . '</li>';
			}
		}
		return $row($node['id'], $via, $inside === '' ? '' : '<ul class="write-kids' . ($indent ? '' : ' write-kids--inline') . '">' . $inside . '</ul>');
	};
	return '<ul class="write-list">' . $walk($outline['tree'], '', array(), 0) . '</ul>';
}

function choosology_write_row_html(array $story, int $id, string $via, int $current = 0, bool $anchors = false, string $kids = ''): string
{
	$name = choosology_write_name($story['screens'][$id]);
	return '<li' . ($anchors ? ' id="s' . $id . '"' : '') . '><a class="write-row" data-screen="' . $id . '" draggable="false" href="' . choosology_write_url($story, $id) . '"'
		. ($id === $current ? ' aria-current="page"' : '') . '><span class="write-row-main">'
		. ($via !== '' ? '<span class="write-via">' . htmlspecialchars($via, ENT_QUOTES, 'UTF-8') . '</span>' : '')
		. '<b class="write-name">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</b></span>'
		. choosology_write_tag_html($story, $id) . '</a>' . $kids . '</li>';
}

/** The screens nothing leads to, as a list. */
function choosology_write_loose_html(array $story, array $outline, int $current = 0, bool $anchors = false): string
{
	$out = '';
	foreach ($outline['loose'] as $id) {
		$out .= choosology_write_row_html($story, $id, '', $current, $anchors);
	}
	return $out === '' ? '' : '<ul class="write-list">' . $out . '</ul>';
}

/**
 * What the publish check found, for Lite's settings page (Classic: scripts/publish-check.js).
 * Screens link to where they are written.
 */
function choosology_write_check_html(array $story, array $findings): string
{
	$heads = array(
		'slur' => array(t('editor.publish_check.slur'), t('editor.publish_check.slur_note')),
		'strong' => array(t('editor.publish_check.strong'), t('editor.publish_check.strong_note')),
		'sexual' => array(t('editor.publish_check.sexual'), t('editor.publish_check.sexual_note')),
		'empty' => array(t('editor.publish_check.empty'), t('write.settings.check_empty_note')),
		'back' => array(t('editor.publish_check.back_to_start'), t('editor.publish_check.back_to_start_note')),
		'minor' => array(t('editor.publish_check.minor'), t('editor.publish_check.minor_note')),
	);
	$place = static function (array $p) use ($story): string {
		switch ($p['field'] ?? '') {
			case 'title':
				return th('editor.publish_check.place_title');
			case 'description':
				return th('editor.publish_check.place_description');
			case 'tags':
				return th('editor.publish_check.place_tags');
		}
		$id = (int) ($p['id'] ?? 0);
		$name = trim((string) ($p['name'] ?? ''));
		$label = $name !== '' ? th('editor.publish_check.place_screen', array('name' => $name)) : th('editor.publish_check.place_screen_unnamed', array('id' => $id));
		return isset($story['screens'][$id]) ? '<a href="' . choosology_write_url($story, $id) . '">' . $label . '</a>' : $label;
	};
	$out = '';
	foreach ($findings as $f) {
		[$title, $note] = $f['category'] === 'label'
			? array($f['label_name'], $f['label'] === 'explicit' && !empty($f['sure']) ? t('editor.publish_check.label_hold') : t('editor.publish_check.label_note'))
			: ($heads[$f['category']] ?? array(t('editor.publish_check.other'), ''));
		$out .= '<h3>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3>' . ($note !== '' ? '<p class="write-small">' . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '<ul>';
		foreach ($f['items'] as $item) {
			$places = array_map($place, $item['places']);
			$more = (int) ($item['more_places'] ?? 0);
			if ($more > 0) {
				$places[] = $item['word'] !== '' ? th('editor.publish_check.more_places', array('n' => $more)) : th('editor.publish_check.more_screens', array('n' => $more));
			}
			$with = array('places' => implode(', ', $places));
			$out .= '<li>' . ($item['word'] !== ''
				? '<b>' . htmlspecialchars((string) $item['word'], ENT_QUOTES, 'UTF-8') . '</b> ' . th('editor.publish_check.where', array('n' => (int) $item['count']), $with)
				: th('editor.publish_check.screens', array('n' => (int) $item['count']), $with)) . '</li>';
		}
		if (($f['more'] ?? 0) > 0) {
			$out .= '<li>' . th('editor.publish_check.more_words', array('n' => (int) $f['more'])) . '</li>';
		}
		$out .= '</ul>';
		if (isset($f['label'])) {
			$out .= '<label class="write-radio"><input type="checkbox" name="content_labels[]" value="' . $f['label'] . '"> <span>' . th('editor.publish_check.add_label', array('label' => $f['label_name'])) . '</span></label>';
		}
	}
	return $out;
}

/* ---- To-dos (lib/clipboard-helpers.php), on their own page and under the screen being written ---- */

/**
 * The story's to-dos as rows. $buttons gives a to-do's buttons; $sid is the screen being written
 * (its own come first), 0 on the to-do page.
 *
 * @param list<array<string,mixed>> $todos
 */
function choosology_write_todos_html(array $story, array $todos, callable $buttons, int $sid = 0): string
{
	$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
	$html = '';
	foreach (choosology_write_todos_order($todos, $sid) as $todo) {
		$on = (int) $todo['screen_id'];
		$where = '';
		if ($on > 0) {
			$name = $h($todo['screen_name'] !== '' ? $todo['screen_name'] : t('editor.todos.screen_unnamed', array('id' => $on)));
			if ($on !== $sid && isset($story['screens'][$on])) {
				/* From the writing form, going there saves the words first. */
				$name = $sid > 0 ? '<button type="submit" class="write-link" name="op" value="open' . $on . '">' . $name . '</button>' : '<a href="' . choosology_write_url($story, $on) . '">' . $name . '</a>';
			}
			$where = '<span class="write-via">' . th('editor.lite_structure.todos_on_screen', array(), array('screen' => $name)) . '</span>';
		}
		$html .= '<li class="write-todo"><div>' . (!empty($todo['done']) ? '<del>' . $h($todo['body']) . '</del>' : $h($todo['body'])) . ' ' . $where . '</div>' . $buttons($todo) . '</li>';
	}
	return $html === '' ? '<p>' . th('editor.lite_structure.todos_empty') . '</p>' : '<ul class="write-list">' . $html . '</ul>';
}

/** Pure: open ones first, and among those the ones for $sid. @param list<array<string,mixed>> $todos @return list<array<string,mixed>> */
function choosology_write_todos_order(array $todos, int $sid): array
{
	$rank = static fn(array $t): int => (!empty($t['done']) ? 2 : 0) + ($sid > 0 && (int) $t['screen_id'] === $sid ? 0 : 1);
	usort($todos, static fn(array $a, array $b): int => $rank($a) <=> $rank($b)); /* keeps the order otherwise */
	return $todos;
}

/** Which screen a new to-do is about, with $picked chosen. */
function choosology_write_todo_picker_html(mysqli $db, array $story, int $picked, string $field): string
{
	$screens = choosology_clipboard_adv_screens($db, $story['user'], $story['id']);
	if (!$screens) {
		return '';
	}
	$html = '<label for="' . $field . '">' . th('editor.todos.screen_label') . '</label><select id="' . $field . '" name="' . $field . '"><option value="0">' . th('editor.todos.screen_whole') . '</option>';
	foreach ($screens as $sc) {
		$name = $sc['name'] !== '' ? $sc['name'] : t('editor.todos.screen_unnamed', array('id' => $sc['id']));
		$html .= '<option value="' . (int) $sc['id'] . '"' . ($picked === (int) $sc['id'] ? ' selected' : '') . '>'
			. htmlspecialchars($sc['start'] ? t('editor.todos.screen_start', array('name' => $name)) : $name, ENT_QUOTES, 'UTF-8') . '</option>';
	}
	return $html . '</select>';
}
