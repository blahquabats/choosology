<?php
/**
 * Shared play-view rules: when Start over is useful, and the public author profile.
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/account-helpers.php';

/**
 * Start over only helps after the reader has left the opening screen.
 */
function choosology_play_show_start_over($screenId, $beginId): bool
{
	$screenId = trim((string) $screenId);
	$beginId = trim((string) $beginId);
	if ($screenId === '' || $beginId === '') {
		return false;
	}
	return $screenId !== $beginId;
}

/**
 * Public profile URL. Classic is a hash route; Lite is its own page.
 */
function choosology_author_profile_href(string $name, string $surface): string
{
	$encoded = rawurlencode(trim($name));
	if ($surface === 'lite') {
		if (!function_exists('choosology_lite_url')) {
			require_once __DIR__ . '/lite-helpers.php';
		}
		return choosology_lite_url('author.php?user=' . $encoded);
	}
	return '#/author/' . $encoded;
}

/** Profiles and offices are for members: a signed-out visitor gets plain names, and no way in. */
function choosology_profiles_open(): bool
{
	return !empty($_SESSION['user']);
}

/**
 * Author name as a link, or plain text when there is no account to show (draft guest).
 */
function choosology_author_byline_html(string $name, string $surface, string $class = 'view-sidebar-author'): string
{
	$name = trim($name);
	$safe = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
	if ($name === '' || strcasecmp($name, 'guest') === 0) {
		return $safe !== '' ? $safe : 'guest';
	}
	if (!choosology_profiles_open()) {
		return $safe;
	}
	$href = htmlspecialchars(choosology_author_profile_href($name, $surface), ENT_QUOTES, 'UTF-8');
	$class = $surface === 'classic' ? ' class="' . $class . '"' : '';
	return '<a' . $class . ' href="' . $href . '">' . $safe . '</a>';
}

/**
 * Public profile for a lab account. Null when that name has no account.
 * Counts only experiments a logged-out reader can find (public, not held).
 *
 * @return array{
 *   name:string,
 *   id:int,
 *   staff:bool,
 *   degrees:int,
 *   about_html:string,
 *   pic_id:int,
 *   joined:string,
 *   published_count:int,
 *   play_starts:int,
 *   rating_avg:?float,
 *   rating_count:int,
 *   experiments:list<array{id:int,title:string,plays:int,rating:string}>
 * }|null
 */
function choosology_author_public_profile(mysqli $db, string $name): ?array
{
	$name = trim($name);
	if ($name === '' || strlen($name) > 45) {
		return null;
	}
	$esc = mysqli_real_escape_string($db, $name);
	$userRes = mysqli_query(
		$db,
		"SELECT id, name, about, pic, joined, usertype, office_open FROM users WHERE name='$esc' LIMIT 1"
	);
	$user = $userRes ? mysqli_fetch_assoc($userRes) : null;
	if (!$user) {
		return null;
	}
	$storedName = (string) ($user['name'] ?? $name);

	if (!function_exists('choosology_adventure_discovery_sql')) {
		require_once __DIR__ . '/adventure-review-helpers.php';
	}
	require_once __DIR__ . '/clipboard-helpers.php';
	$discovery = choosology_adventure_discovery_sql('a', false);
	$escStored = mysqli_real_escape_string($db, $storedName);

	$stats = array('n' => 0, 'plays' => 0);
	$statsRes = mysqli_query(
		$db,
		"SELECT COUNT(*) AS n, COALESCE(SUM(a.play_starts),0) AS plays
		 FROM advs a
		 WHERE a.user='$escStored' AND $discovery"
	);
	if ($statsRes && ($row = mysqli_fetch_assoc($statsRes))) {
		$stats['n'] = (int) ($row['n'] ?? 0);
		$stats['plays'] = (int) ($row['plays'] ?? 0);
	}

	$ratingAvg = null;
	$ratingCount = 0;
	$rateRes = mysqli_query(
		$db,
		"SELECT COUNT(r.rating) AS c, SUM(r.rating * " . choosology_rating_weight_sql('r') . ") / SUM(" . choosology_rating_weight_sql('r') . ") AS a
		 FROM ratings r
		 INNER JOIN advs a ON a.id = r.adv
		 WHERE a.user='$escStored' AND r.who <> a.user AND $discovery"
	);
	if ($rateRes && ($row = mysqli_fetch_assoc($rateRes))) {
		$ratingCount = (int) ($row['c'] ?? 0);
		if ($ratingCount > 0 && $row['a'] !== null) {
			$ratingAvg = (float) $row['a'];
		}
	}

	$experiments = array();
	$listRes = mysqli_query(
		$db,
		"SELECT a.id, a.title, a.play_starts, a.rating
		 FROM advs a
		 WHERE a.user='$escStored' AND $discovery
		 ORDER BY COALESCE(a.published, a.edited) DESC, a.id DESC
		 LIMIT 20"
	);
	if ($listRes) {
		while ($row = mysqli_fetch_assoc($listRes)) {
			$title = choosology_plain_text($row['title'] ?? '');
			$experiments[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'title' => $title,
				'plays' => (int) ($row['play_starts'] ?? 0),
				'rating' => (string) ($row['rating'] ?? 'NA'),
			);
		}
	}

	$about = choosology_account_sanitize_about((string) ($user['about'] ?? ''));
	if ($about !== '' && !preg_match('/<(p|br|ul|ol|li|blockquote)\b/i', $about)) {
		$about = nl2br($about, false);
	}

	$degrees = 0;
	$degRes = mysqli_query($db, "SELECT COUNT(*) AS n FROM user_achievements WHERE uname='$escStored'");
	if ($degRes && ($row = mysqli_fetch_assoc($degRes))) {
		$degrees = (int) ($row['n'] ?? 0);
	}

	$joined = (string) ($user['joined'] ?? '');
	$joinedTs = ($joined !== '' && $joined !== '0000-00-00 00:00:00') ? strtotime($joined) : false;
	$joinedLabel = $joinedTs ? date('M j, Y', $joinedTs) : '';

	return array(
		'name' => $storedName,
		'id' => (int) ($user['id'] ?? 0),
		'staff' => (int) ($user['usertype'] ?? 0) >= 1,
		'degrees' => $degrees,
		'about_html' => $about,
		'pic_id' => (int) ($user['pic'] ?? 0),
		'joined' => $joinedLabel,
		'office_open' => (int) ($user['office_open'] ?? 0) === 1,
		'published_count' => $stats['n'],
		'play_starts' => $stats['plays'],
		'rating_avg' => $ratingAvg,
		'rating_count' => $ratingCount,
		'experiments' => $experiments,
	);
}

