<?php
/**
 * Update experiment-level fields (advs) for the owner. JSON body to avoid connect.php mutating POST strings.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

if (empty($_SESSION['user'])) {
	echo json_encode(array('ok' => 0, 'error' => t('common.not_signed_in')), $jsonFlags);
	exit;
}

$user = (string) $_SESSION['user'];
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
	echo json_encode(array('ok' => 0, 'error' => t('common.invalid_json')), $jsonFlags);
	exit;
}

$advid = isset($data['advid']) ? (int) $data['advid'] : 0;
if ($advid < 1) {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_id')), $jsonFlags);
	exit;
}

$escUser = mysqli_real_escape_string($db, $user);
$escAdvid = mysqli_real_escape_string($db, (string) $advid);
$own = runquery_assoc("SELECT id, avail, published FROM advs WHERE id = '$escAdvid' AND user = '$escUser' LIMIT 1");
if (!is_array($own) || count($own) === 0) {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.not_found')), $jsonFlags);
	exit;
}
$oldAvail = (string) ($own[0]['avail'] ?? '');
$oldPublished = $own[0]['published'] ?? null;

/* Title, notes and tags are plain text (lib/html-sanitizer.php); older rows are cleaned when shown. */
$title = isset($data['title']) ? trim(strip_tags((string) $data['title'])) : '';
if ($title === '') {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_title'), 'field' => 'title'), $jsonFlags);
	exit;
}
if (strlen($title) > 255) {
	$title = substr($title, 0, 255);
}

$description = isset($data['description']) ? trim(strip_tags((string) $data['description'])) : '';
if (strlen($description) > 275) {
	$description = substr($description, 0, 275);
}

$tags = isset($data['tags']) ? trim(strip_tags((string) $data['tags'])) : '';
$tagParts = array_values(array_filter(array_map('trim', explode(',', $tags)), static function ($x) {
	return $x !== '';
}));
$tagParts = array_slice($tagParts, 0, 10);
$tagParts = array_map(static function ($x) {
	return substr($x, 0, 50);
}, $tagParts);
$tags = implode(',', $tagParts);
if (strlen($tags) > 1024) {
	$tags = substr($tags, 0, 1024);
}

$avail = isset($data['avail']) ? trim((string) $data['avail']) : 'none';
if (!in_array($avail, array('public', 'private', 'none', 'restricted'), true)) {
	$avail = 'none';
}

require_once __DIR__ . '/../lib/adventure-review-helpers.php';
choosology_adventure_review_ensure_schema($db);
$contentFlags = array();
if (!empty($data['content_flag_mature'])) {
	$contentFlags[] = 'mature';
}
if (!empty($data['content_flag_sensitive'])) {
	$contentFlags[] = 'sensitive';
}
if (isset($data['content_flags'])) {
	$contentFlags = array_merge(
		$contentFlags,
		choosology_adventure_review_normalize_flags($data['content_flags'])
	);
}
$contentFlagsCsv = choosology_adventure_review_flags_csv($contentFlags);
$contentFlagsEsc = mysqli_real_escape_string($db, $contentFlagsCsv);

$beginRaw = isset($data['begin']) ? trim((string) $data['begin']) : '';
$beginSql = 'NULL';
if ($beginRaw !== '') {
	if (!ctype_digit($beginRaw)) {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_begin_invalid'), 'field' => 'begin'), $jsonFlags);
		exit;
	}
	$beginId = (int) $beginRaw;
	$escAdvid = mysqli_real_escape_string($db, (string) $advid);
	$chk = runquery_assoc(
		"SELECT id FROM advscreens WHERE id = '$beginId' AND advused = '$escAdvid' AND IFNULL(deleted,0) NOT IN (1, '1') LIMIT 1"
	);
	if (!is_array($chk) || count($chk) === 0) {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_begin_gone'), 'field' => 'begin'), $jsonFlags);
		exit;
	}
	$beginSql = "'" . $beginId . "'";
}
/* Readers of a shared experiment need somewhere to begin. */
if ($beginRaw === '' && $avail !== 'none') {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_begin'), 'field' => 'begin'), $jsonFlags);
	exit;
}

$picRaw = isset($data['pic']) ? trim((string) $data['pic']) : '';
$picSql = 'NULL';
if ($picRaw !== '' && ctype_digit($picRaw)) {
	$pid = (int) $picRaw;
	if ($pid > 0) {
		$prow = runquery_assoc("SELECT id, user FROM pics WHERE id = '$pid' LIMIT 1");
		if (!is_array($prow) || count($prow) === 0) {
			echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_icon_missing')), $jsonFlags);
			exit;
		}
		$puser = (string) ($prow[0]['user'] ?? '');
		if ($puser !== $user && $puser !== '&everyone') {
			echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_icon_not_yours')), $jsonFlags);
			exit;
		}
		$picSql = "'" . mysqli_real_escape_string($db, (string) $pid) . "'";
	}
}

