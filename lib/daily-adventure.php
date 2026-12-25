<?php
/**
 * The Experiment of the Day: the story Classic and Lite Home open for visitors and highlight for
 * members. It only ever comes from the list an admin approved (Admin → Experiment of the Day):
 *
 *   advs.featured        on the approved list
 *   advs.featured_at     when it was approved
 *   advs.featured_hash   what was approved (choosology_daily_fingerprint()). Words or pictures
 *                        changed since then take a story off Home until it is approved again.
 *   daily_adventures     which story each day showed; an approved story comes round again once
 *                        the others have had their turn
 *
 * Nothing approved means no Experiment of the Day: Home then shows a wall of experiments instead.
 * It is never filled from anywhere else.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/content-labels.php';

/** What an approval covers: every word and picture readers can meet. Moving cards about or changing colours doesn't touch it. */
function choosology_daily_fingerprint(mysqli $db, int $id): string
{
	$adv = choosology_db_one($db, 'SELECT title, description, pic, `begin` FROM advs WHERE id = ?', array($id));
	if ($adv === null) {
		return '';
	}
	$screens = choosology_db_all($db, 'SELECT id, text, pic, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8
		FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) NOT IN (1, \'1\') ORDER BY id', array((string) $id));
	/* Every value as text: whole numbers come back as numbers or text depending on the query. */
	$plain = static fn(array $row): array => array_map('strval', array_values($row));
	return sha1(serialize(array($plain($adv), array_map($plain, $screens))));
}

/**
 * The approved stories with where each stands: 'ready', 'changed' (since it was approved),
 * 'held' or 'unlisted' (not public, or only for members who turned explicit content on, so not
 * shown), longest since its last turn first.
 *
 * @return list<array{id:int,title:string,user:string,approved:string,state:string,last_shown:string}>
 */
