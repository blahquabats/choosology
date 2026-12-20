<?php
/**
 * Story ratings (table `ratings`: adv, who, rating, screen, owner, anon_key). Shared by
 * Classic's star widget (ratjax.php) and Lite's rating form (lite/rate.php).
 *
 * Signed-in readers rate as themselves (`who` = their name). Signed-out readers rate
 * anonymously (`who` = '', `anon_key` = a random key kept in their PHP session), only after
 * reaching an ending in that visit, one rating per visit per story, and with less weight in the
 * composite (choosology_rating_composite() in choosology-core.php).
 * Schema: sql/anon_ratings_setup.sql.
 */

require_once __DIR__ . '/choosology-core.php';

function choosology_rating_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$have = array();
	$res = @mysqli_query($db, "SHOW COLUMNS FROM ratings WHERE Field IN ('anon_key', 'rated_at')");
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$have[(string) $row['Field']] = true;
	}
	if (empty($have['anon_key'])) {
		@mysqli_query($db, 'ALTER TABLE ratings ADD COLUMN anon_key CHAR(32) NULL DEFAULT NULL, ADD KEY ratings_adv_anon (adv, anon_key)');
	}
	/* When a rating was last given or changed (NULL for ratings from before it was kept),
	   so the Clipboard can show new ratings since a member's last visit. */
	if (empty($have['rated_at'])) {
		@mysqli_query($db, 'ALTER TABLE ratings ADD COLUMN rated_at DATETIME NULL DEFAULT NULL');
	}
}

/** Whether $key looks like a rater key we issued. */
function choosology_rating_anon_key_valid(string $key): bool
{
	return (bool) preg_match('/^[a-f0-9]{32}$/', $key);
}

/**
 * This visit's anonymous rater key ('' when it has none and $create is false).
 * Kept in the PHP session the site already uses for signed-out readers (no separate
 * cookie), so it lasts as long as the visit and only lets them change their own rating.
 */
function choosology_rating_anon_key(bool $create = false): string
{
	if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
		@session_start();
	}
	$key = (string) ($_SESSION['anon_rater_key'] ?? '');
	if (choosology_rating_anon_key_valid($key)) {
		return $key;
	}
	if (!$create) {
		return '';
	}
	$key = bin2hex(random_bytes(16));
	$_SESSION['anon_rater_key'] = $key;
	return $key;
}

/** A signed-out reader may rate a story once they've reached one of its endings this visit. */
function choosology_rating_anon_eligible(int $advid): bool
{
	return $advid > 0 && !empty($_SESSION['ending_finds'][$advid]) && is_array($_SESSION['ending_finds'][$advid]);
}

/**
 * Readers' composite rating: signed-in ratings count fully, anonymous ones for less;
 * the author's own (made while previewing) never count.
 *
 * @return array{average:float,count:int,signed:int,anonymous:int}
 */
function choosology_rating_summary(mysqli $db, int $advid): array
{
	$res = mysqli_query(
		$db,
		"SELECT (r.who = '') AS anon, SUM(r.rating) AS s, COUNT(*) AS c FROM ratings r WHERE r.adv = " . (int) $advid
		. ' AND ' . choosology_not_author_sql('r', 'who') . ' GROUP BY anon'
	);
	$signedSum = 0.0;
	$signedCount = 0;
	$anonSum = 0.0;
	$anonCount = 0;
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		if ((int) $row['anon'] === 1) {
			$anonSum = (float) $row['s'];
			$anonCount = (int) $row['c'];
		} else {
			$signedSum = (float) $row['s'];
			$signedCount = (int) $row['c'];
		}
	}
	return choosology_rating_composite($signedSum, $signedCount, $anonSum, $anonCount);
}

/** Store the composite on the story (advs.rating; 'NA' when no reader has rated it). */
function choosology_rating_store_average(mysqli $db, int $advid): array
{
	$sum = choosology_rating_summary($db, $advid);
	$value = $sum['count'] > 0 ? (string) $sum['average'] : 'NA';
	mysqli_query($db, "UPDATE advs SET rating = '" . mysqli_real_escape_string($db, $value) . "' WHERE id = " . (int) $advid . ' LIMIT 1');
	return $sum;
}

/** This browser's anonymous rating for a story, or 0. */
function choosology_rating_mine_anon(mysqli $db, string $anonKey, int $advid): int
{
	if (!choosology_rating_anon_key_valid($anonKey)) {
		return 0;
	}
	choosology_rating_ensure_schema($db);
	$stmt = mysqli_prepare($db, "SELECT rating FROM ratings WHERE adv = ? AND who = '' AND anon_key = ? LIMIT 1");
	if (!$stmt) {
		return 0;
	}
	mysqli_stmt_bind_param($stmt, 'is', $advid, $anonKey);
	mysqli_stmt_execute($stmt);
	$mine = 0;
	mysqli_stmt_bind_result($stmt, $mine);
	$found = mysqli_stmt_fetch($stmt);
	mysqli_stmt_close($stmt);
	return $found ? (int) $mine : 0;
}

