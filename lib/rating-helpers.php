<?php
/**
 * Story ratings (table `ratings`: adv, who, rating, screen, owner, anon_key). Shared by
 * Classic's star widget (ratjax.php) and Lite's rating form (lite/rate.php).
 *
 * Signed-in readers rate as themselves (`who` = their name). Signed-out readers rate
 * anonymously (`who` = '', `anon_key` = a random key kept in their PHP session), only after
 * reaching an ending in that visit, one rating per visit per story, and with less weight in the
 * composite (choosology_rating_composite() in choosology-core.php).
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/choosology-core.php';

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

/** A signed-out reader may rate a story once they've reached one of its endings this visit, or come full circle in one without. */
function choosology_rating_anon_eligible(int $advid): bool
{
	return $advid > 0 && (!empty($_SESSION['looped'][$advid])
		|| (!empty($_SESSION['ending_finds'][$advid]) && is_array($_SESSION['ending_finds'][$advid])));
}

/**
 * Readers' composite rating: signed-in ratings count fully, anonymous ones for less;
 * the author's own (made while previewing) never count.
 *
 * @return array{average:float,count:int,signed:int,anonymous:int}
 */
function choosology_rating_summary(mysqli $db, int $advid): array
{
	return choosology_rating_summaries($db, array($advid))[$advid];
}

/**
 * The same for a list of stories, in one query.
 *
 * @param list<int> $advids
 * @return array<int,array{average:float,count:int,signed:int,anonymous:int}> one for every id asked for
 */
function choosology_rating_summaries(mysqli $db, array $advids): array
{
	$advids = array_values(array_unique(array_map('intval', $advids)));
	if ($advids === array()) {
		return array();
	}
	$sums = array_fill_keys($advids, array(0.0, 0, 0.0, 0)); /* signed sum and count, anonymous sum and count */
	$res = mysqli_query(
		$db,
		"SELECT r.adv, (r.who = '') AS anon, SUM(r.rating) AS s, COUNT(*) AS c FROM ratings r WHERE r.adv IN (" . implode(',', $advids)
		. ') AND ' . choosology_not_author_sql('r', 'who') . ' GROUP BY r.adv, anon'
	);
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$at = (int) $row['anon'] === 1 ? 2 : 0;
		$sums[(int) $row['adv']][$at] = (float) $row['s'];
		$sums[(int) $row['adv']][$at + 1] = (int) $row['c'];
	}
	return array_map(static fn(array $s): array => choosology_rating_composite($s[0], $s[1], $s[2], $s[3]), $sums);
}

/** What `advs.rating` holds for a summary: the average, or 'NA' when no reader has rated the story. */
function choosology_rating_stored_value(array $summary): string
{
	return $summary['count'] > 0 ? (string) $summary['average'] : 'NA';
}

/** Store the composite on the story (advs.rating; 'NA' when no reader has rated it). */
function choosology_rating_store_average(mysqli $db, int $advid): array
{
	$sum = choosology_rating_summary($db, $advid);
	mysqli_query($db, "UPDATE advs SET rating = '" . mysqli_real_escape_string($db, choosology_rating_stored_value($sum)) . "' WHERE id = " . (int) $advid . ' LIMIT 1');
	return $sum;
}

/** This browser's anonymous rating for a story, or 0. */
function choosology_rating_mine_anon(mysqli $db, string $anonKey, int $advid): int
{
	if (!choosology_rating_anon_key_valid($anonKey)) {
		return 0;
	}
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
 * This reader's own ratings for a list of stories (signed in, or this visit's anonymous ones).
 *
 * @param list<int> $advids
 * @return array<int,int> only the stories they rated
 */