$bgpic = isset($data['bgpic']) ? (int) $data['bgpic'] : 0;
if ($bgpic > 0) {
	$prow = runquery_assoc("SELECT id, user FROM pics WHERE id = '$bgpic' LIMIT 1");
	if (!is_array($prow) || count($prow) === 0) {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_bg_missing')), $jsonFlags);
		exit;
	}
	$puser = (string) ($prow[0]['user'] ?? '');
	if ($puser !== $user && $puser !== '&everyone') {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_bg_not_yours')), $jsonFlags);
		exit;
	}
}

$bg = choosology_css_color_safe(isset($data['bg']) ? (string) $data['bg'] : '', '#ffffff');
if (strlen($bg) > 20) {
	$bg = substr($bg, 0, 20);
}
$box = choosology_css_color_safe(isset($data['box']) ? (string) $data['box'] : '', '#ccddff');
if (strlen($box) > 20) {
	$box = substr($box, 0, 20);
}
$border = choosology_css_color_safe(isset($data['border']) ? (string) $data['border'] : '', '#9999cc');
if (strlen($border) > 10) {
	$border = substr($border, 0, 10);
}

$borderwidth = isset($data['borderwidth']) ? (int) $data['borderwidth'] : 2;
if ($borderwidth < 0) {
	$borderwidth = 0;
}
if ($borderwidth > 20) {
	$borderwidth = 20;
}

$textcolor = choosology_css_color_safe(isset($data['textcolor']) ? (string) $data['textcolor'] : '', '');
if ($textcolor !== '' && strlen($textcolor) > 10) {
	$textcolor = substr($textcolor, 0, 10);
}
$textcolorSql = ($textcolor === '') ? 'NULL' : "'" . mysqli_real_escape_string($db, $textcolor) . "'";

$linkcolor = choosology_css_color_safe(isset($data['linkcolor']) ? (string) $data['linkcolor'] : '', '');
if ($linkcolor !== '' && strlen($linkcolor) > 10) {
	$linkcolor = substr($linkcolor, 0, 10);
}
$linkcolorSql = ($linkcolor === '') ? 'NULL' : "'" . mysqli_real_escape_string($db, $linkcolor) . "'";

$fontKey = isset($data['font']) ? choosology_font_normalize_key((string) $data['font']) : '';
if ($fontKey === '') {
	$fontKey = 'trebuchet';
}
$fontLabel = choosology_font_label_for_key($fontKey);
$fontEsc = mysqli_real_escape_string($db, $fontLabel);

$styleRow = runquery_assoc("SELECT textstyle, linkstyle FROM advs WHERE id = '$escAdvid' AND user = '$escUser' LIMIT 1");
$textstyleRaw = is_array($styleRow) && isset($styleRow[0]['textstyle']) ? (string) $styleRow[0]['textstyle'] : '';
$linkstyleRaw = is_array($styleRow) && isset($styleRow[0]['linkstyle']) ? (string) $styleRow[0]['linkstyle'] : '';
$textstyleMerged = choosology_css_sanitize(choosology_style_set_font_family(htmlspecialchars_decode($textstyleRaw), $fontKey));
$linkstyleMerged = choosology_css_sanitize(choosology_style_set_font_family(htmlspecialchars_decode($linkstyleRaw), $fontKey));
$textstyleEsc = mysqli_real_escape_string($db, $textstyleMerged);
$linkstyleEsc = mysqli_real_escape_string($db, $linkstyleMerged);

require_once __DIR__ . '/../lib/choice-blind.php';
choosology_choice_blind_ensure_schema($db);
/* Missing from an older form: keep the blind on. */
$choiceBlind = array_key_exists('choice_blind', $data) ? (empty($data['choice_blind']) ? 0 : 1) : 1;

$digestNotify = isset($data['digest_notify']) ? strtolower(trim((string) $data['digest_notify'])) : 'off';
if (!in_array($digestNotify, array('off', 'daily', 'weekly'), true)) {
	$digestNotify = 'off';
}
if (function_exists('choosology_ensure_digest_columns')) {
	choosology_ensure_digest_columns();
}
$digestEsc = mysqli_real_escape_string($db, $digestNotify);