/** Whether $user wrote the experiment (authors can't rate their own). */
function choosology_rating_is_author(mysqli $db, string $user, int $advid): bool
{
	if ($user === '') {
		return false;
	}
	$res = mysqli_query($db, 'SELECT user FROM advs WHERE id = ' . (int) $advid . ' LIMIT 1');
	$row = $res ? mysqli_fetch_assoc($res) : null;
	return is_array($row) && (string) ($row['user'] ?? '') === $user;
}

/** The signed-in reader's own rating for a story, or 0. */
function choosology_rating_mine(mysqli $db, string $user, int $advid): int
{
	if ($user === '') {
		return 0;
	}
	$stmt = mysqli_prepare($db, 'SELECT rating FROM ratings WHERE adv = ? AND who = ? LIMIT 1');
	if (!$stmt) {
		return 0;
	}
	mysqli_stmt_bind_param($stmt, 'is', $advid, $user);
	mysqli_stmt_execute($stmt);
	$mine = 0;
	mysqli_stmt_bind_result($stmt, $mine);
	$found = mysqli_stmt_fetch($stmt);
	mysqli_stmt_close($stmt);
	return $found ? (int) $mine : 0;
}

/**
 * Save (or change) a reader's rating, then refresh the story's stored average.
 *
 * @return array{ok:int,error?:string,average?:float,count?:int,rating?:int}
 */
function choosology_rating_save(mysqli $db, string $user, int $advid, int $screen, int $rating): array
{
	if ($rating < 1 || $rating > 5) {
		return array('ok' => 0, 'error' => t('reader.rating.error_range'));
	}
	if ($user === '') {
		return choosology_rating_save_anonymous($db, $advid, $screen, $rating);
	}
	$res = mysqli_query($db, 'SELECT * FROM advs WHERE id = ' . (int) $advid . ' LIMIT 1');
	$adv = $res ? mysqli_fetch_assoc($res) : null;
	if (!function_exists('choosology_adventure_can_view')) {
		require_once __DIR__ . '/adventure-review-helpers.php';
	}
	if (!is_array($adv) || !choosology_adventure_can_view($adv, $user)) {
		return array('ok' => 0, 'error' => t('reader.rating.error_unavailable'));
	}
	$owner = (string) ($adv['user'] ?? '');
	if ($owner !== '' && $owner === $user) {
		return array('ok' => 0, 'error' => t('reader.rating.error_own'));
	}
	choosology_rating_ensure_schema($db);
	if (choosology_rating_mine($db, $user, $advid) > 0) {
		$stmt = mysqli_prepare($db, 'UPDATE ratings SET rating = ?, rated_at = NOW() WHERE adv = ? AND who = ?');
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'iis', $rating, $advid, $user);
		}
	} else {
		$stmt = mysqli_prepare($db, 'INSERT INTO ratings (adv, who, rating, screen, owner, rated_at) VALUES (?, ?, ?, ?, ?, NOW())');
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'isiis', $advid, $user, $rating, $screen, $owner);
		}
	}
	if (!$stmt || !mysqli_stmt_execute($stmt)) {
		return array('ok' => 0, 'error' => t('reader.rating.error_save'));
	}
	mysqli_stmt_close($stmt);
	$sum = choosology_rating_store_average($db, $advid);
	return array('ok' => 1, 'average' => $sum['average'], 'count' => $sum['count'], 'rating' => $rating);
}

/**
 * A signed-out reader's rating: only after reaching an ending this visit, one per
 * visit per story (rating again changes it), weighted down in the composite.
 *
 * @return array{ok:int,error?:string,average?:float,count?:int,rating?:int}
 */
