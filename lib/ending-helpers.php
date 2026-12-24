<?php
/**
 * Ending-find helpers (need mysqli; safe without authent.php).
 * Requires choosology_screen_is_ending() from lib/choosology-core.php.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/comment-helpers.php';

/**
 * Pure: the screens a reader can get to from the first one, the first included.
 *
 * @param array<int,array<string,mixed>> $screens live screens by id
 * @return array<int,true>
 */
function choosology_screens_within_reach(array $screens, int $begin): array
{
	$seen = array();
	$next = isset($screens[$begin]) ? array($begin) : array();
	$delim = choosology_choice_delimiter();
	while ($next) {
		$id = array_pop($next);
		if (isset($seen[$id])) {
			continue;
		}
		$seen[$id] = true;
		for ($i = 1; $i <= 8; $i++) {
			$parts = explode($delim, (string) ($screens[$id]['choice' . $i] ?? ''));
			$target = (int) ($parts[1] ?? 0);
			if (!empty($parts[0]) && isset($screens[$target])) {
				$next[] = $target;
			}
		}
	}
	return $seen;
}

/**
 * Every ending of a story => whether a reader can get to it. A screen nothing leads to has no
 * choices either, so it looks like an ending, but nobody can find it.
 *
 * @return array<int,bool>
 */
function choosology_adventure_endings(mysqli $db, int $advid): array
{
	$advid = max(0, $advid);
	if ($advid < 1) {
		return array();
	}
	$begin = '';
	$br = mysqli_query($db, 'SELECT begin FROM advs WHERE id = ' . $advid . ' LIMIT 1');
	if ($br && ($row = mysqli_fetch_assoc($br))) {
		$begin = (string) ($row['begin'] ?? '');
	}
	$sr = mysqli_query(
		$db,
		'SELECT * FROM advscreens WHERE advused = ' . $advid . ' AND IFNULL(deleted, 0) NOT IN (1, \'1\')'
	);
	if (!$sr) {
		return array();
	}
	$screens = array();
	while ($screen = mysqli_fetch_assoc($sr)) {
		$screens[(int) $screen['id']] = $screen;
	}
	$reach = choosology_screens_within_reach($screens, (int) $begin);
	$endings = array();
	foreach ($screens as $id => $screen) {
		if (choosology_screen_is_ending($screen, $begin)) {
			$endings[$id] = isset($reach[$id]);
		}
	}
	return $endings;
}

/** @return list<int> */
function choosology_adventure_ending_ids(mysqli $db, int $advid): array
{
	return array_keys(choosology_adventure_endings($db, $advid));
}

/** Whether $user wrote the experiment $advid. */
function choosology_ending_viewer_is_author(mysqli $db, int $advid, string $user): bool
{
	if ($advid < 1 || $user === '') {
		return false;
	}
	$res = mysqli_query($db, 'SELECT user FROM advs WHERE id = ' . $advid . ' LIMIT 1');
	$row = $res ? mysqli_fetch_assoc($res) : null;
	return is_array($row) && (string) ($row['user'] ?? '') === $user;
}

/**
 * Record that the current visitor found an ending; return progress for the UI. "total" is the
 * endings a reader can get to, plus any this one found before the story changed.
 *
 * @return array{found:int,more:bool,total:int}
 */
function choosology_record_ending_find(mysqli $db, int $advid, int $screenid): array
{
	$advid = max(0, $advid);
	$screenid = max(0, $screenid);
	$endingSet = choosology_adventure_endings($db, $advid);

	if (session_status() === PHP_SESSION_NONE) {
		@session_start();
	}
	if (!isset($_SESSION['ending_finds']) || !is_array($_SESSION['ending_finds'])) {
		$_SESSION['ending_finds'] = array();
	}
	if (!isset($_SESSION['ending_finds'][$advid]) || !is_array($_SESSION['ending_finds'][$advid])) {
		$_SESSION['ending_finds'][$advid] = array();
	}

	$user = '';
	if (!empty($_SESSION['user'])) {
		$user = (string) $_SESSION['user'];
	}
	/* An author previewing their own experiment: track finds for this visit only,
	   never saved or rewarded, so previews don't count toward any stats. */
	$isAuthor = $user !== '' && choosology_ending_viewer_is_author($db, $advid, $user);

	if ($user !== '') {
		$escUser = mysqli_real_escape_string($db, $user);
		$existing = mysqli_query(
			$db,
			"SELECT screen FROM ending_finds WHERE uname = '$escUser' AND adv = $advid"
		);
		if ($existing) {
			while ($row = mysqli_fetch_assoc($existing)) {
				$sid = (int) ($row['screen'] ?? 0);
				if ($sid > 0 && isset($endingSet[$sid])) {
					$_SESSION['ending_finds'][$advid][$sid] = 1;
				}
			}
		}
	}

	if ($screenid > 0 && isset($endingSet[$screenid])) {
		$_SESSION['ending_finds'][$advid][$screenid] = 1;
		if ($user !== '' && !$isAuthor) {
			$escUser = mysqli_real_escape_string($db, $user);
			@mysqli_query(
				$db,
				"INSERT IGNORE INTO ending_finds (uname, adv, screen, found_at)
				 VALUES ('$escUser', $advid, $screenid, NOW())"
			);
			if (mysqli_affected_rows($db) > 0) {
				if (!function_exists('choosology_datascrip_try_ending_find')) {
					require_once __DIR__ . '/datascrip-helpers.php';
				}
				choosology_datascrip_try_ending_find($db, $user, $advid, $screenid);
				if (!function_exists('choosology_office_on_ending_find')) {
					require_once __DIR__ . '/office-helpers.php';
				}
				choosology_office_on_ending_find($db, $user);
			}
		}
	}

	$found = 0;
	foreach ($_SESSION['ending_finds'][$advid] as $sid => $_) {
		$sid = (int) $sid;
		if (isset($endingSet[$sid])) {
			$found++;
			$endingSet[$sid] = true;
		}
	}
	$total = count(array_filter($endingSet));

	return array(
		'found' => $found,
		'more' => ($total > 0 && $found < $total),
		'total' => $total,
	);
}