function choosology_rating_mine_all(mysqli $db, string $user, array $advids): array
{
	$key = $user === '' ? choosology_rating_anon_key(false) : '';
	if ($advids === array() || ($user === '' && $key === '')) {
		return array();
	}
	$in = implode(',', array_map('intval', $advids));
	$rows = $user !== ''
		? choosology_db_all($db, "SELECT adv, rating FROM ratings WHERE adv IN ($in) AND who = ?", array($user))
		: choosology_db_all($db, "SELECT adv, rating FROM ratings WHERE adv IN ($in) AND who = '' AND anon_key = ?", array($key));
	return array_map('intval', array_column($rows, 'rating', 'adv'));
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
	require_once __DIR__ . '/clipboard-helpers.php';
	choosology_awards_expect();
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

/** The stars for a story. $card: its row from choosology_story_cards_details(), when it is one of a list. */
function assembleRating($which, $readonly=true, $smallrat = 0, ?array $card = null)
{
    global $db, $name;
    $rat = 0;
    $myrating = null;
    $avg = null;
    $count = 0;
    if(!$which) return false;
    $advRow = $card !== null
        ? array('user' => $card['advuser'], 'rating' => $card['rating'])
        : choosology_db_one($db, 'SELECT user, rating FROM advs WHERE id = ?', array((int) $which));
    if (!$advRow) {
        return false;
    }
    /* Signed-out readers may rate once they've reached an ending this visit (weighted down);
       the author never rates their own story. */
    $anonRater = !$name;
    if ($anonRater && !choosology_rating_anon_eligible((int) $which)) {
        $readonly = true;
    }
    $isAuthor = $name && ($advRow['user'] ?? '') === $name;
    if ($isAuthor) {
        $readonly = true;
    }
    /* Readers' composite: signed-in ratings count fully, anonymous ones for less; the author's own never count. */
    $sumRow = $card['rating_summary'] ?? choosology_rating_summary($db, (int) $which);
    $count = (int) $sumRow['count'];
    $storedRating = (string) ($advRow['rating'] ?? '');
    $nextStored = choosology_rating_stored_value($sumRow);
    if ($storedRating !== $nextStored && !($nextStored === 'NA' && $storedRating === '')) {
        choosology_db_exec($db, 'UPDATE advs SET rating = ? WHERE id = ?', array($nextStored, (int) $which));
    }
    if ($count > 0) {
        $rat = $sumRow['average'];
        $avg = th('reader.rating.average_stars', array('average' => $rat));
    } else {
        $avg = th('reader.rating.not_enough');
        $rat = 0;
    }
    if(!$rat) $rat=0;
    $countLabel = choosology_rating_count_label((int) $count);
    if($smallrat) {
        return makeStars($rat, 1) . ($countLabel !== '' ? "<span class='rating-count'>" . htmlspecialchars($countLabel, ENT_QUOTES, 'UTF-8') . "</span>" : '');
    }
    /* An author's old self-rating no longer counts, so it isn't shown to them as "Your rating" either. */
    $mine = $isAuthor ? 0 : ($card['rating_mine'] ?? ($anonRater
        ? choosology_rating_mine_anon($db, choosology_rating_anon_key(false), (int) $which)
        : choosology_rating_mine($db, (string) $name, (int) $which)));
    if ($mine > 0) {
        $myrating = $mine;
    }
    if ($count > 0 && $countLabel !== '') {
        $avg .= ' · ' . htmlspecialchars($countLabel, ENT_QUOTES, 'UTF-8');
    }
    $ratdesc = '';
    if(!$myrating)
    {
        $myrating=0;
        if(!$readonly) $ratdesc = th('reader.rating.not_rated_yet');
    }
    else {
        $ratdesc = th('reader.rating.yours_stars', array('rating' => $myrating));
    }
    if(!$avg) $avg = th('reader.rating.not_enough');
    $id=$which;
    $output= "<div class='rateresponse$id' role='status' data-count-label='" . htmlspecialchars($countLabel, ENT_QUOTES, 'UTF-8') . "' style='margin-left:auto;margin-right:auto;width:auto;text-align:center;white-space:nowrap;font-size:8pt;'>$avg</div>";
    $output.= "<div class='starsholder' id='starsholder$id'>
	<input type='hidden' value='$rat' class='starsrating$id'>
		<div class='loading starsloading$id' aria-hidden='true'>&nbsp;</div>
		";
    if(!$readonly) $output = str_replace("<div class='starsholder'", "<div class='starsholder' role='group' aria-label='" . ta('reader.ending.rate_prompt') . "'", $output);
    $rateScreen = choosology_get_int('screen');
    for($x=1; $x<=5; $x++)
    {
        /* Filled here, not by a script: Lite has none. showAvgStars() refills them after a rating. */
        $filled = (int) round(100 * max(0, min(1, (float) $rat - ($x - 1))));
        $output.="<div class='star'><div class='avgstar avgstar$x' id=\"stavg{$x}-$id\" style='width:{$filled}%'><img src=\"images/icons/ratings/greenstar-o.png\" id=\"stavgs$x\" alt=\"\"";
        if(!$readonly) $output.=" onmouseover=\"highlightStars($x, $id)\"";
        $output.="></div>\n      ";
        /* The words beside the stars give the average; the stars are pictures of it, or buttons. */
        $star = "<img src=\"images/icons/ratings/star-n.png\" id=\"st{$x}-$id\" alt=\"\"" . ($readonly ? '' : " class=\"ratingstar$x\"") . ">";
        $output .= $readonly ? $star : "<button type='button' class='rate-star' onclick=\"sendRating($x,{$id},{$rateScreen});\" onmouseover=\"highlightStars($x, $id)\" onfocus=\"highlightStars($x, $id)\" onmouseout=\"showAvgStars($id)\" onblur=\"showAvgStars($id)\""
            . " title=\"" . ta('reader.rating.click_to_rate') . "\" aria-label=\"" . ta('reader.rating.star', array('n' => $x)) . "\">$star</button>";
        $output.= "</div>";
    }
    $output.= "</div>";
    if ($anonRater && !$readonly) {
        $ratdesc .= "<br/><span class='rate-anon-note'>" . htmlspecialchars(choosology_rating_anon_note(), ENT_QUOTES, 'UTF-8') . "</span>";
    }
    $output.= "<div class='rateyours$id' style='margin-left:auto;margin-right:auto;width:auto;text-align:center;white-space:nowrap;font-size:8pt;'>$ratdesc</div>";
    return $output;
}