function choosology_daily_approved(mysqli $db): array
{
	$out = array();
	foreach (choosology_db_all($db, "SELECT a.id, a.title, a.user, a.avail, a.edited, a.featured_at, a.featured_hash, a.content_labels, IFNULL(a.review_hold, 0) AS held,
			s.id AS start, IFNULL((SELECT MAX(d.day) FROM daily_adventures d WHERE d.adv = a.id), '') AS last_shown
		FROM advs a
		LEFT JOIN advscreens s ON s.id = a.`begin`
		WHERE a.featured = 1
		ORDER BY last_shown, a.featured_at, a.id") as $row) {
		$out[] = array(
			'id' => (int) $row['id'],
			'title' => choosology_title_text($row['title']),
			'user' => (string) $row['user'],
			'approved' => (string) $row['featured_at'],
			'state' => choosology_daily_state($db, $row),
			'last_shown' => (string) $row['last_shown'],
		);
	}
	return $out;
}

/** @param array<string,mixed> $row an approved story: id, avail, held, start, edited, featured_at, featured_hash */
function choosology_daily_state(mysqli $db, array $row): string
{
	if ((int) $row['held'] === 1) {
		return 'held';
	}
	if ((string) $row['avail'] !== 'public' || empty($row['start']) || in_array('explicit', choosology_labels_list($row['content_labels']), true)) {
		return 'unlisted';
	}
	/* An untouched story needs no second reading of its screens. */
	if ((string) $row['featured_hash'] !== '' && (string) $row['edited'] < (string) $row['featured_at']) {
		return 'ready';
	}
	return (string) $row['featured_hash'] !== '' && hash_equals((string) $row['featured_hash'], choosology_daily_fingerprint($db, (int) $row['id'])) ? 'ready' : 'changed';
}

/** @return list<int> the approved stories that can be shown now, the next one due first */
function choosology_daily_ready(mysqli $db): array
{
	return array_values(array_map(
		static fn(array $s): int => $s['id'],
		array_filter(choosology_daily_approved($db), static fn(array $s): bool => $s['state'] === 'ready')
	));
}

/**
 * Today's story, the same for everyone all day; null when nothing approved can be shown.
 * The day's first visit settles it. If it is withdrawn, edited or unpublished during the day,
 * the next approved story takes over.
 *
 * @param list<int>|null $ready choosology_daily_ready(), when the caller has it
 */
function choosology_daily_today(mysqli $db, ?array $ready = null): ?int
{
	$ready ??= choosology_daily_ready($db);
	$today = date('Y-m-d');
	$chosen = choosology_db_value($db, 'SELECT adv FROM daily_adventures WHERE day = ?', array($today));
	if ($chosen !== null && in_array((int) $chosen, $ready, true)) {
		return (int) $chosen;
	}
	if (!$ready) {
		return null;
	}
	if ($chosen === null) {
		/* Two first visits at once: both then read the one that got in. */
		choosology_db_exec($db, 'INSERT IGNORE INTO daily_adventures (day, adv) VALUES (?, ?)', array($today, $ready[0]));
		$chosen = choosology_db_value($db, 'SELECT adv FROM daily_adventures WHERE day = ?', array($today));
		choosology_daily_reward($db, (int) $chosen);
		return in_array((int) $chosen, $ready, true) ? (int) $chosen : $ready[0];
	}
	choosology_db_exec($db, 'UPDATE daily_adventures SET adv = ? WHERE day = ?', array($ready[0], $today));
	choosology_daily_reward($db, $ready[0]);
	return $ready[0];
}

/**
 * The author's Degree for having the Experiment of the Day, given as the story takes its place:
 * another one may replace it later the same day. Authors from before the Degree existed get it from
 * the count (choosology_degree_sync()).
 */
function choosology_daily_reward(mysqli $db, int $id): void
{
	require_once __DIR__ . '/clipboard-helpers.php';
	choosology_award_achievement($db, (string) choosology_db_value($db, 'SELECT user FROM advs WHERE id = ?', array($id)), 'red_letter_day');
}

/**
 * The approved stories this reader's content label settings allow. Home opens a story without
 * being asked, so one they want a warning about is left out too.
 *
 * @param list<int> $ready
 * @return list<int> in the same order
 */
function choosology_daily_wanted(mysqli $db, array $ready): array
{
	$want = choosology_label_reader_sql('a', true);
	if ($want === '' || !$ready) {
		return $ready;
	}
	$can = array_map('intval', array_column(choosology_db_all($db, 'SELECT a.id FROM advs a WHERE a.id IN (' . implode(',', array_map('intval', $ready)) . ')' . $want), 'id'));
	return array_values(array_intersect($ready, $can));
}

/** Today's story for this reader: the one everybody has, or another approved one when they avoid it. */
function choosology_daily_for_reader(mysqli $db, array $ready): ?int
{
	$today = choosology_daily_today($db, $ready);
	$wanted = choosology_daily_wanted($db, $ready);
	return in_array($today, $wanted, true) ? $today : ($wanted[0] ?? null);
}

/** The approved story after this one ("Start with another"), going round the list; null when there is no other. */
function choosology_daily_after(mysqli $db, int $id): ?int
{
	$ready = choosology_daily_wanted($db, choosology_daily_ready($db));
	sort($ready);
	if (count(array_diff($ready, array($id))) === 0) {
		return null;
	}
	foreach ($ready as $next) {
		if ($next > $id) {
			return $next;
		}
	}
	return $ready[0];
}

/**
 * Approve a story as it is now, or take it off the list. Admins only; the caller checks.
 *
 * @return array{ok:bool,error?:string,id?:int,featured?:int}
 */
function choosology_daily_approve(mysqli $db, int $id, bool $on): array
{
	$row = choosology_db_one($db, "SELECT avail, `begin` FROM advs WHERE id = ? AND avail <> 'removed'", array($id));
	if ($row === null) {
		return array('ok' => false, 'error' => 'Experiment not found.');
	}
	if (!$on) {
		choosology_db_exec($db, "UPDATE advs SET featured = 0, featured_at = NULL, featured_hash = '' WHERE id = ?", array($id));
		return array('ok' => true, 'id' => $id, 'featured' => 0);
	}
	if ((string) $row['avail'] !== 'public') {
		return array('ok' => false, 'error' => 'Only a public experiment can be the Experiment of the Day.');
	}
	choosology_db_exec($db, 'UPDATE advs SET featured = 1, featured_at = NOW(), featured_hash = ? WHERE id = ?', array(choosology_daily_fingerprint($db, $id), $id));
	return array('ok' => true, 'id' => $id, 'featured' => 1);
}

/**
 * Show this approved story today instead of the one whose turn it is.
 *
 * @return array{ok:bool,error?:string,id?:int}
 */
function choosology_daily_use_today(mysqli $db, int $id): array
{
	if (!in_array($id, choosology_daily_ready($db), true)) {
		return array('ok' => false, 'error' => 'Approve it first: only an approved, public experiment can be shown.');
	}
	choosology_db_exec($db, 'INSERT INTO daily_adventures (day, adv) VALUES (?, ?) ON DUPLICATE KEY UPDATE adv = VALUES(adv)', array(date('Y-m-d'), $id));
	choosology_daily_reward($db, $id);
	return array('ok' => true, 'id' => $id);
}

/**
 * Public stories to approve: by title, or one by its number.
 *
 * @return list<array{id:int,title:string,user:string,approved:bool}>
 */
function choosology_daily_find(mysqli $db, string $term, int $limit = 12): array
{
	$term = trim($term);
	if ($term === '') {
		return array();
	}
	$number = ctype_digit(ltrim($term, '#')) ? (int) ltrim($term, '#') : 0;
	$rows = choosology_db_all($db, "SELECT a.id, a.title, a.user, a.featured FROM advs a INNER JOIN advscreens s ON s.id = a.`begin`
		WHERE a.avail = 'public' AND IFNULL(a.review_hold, 0) = 0 AND (a.id = $number OR " . choosology_title_search_sql($db, $term) . ")
		ORDER BY a.id = $number DESC, " . choosology_title_search_sql($db, $term, 'a', true) . ' DESC, ' . choosology_title_plain_sql('a') . ', a.id LIMIT ' . max(1, min(50, $limit)));
	return array_map(static fn(array $r): array => array(
		'id' => (int) $r['id'],
		'title' => choosology_title_text($r['title']),
		'user' => (string) $r['user'],
		'approved' => (int) $r['featured'] === 1,
	), $rows);
}