function choosology_author_stats_line(array $profile): string
{
	$n = (int) ($profile['published_count'] ?? 0);
	$plays = (int) ($profile['play_starts'] ?? 0);
	$line = t('browse.stats.line', array('published' => $n, 'plays' => $plays));
	$count = (int) ($profile['rating_count'] ?? 0);
	if ($count > 0 && isset($profile['rating_avg']) && $profile['rating_avg'] !== null) {
		$line .= t('browse.stats.rating', array(
			'average' => number_format((float) $profile['rating_avg'], 1),
			'count_label' => choosology_rating_count_label($count),
		));
	} else {
		$line .= t('browse.stats.no_ratings');
	}
	return $line;
}

/**
 * Badge number printed on the public profile badge, from the account's id.
 */
function choosology_author_badge_number(int $id): string
{
	return 'CL-' . str_pad((string) max(0, $id), 5, '0', STR_PAD_LEFT);
}

/**
 * Decorative barcode for the badge: bar and gap widths (1-3 px) taken from the
 * name, so each researcher's badge keeps the same pattern.
 *
 * @return list<int> alternating bar, gap, bar, gap... widths
 */
function choosology_author_barcode_widths(string $seed, int $bars = 34): array
{
	$hex = md5('choosology-badge:' . $seed) . md5('choosology-badge2:' . $seed);
	$widths = array();
	for ($i = 0; $i < $bars * 2; $i++) {
		$widths[] = (hexdec($hex[$i % 64]) % 3) + 1;
	}
	return $widths;
}

/**
 * The public profile badge, shared by Classic and Lite (styled per surface):
 * a band, the photo, name, badge number and date, four stat boxes and a barcode.
 * $belowHtml is ready markup shown under the card (the follow button).
 */