$tEsc = mysqli_real_escape_string($db, $title);
$dEsc = mysqli_real_escape_string($db, $description);
$tagsEsc = mysqli_real_escape_string($db, $tags);
$availEsc = mysqli_real_escape_string($db, $avail);
$bgEsc = mysqli_real_escape_string($db, $bg);
$boxEsc = mysqli_real_escape_string($db, $box);
$borderEsc = mysqli_real_escape_string($db, $border);

$publishedSet = '';
$listingNow = ($avail === 'public' || $avail === 'restricted');
$wasListing = ($oldAvail === 'public' || $oldAvail === 'restricted');
if ($listingNow && !$wasListing) {
	$pubEmpty = ($oldPublished === null || $oldPublished === '' || $oldPublished === '0000-00-00 00:00:00');
	if ($pubEmpty) {
		$publishedSet = ", published = NOW()";
	}
}

/*
 * Publish check: before an experiment goes from unlisted to listed, warn its author
 * about anything found. Nothing is saved until they choose "Publish anyway", which
 * sends back the fingerprint of the warning they saw.
 */
require_once __DIR__ . '/../lib/publish-check.php';
$checkFindings = $listingNow ? choosology_publish_check_for($db, $advid, $title, $description, $tags) : array();
if ($listingNow && !$wasListing) {
	$toWarn = choosology_publish_check_to_warn($checkFindings, $contentFlags);
	if (!choosology_publish_check_acknowledged($toWarn, $checkFindings, (string) ($data['check_ack'] ?? ''))) {
		echo json_encode(array(
			'ok' => 0,
			'error' => t('editor.publish_check.status'),
			'check' => array(
				'fingerprint' => choosology_publish_check_fingerprint($toWarn),
				'findings' => choosology_publish_check_trim($toWarn),
			),
		), $jsonFlags);
		exit;
	}
}

/* Before the listing changes: its first run marks what is already published as announced. */
require_once __DIR__ . '/../lib/follow-helpers.php';
choosology_follow_ensure_schema($db);

$q = "UPDATE advs SET
	title = '$tEsc',
	description = '$dEsc',
	tags = '$tagsEsc',
	avail = '$availEsc',
	content_flags = '$contentFlagsEsc',
	`begin` = $beginSql,
	pic = $picSql,
	bgpic = '$bgpic',
	bg = '$bgEsc',
	box = '$boxEsc',
	border = '$borderEsc',
	borderwidth = '$borderwidth',
	textcolor = $textcolorSql,
	linkcolor = $linkcolorSql,
	font = '$fontEsc',
	textstyle = '$textstyleEsc',
	linkstyle = '$linkstyleEsc',
	digest_notify = '$digestEsc',
	choice_blind = '$choiceBlind',
	edited = NOW()
	$publishedSet
	WHERE id = '$escAdvid' AND user = '$escUser' LIMIT 1";

if (!runquery($q)) {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_db')), $jsonFlags);
	exit;
}

$review = choosology_adventure_review_on_avail_change(
	$db,
	$advid,
	$user,
	$avail,
	$oldAvail,
	$contentFlagsCsv
);
if (empty($review['ok'])) {
	echo json_encode(array(
		'ok' => 0,
		'error' => $review['error'] ?? t('editor.settings.error_review'),
	), $jsonFlags);
	exit;
}

/* What the check found goes along to Adventure Review (cleared when it's no longer listed). */
choosology_publish_check_store($db, $advid, $checkFindings ?: null);

/* The word count is kept with every save (binder thickness in My Experiments, Results). */
require_once __DIR__ . '/../lib/story-metrics.php';
choosology_story_words_update($db, (int) $advid);

/* Measure length and shape when the story is published, and on every settings
   save while it is listed (edits to a listed story are live until working
   copies exist; then only publishing will measure). */
if ($avail === 'public' || $avail === 'restricted') {
	choosology_story_metrics_update($db, (int) $advid);
}

if ($avail === 'public' || $avail === 'restricted') {
	require_once __DIR__ . '/../lib/clipboard-helpers.php';
	choosology_award_achievement($db, $user, 'field_release');
	choosology_clipboard_set_checklist_flag($db, $user, 'publish_experiment', 'completed', 1);
}

/* Tell the author's followers, once, when readers can first find it (not while it's held for review). */
if ($listingNow) {
	choosology_follow_notify_published($db, $advid);
}

echo json_encode(array(
	'ok' => 1,
	'review_status' => $review['review_status'] ?? null,
	'review_hold' => !empty($review['review_hold']) ? 1 : 0,
), $jsonFlags);
exit;