/**
 * One progress line for an ending. Does not mention how many outcomes exist, until there are
 * none left to find.
 *
 * Majority still unmapped: fewer than half mapped.
 * About half: at least half mapped, but under three quarters.
 * Nearly all: three quarters or more mapped, but not every one.
 * Every: all of them.
 */
function choosology_ending_outcome_note(int $found, int $total): string
{
	if ($total < 1) {
		return '';
	}
	if ($found < 0) {
		$found = 0;
	}
	if ($found > $total) {
		$found = $total;
	}
	if ($found === $total) {
		return t('reader.ending.outcome_all');
	}
	if ($found * 2 < $total) {
		return t('reader.ending.outcome_few');
	}
	if ($found * 4 >= $total * 3) {
		return t('reader.ending.outcome_most');
	}
	return t('reader.ending.outcome_half');
}

/**
 * Comments on one ending screen, as readable text. Stored break tags become line breaks.
 *
 * @return list<array{author:string,text:string}>
 */
function choosology_ending_screen_comments(mysqli $db, int $advid, int $screenid): array
{
	if ($advid < 1) {
		return array();
	}
	$board = mysqli_real_escape_string($db, 'adv' . $advid);
	$sid = (int) $screenid;
	$r = mysqli_query(
		$db,
		"SELECT author, text FROM comments
		 WHERE whichboard='$board' AND (whichscreen='$sid' OR whichscreen=0)
		 ORDER BY date ASC, id ASC"
	);
	if (!$r) {
		return array();
	}
	$out = array();
	while ($row = mysqli_fetch_assoc($r)) {
		$text = choosology_comment_plain((string) ($row['text'] ?? ''));
		if ($text === '') {
			continue;
		}
		$out[] = array(
			'author' => (string) ($row['author'] ?? ''),
			'text' => $text,
		);
	}
	return $out;
}

/**
 * Other endings this reader has already found. The current node is omitted.
 *
 * @return list<array{id:int,title:string}>
 */
function choosology_discovered_ending_tabs(mysqli $db, int $advid, int $currentScreen): array
{
	$allowed = array();
	foreach (choosology_adventure_ending_ids($db, $advid) as $id) {
		$allowed[(int) $id] = true;
	}
	$found = array();
	if (isset($_SESSION['ending_finds'][$advid]) && is_array($_SESSION['ending_finds'][$advid])) {
		$found = $_SESSION['ending_finds'][$advid];
	}
	$ids = array();
	foreach ($found as $sid => $_) {
		$sid = (int) $sid;
		if ($sid > 0 && $sid !== $currentScreen && isset($allowed[$sid])) {
			$ids[] = $sid;
		}
	}
	if (!$ids) {
		return array();
	}
	$in = implode(',', $ids);
	$r = mysqli_query($db, "SELECT id, name FROM advscreens WHERE id IN ($in)");
	$titles = array();
	if ($r) {
		while ($row = mysqli_fetch_assoc($r)) {
			$name = (string) ($row['name'] ?? '');
			if (function_exists('decode')) {
				$name = trim(decode($name, 1));
			} else {
				$name = trim(strip_tags($name));
			}
			if ($name === '') {
				$name = t('reader.ending.untitled');
			}
			$titles[(int) ($row['id'] ?? 0)] = $name;
		}
	}
	$out = array();
	foreach ($ids as $sid) {
		$out[] = array(
			'id' => $sid,
			'title' => $titles[$sid] ?? t('reader.ending.untitled'),
		);
	}
	return $out;
}

/**
 * Tabs for other discovered endings. Classic loads the node in the play view.
 * Lite links to that screen.
 */
function choosology_ending_tabs_html(mysqli $db, int $advid, int $screenid, string $surface): string
{
	$tabs = choosology_discovered_ending_tabs($db, $advid, $screenid);
	if (!$tabs) {
		return '';
	}
	$html = '<div class="ending-tabs" role="navigation" aria-label="' . ta('reader.ending.tabs_label') . '">';
	foreach ($tabs as $tab) {
		$label = htmlspecialchars($tab['title'], ENT_QUOTES, 'UTF-8');
		if ($surface === 'lite') {
			if (!function_exists('choosology_lite_url')) {
				require_once __DIR__ . '/lite-helpers.php';
			}
			$href = choosology_lite_url('view.php?id=' . $advid . '&screen=' . $tab['id'] . '&from=' . $screenid);
			$html .= '<a class="ending-tab" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
		} else {
			$html .= '<button type="button" class="ending-tab" onclick="goToScreen(\''
				. (int) $tab['id'] . '\', ' . (int) $screenid . ', 0, this)">' . $label . '</button>';
		}
	}
	$html .= '</div>';
	return $html;
}

function choosology_ending_comments_html(mysqli $db, int $advid, int $screenid): string
{
	$rows = choosology_ending_screen_comments($db, $advid, $screenid);
	if (!$rows) {
		return '';
	}
	$html = '<div class="ending-comments">';
	foreach ($rows as $row) {
		$html .= '<p class="ending-comment"><strong>'
			. htmlspecialchars($row['author'], ENT_QUOTES, 'UTF-8')
			. '</strong> '
			. nl2br(htmlspecialchars($row['text'], ENT_QUOTES, 'UTF-8'))
			. '</p>';
	}
	$html .= '</div>';
	return $html;
}