function choosology_author_badge_html(array $profile, string $picUrl, string $surface, string $belowHtml = ''): string
{
	$name = (string) ($profile['name'] ?? '');
	$safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
	$number = choosology_author_badge_number((int) ($profile['id'] ?? 0));
	$role = !empty($profile['staff']) ? th('browse.badge.staff') : th('browse.badge.researcher');
	$count = (int) ($profile['rating_count'] ?? 0);
	$avg = $profile['rating_avg'] ?? null;
	$rating = ($count > 0 && $avg !== null) ? number_format((float) $avg, 1) : '—';
	$ratingNote = ($count > 0 && $avg !== null) ? choosology_rating_count_label($count) : t('browse.badge.no_ratings');
	$stats = array(
		array(th('browse.badge.experiments'), (string) (int) ($profile['published_count'] ?? 0), ''),
		array(th('browse.badge.plays'), (string) (int) ($profile['play_starts'] ?? 0), ''),
		array(th('browse.badge.rating'), $rating, $ratingNote),
		array(th('browse.badge.degrees'), (string) (int) ($profile['degrees'] ?? 0), ''),
	);

	$bars = '';
	foreach (choosology_author_barcode_widths($name) as $i => $w) {
		$bars .= '<span class="' . ($i % 2 === 0 ? 'bar' : 'gap') . ' w' . $w . '"></span>';
	}

	$html = '<div class="author-badge author-badge--' . ($surface === 'lite' ? 'lite' : 'classic') . '">';
	if ($surface !== 'lite') {
		$html .= '<span class="author-badge-strap" aria-hidden="true"></span><span class="author-badge-clip" aria-hidden="true"></span>';
	}
	$html .= '<div class="author-badge-card">';
	$html .= '<span class="author-badge-slot" aria-hidden="true"></span>';
	$html .= '<div class="author-badge-band"><span class="author-badge-org">' . th('browse.badge.org') . '</span>'
		. '<span class="author-badge-role">' . $role . '</span></div>';
	$html .= '<div class="author-badge-photo">';
	if ($picUrl !== '') {
		/* A missing file falls back to the empty slot rather than a broken-image icon. */
		$html .= '<img src="' . htmlspecialchars($picUrl, ENT_QUOTES, 'UTF-8') . '" alt=""'
			. ' onerror="this.parentNode.className+=\' is-empty\';this.remove()">';
	}
	$html .= '<span class="author-badge-nophoto">' . th('browse.badge.no_photo') . '</span>';
	$html .= '</div>';
	$html .= '<h2 class="author-badge-name">' . $safeName . '</h2>';
	$html .= '<p class="author-badge-meta"><span>' . th('browse.badge.id', array('number' => $number)) . '</span>';
	if (($profile['joined'] ?? '') !== '') {
		$html .= '<span>' . th('browse.badge.since', array('date' => (string) $profile['joined'])) . '</span>';
	}
	$html .= '</p>';
	$html .= '<dl class="author-badge-stats">';
	foreach ($stats as $st) {
		$note = $st[2] !== '' ? '<small>' . htmlspecialchars($st[2], ENT_QUOTES, 'UTF-8') . '</small>' : '';
		$html .= '<div><dt>' . $st[0] . '</dt><dd>' . htmlspecialchars($st[1], ENT_QUOTES, 'UTF-8') . $note . '</dd></div>';
	}
	$html .= '</dl>';
	$html .= '<div class="author-badge-code" aria-hidden="true"><span class="author-badge-bars">' . $bars . '</span>'
		. '<span class="author-badge-codeno">' . $number . '</span></div>';
	$html .= '</div>' . $belowHtml . '</div>';
	return $html;
}

/**
 * Up to five home-slideshow cards. Each card opens that experiment in a new tab.
 */
function choosology_author_experiment_cards_html(array $profile, string $surface): string
{
	if (!function_exists('buildAdvFlag')) {
		require_once dirname(__DIR__) . '/buildadvflag.php';
	}
	if (!function_exists('choosology_classic_url') || !function_exists('choosology_lite_url')) {
		require_once __DIR__ . '/lite-helpers.php';
	}
	$experiments = $profile['experiments'] ?? array();
	if (!is_array($experiments) || $experiments === array()) {
		return '';
	}
	$viewer = (string) ($_SESSION['user'] ?? '');
	$imageRoot = function_exists('choosology_site_url') ? choosology_site_url('images/') : '/images/';
	$cards = '';
	$shown = 0;
	global $db;
	foreach (choosology_story_cards_by_id($db, array_column($experiments, 'id'), $viewer) as $card) {
		if ($shown >= 5) {
			break;
		}
		$id = (int) $card['aid'];
		$href = $surface === 'lite'
			? choosology_lite_url('view.php?id=' . $id)
			: choosology_classic_url('view/' . $id);
		$html = buildAdvFlag($card, $viewer, 0, false, $href);
		if (!is_string($html) || $html === '') {
			continue;
		}
		$html = str_replace('src="images/', 'src="' . $imageRoot, $html);
		$html = str_replace("src='images/", "src='" . $imageRoot, $html);
		$cards .= $html;
		$shown++;
	}
	if ($cards === '') {
		return '';
	}
	return '<div class="featuredslides author-experiments">' . $cards . '</div>';
}