function choosology_rating_save_anonymous(mysqli $db, int $advid, int $screen, int $rating): array
{
	if ($rating < 1 || $rating > 5) {
		return array('ok' => 0, 'error' => t('reader.rating.error_range'));
	}
	if (!choosology_rating_anon_eligible($advid)) {
		return array('ok' => 0, 'error' => t('reader.rating.error_ending_first'));
	}
	$res = mysqli_query($db, 'SELECT * FROM advs WHERE id = ' . (int) $advid . ' LIMIT 1');
	$adv = $res ? mysqli_fetch_assoc($res) : null;
	if (!function_exists('choosology_adventure_can_view')) {
		require_once __DIR__ . '/adventure-review-helpers.php';
	}
	if (!is_array($adv) || !choosology_adventure_can_view($adv, '')) {
		return array('ok' => 0, 'error' => t('reader.rating.error_unavailable'));
	}
	choosology_rating_ensure_schema($db);
	$key = choosology_rating_anon_key(true);
	$owner = (string) ($adv['user'] ?? '');
	if (choosology_rating_mine_anon($db, $key, $advid) > 0) {
		$stmt = mysqli_prepare($db, "UPDATE ratings SET rating = ?, rated_at = NOW() WHERE adv = ? AND who = '' AND anon_key = ?");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'iis', $rating, $advid, $key);
		}
	} else {
		$stmt = mysqli_prepare($db, "INSERT INTO ratings (adv, who, rating, screen, owner, anon_key, rated_at) VALUES (?, '', ?, ?, ?, ?, NOW())");
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'iiiss', $advid, $rating, $screen, $owner, $key);
		}
	}
	if (!$stmt || !mysqli_stmt_execute($stmt)) {
		return array('ok' => 0, 'error' => t('reader.rating.error_save'));
	}
	mysqli_stmt_close($stmt);
	$sum = choosology_rating_store_average($db, $advid);
	return array('ok' => 1, 'average' => $sum['average'], 'count' => $sum['count'], 'rating' => $rating);
}

/** The note shown to signed-out raters. */
function choosology_rating_anon_note(): string
{
	return t('reader.rating.anon_note');
}

/**
 * Lite's rating form for an end screen (or a sign-in prompt). Posts to
 * lite/rate.php, which returns to the same screen.
 */
function choosology_lite_rating_form_html(mysqli $db, int $advid, int $screenid, int $from = 0): string
{
	$esc = function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$user = (string) ($_SESSION['user'] ?? '');
	$sum = choosology_rating_summary($db, $advid);
	$summary = $sum['count'] > 0
		? t('reader.rating.average_lite', array('average' => $sum['average'], 'count_label' => choosology_rating_count_label($sum['count'])))
		: t('reader.rating.not_rated');
	$html = '<div class="lite-rate">';
	$flash = '';
	if (!empty($_SESSION['lite_rate_flash']) && is_array($_SESSION['lite_rate_flash'])
		&& (int) ($_SESSION['lite_rate_flash']['adv'] ?? 0) === $advid) {
		$flash = (string) ($_SESSION['lite_rate_flash']['text'] ?? '');
		unset($_SESSION['lite_rate_flash']);
	}
	if ($user === '' && !choosology_rating_anon_eligible($advid)) {
		$html .= '<p>' . th('reader.rating.sign_in_to_rate', array('summary' => $summary), array(
			'link_start' => '<a href="' . $esc(choosology_lite_url('login.php')) . '">',
			'link_end' => '</a>',
		)) . '</p>';
		return $html . '</div>';
	}
	if (choosology_rating_is_author($db, $user, $advid)) {
		$html .= '<p class="lite-muted">' . th('reader.rating.author_note', array('summary' => $summary)) . '</p>';
		return $html . '</div>';
	}
	if (empty($_SESSION['lite_rate_token'])) {
		$_SESSION['lite_rate_token'] = bin2hex(random_bytes(16));
	}
	$mine = $user !== ''
		? choosology_rating_mine($db, $user, $advid)
		: choosology_rating_mine_anon($db, choosology_rating_anon_key(false), $advid);
	$id = 'lite-rate-' . $advid;
	$html .= '<form method="post" action="' . $esc(choosology_lite_url('rate.php')) . '">';
	$html .= '<label for="' . $id . '">' . th($mine > 0 ? 'reader.rating.your_rating' : 'reader.rating.rate_this') . '</label> ';
	$html .= '<select id="' . $id . '" name="rating" required>';
	if ($mine < 1) {
		$html .= '<option value="">' . th('reader.rating.choose') . '</option>';
	}
	for ($i = 1; $i <= 5; $i++) {
		$html .= '<option value="' . $i . '"' . ($i === $mine ? ' selected' : '') . '>' . $i . '</option>';
	}
	$html .= '</select> ';
	$html .= '<input type="hidden" name="adv" value="' . $advid . '">';
	$html .= '<input type="hidden" name="screen" value="' . $screenid . '">';
	$html .= '<input type="hidden" name="from" value="' . $from . '">';
	$html .= '<input type="hidden" name="token" value="' . $esc((string) $_SESSION['lite_rate_token']) . '">';
	$html .= '<button type="submit" class="lite-btn">' . th($mine > 0 ? 'reader.rating.change' : 'reader.rating.rate') . '</button>';
	$html .= '</form>';
	$html .= '<p class="lite-muted">' . $esc($summary) . ($flash !== '' ? ' · ' . $esc($flash) : '') . '</p>';
	if ($user === '') {
		$html .= '<p class="lite-muted">' . $esc(choosology_rating_anon_note()) . ' <a href="' . $esc(choosology_lite_url('login.php')) . '">' . th('reader.rating.sign_in') . '</a></p>';
	}
	return $html . '</div>';
}
