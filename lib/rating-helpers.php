<?php
/**
 * Story ratings (table `ratings`: adv, who, rating, screen, owner). Shared by
 * Classic's star widget (ratjax.php) and Lite's rating form (lite/rate.php).
 */

require_once __DIR__ . '/choosology-core.php';

/**
 * Readers' ratings only: the author's own (made while previewing) never count.
 *
 * @return array{average:float,count:int}
 */
function choosology_rating_summary(mysqli $db, int $advid): array
{
	$res = mysqli_query($db, 'SELECT AVG(r.rating) AS a, COUNT(*) AS c FROM ratings r WHERE r.adv = ' . (int) $advid . ' AND ' . choosology_not_author_sql('r', 'who'));
	$row = $res ? mysqli_fetch_assoc($res) : null;
	$count = (int) ($row['c'] ?? 0);
	return array('average' => $count > 0 ? round((float) $row['a'], 1) : 0.0, 'count' => $count);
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
	if ($user === '') {
		return array('ok' => 0, 'error' => 'Sign in to rate.');
	}
	if ($rating < 1 || $rating > 5) {
		return array('ok' => 0, 'error' => 'Choose a rating from 1 to 5.');
	}
	$res = mysqli_query($db, 'SELECT * FROM advs WHERE id = ' . (int) $advid . ' LIMIT 1');
	$adv = $res ? mysqli_fetch_assoc($res) : null;
	if (!function_exists('choosology_adventure_can_view')) {
		require_once __DIR__ . '/adventure-review-helpers.php';
	}
	if (!is_array($adv) || !choosology_adventure_can_view($adv, $user)) {
		return array('ok' => 0, 'error' => 'That experiment isn\'t available.');
	}
	$owner = (string) ($adv['user'] ?? '');
	if ($owner !== '' && $owner === $user) {
		return array('ok' => 0, 'error' => 'Ratings come from readers, so you can\'t rate your own experiment.');
	}
	if (choosology_rating_mine($db, $user, $advid) > 0) {
		$stmt = mysqli_prepare($db, 'UPDATE ratings SET rating = ? WHERE adv = ? AND who = ?');
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'iis', $rating, $advid, $user);
		}
	} else {
		$stmt = mysqli_prepare($db, 'INSERT INTO ratings (adv, who, rating, screen, owner) VALUES (?, ?, ?, ?, ?)');
		if ($stmt) {
			mysqli_stmt_bind_param($stmt, 'isiis', $advid, $user, $rating, $screen, $owner);
		}
	}
	if (!$stmt || !mysqli_stmt_execute($stmt)) {
		return array('ok' => 0, 'error' => 'Could not save the rating.');
	}
	mysqli_stmt_close($stmt);
	$sum = choosology_rating_summary($db, $advid);
	$avg = mysqli_real_escape_string($db, (string) $sum['average']);
	mysqli_query($db, "UPDATE advs SET rating = '$avg' WHERE id = " . (int) $advid . ' LIMIT 1');
	return array('ok' => 1, 'average' => $sum['average'], 'count' => $sum['count'], 'rating' => $rating);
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
		? 'Average rating ' . $sum['average'] . ' (' . choosology_rating_count_label($sum['count']) . ')'
		: 'Not rated yet';
	$html = '<div class="lite-rate">';
	$flash = '';
	if (!empty($_SESSION['lite_rate_flash']) && is_array($_SESSION['lite_rate_flash'])
		&& (int) ($_SESSION['lite_rate_flash']['adv'] ?? 0) === $advid) {
		$flash = (string) ($_SESSION['lite_rate_flash']['text'] ?? '');
		unset($_SESSION['lite_rate_flash']);
	}
	if ($user === '') {
		$html .= '<p>' . $esc($summary) . '. <a href="' . $esc(choosology_lite_url('login.php')) . '">Sign in</a> to rate this experiment.</p>';
		return $html . '</div>';
	}
	if (choosology_rating_is_author($db, $user, $advid)) {
		$html .= '<p class="lite-muted">' . $esc($summary) . ' · Ratings come from readers; your preview isn\'t counted.</p>';
		return $html . '</div>';
	}
	if (empty($_SESSION['lite_rate_token'])) {
		$_SESSION['lite_rate_token'] = bin2hex(random_bytes(16));
	}
	$mine = choosology_rating_mine($db, $user, $advid);
	$id = 'lite-rate-' . $advid;
	$html .= '<form method="post" action="' . $esc(choosology_lite_url('rate.php')) . '">';
	$html .= '<label for="' . $id . '">' . ($mine > 0 ? 'Your rating' : 'Rate this experiment') . '</label> ';
	$html .= '<select id="' . $id . '" name="rating" required>';
	if ($mine < 1) {
		$html .= '<option value="">Choose…</option>';
	}
	for ($i = 1; $i <= 5; $i++) {
		$html .= '<option value="' . $i . '"' . ($i === $mine ? ' selected' : '') . '>' . $i . '</option>';
	}
	$html .= '</select> ';
	$html .= '<input type="hidden" name="adv" value="' . $advid . '">';
	$html .= '<input type="hidden" name="screen" value="' . $screenid . '">';
	$html .= '<input type="hidden" name="from" value="' . $from . '">';
	$html .= '<input type="hidden" name="token" value="' . $esc((string) $_SESSION['lite_rate_token']) . '">';
	$html .= '<button type="submit" class="lite-btn">' . ($mine > 0 ? 'Change' : 'Rate') . '</button>';
	$html .= '</form>';
	$html .= '<p class="lite-muted">' . $esc($summary) . ($flash !== '' ? ' · ' . $esc($flash) : '') . '</p>';
	return $html . '</div>';
}
