<?php
/**
 * Update experiment-level fields (advs) for the owner. JSON body to avoid connect.php mutating POST strings.
 */
ob_start();
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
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

$own = choosology_db_one($db, 'SELECT avail, published, textstyle, linkstyle FROM advs WHERE id = ? AND user = ?', array($advid, $user));
if ($own === null) {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.not_found')), $jsonFlags);
	exit;
}
$oldAvail = (string) ($own['avail'] ?? '');
$oldPublished = $own['published'] ?? null;

/* Title, notes and tags are plain text (lib/html-sanitizer.php); older rows are cleaned when shown. */
$title = isset($data['title']) ? trim(strip_tags((string) $data['title'])) : '';
if ($title === '') {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_title'), 'field' => 'title'), $jsonFlags);
	exit;
}
$title = choosology_text_clip($title, 255);

$description = isset($data['description']) ? trim(strip_tags((string) $data['description'])) : '';
$description = choosology_text_clip($description, 275);

$tags = isset($data['tags']) ? trim(strip_tags((string) $data['tags'])) : '';
$tagParts = array_values(array_filter(array_map('trim', explode(',', $tags)), static function ($x) {
	return $x !== '';
}));
$tagParts = array_slice($tagParts, 0, 10);
$tagParts = array_map(static function ($x) {
	return choosology_text_clip($x, 50);
}, $tagParts);
$tags = implode(',', $tagParts); /* ten of 50: always fits */

$avail = isset($data['avail']) ? trim((string) $data['avail']) : 'none';
if (!in_array($avail, array('public', 'private', 'none', 'restricted'), true)) {
	$avail = 'none';
}

require_once __DIR__ . '/../lib/adventure-review-helpers.php';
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

$beginRaw = isset($data['begin']) ? trim((string) $data['begin']) : '';
$begin = null;
if ($beginRaw !== '') {
	if (!ctype_digit($beginRaw)) {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_begin_invalid'), 'field' => 'begin'), $jsonFlags);
		exit;
	}
	$beginId = (int) $beginRaw;
	$chk = choosology_db_value($db, "SELECT id FROM advscreens WHERE id = ? AND advused = ? AND IFNULL(deleted,0) NOT IN (1, '1')", array($beginId, (string) $advid));
	if ($chk === null) {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_begin_gone'), 'field' => 'begin'), $jsonFlags);
		exit;
	}
	$begin = (string) $beginId;
}
/* Readers of a shared experiment need somewhere to begin. */
if ($beginRaw === '' && $avail !== 'none') {
	echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_begin'), 'field' => 'begin'), $jsonFlags);
	exit;
}

$picRaw = isset($data['pic']) ? trim((string) $data['pic']) : '';
$pic = null;
if ($picRaw !== '' && ctype_digit($picRaw)) {
	$pid = (int) $picRaw;
	if ($pid > 0) {
		$puser = choosology_db_value($db, 'SELECT user FROM pics WHERE id = ?', array($pid));
		if ($puser === null) {
			echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_icon_missing')), $jsonFlags);
			exit;
		}
		if ($puser !== $user && $puser !== '&everyone') {
			echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_icon_not_yours')), $jsonFlags);
			exit;
		}
		$pic = (string) $pid;
	}
}

$bgpic = isset($data['bgpic']) ? (int) $data['bgpic'] : 0;
if ($bgpic > 0) {
	$puser = choosology_db_value($db, 'SELECT user FROM pics WHERE id = ?', array($bgpic));
	if ($puser === null) {
		echo json_encode(array('ok' => 0, 'error' => t('editor.settings.error_bg_missing')), $jsonFlags);
		exit;
	}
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

$linkcolor = choosology_css_color_safe(isset($data['linkcolor']) ? (string) $data['linkcolor'] : '', '');
if ($linkcolor !== '' && strlen($linkcolor) > 10) {
	$linkcolor = substr($linkcolor, 0, 10);
}

$fontKey = isset($data['font']) ? choosology_font_normalize_key((string) $data['font']) : '';
if ($fontKey === '') {
	$fontKey = 'trebuchet';
}
$fontLabel = choosology_font_label_for_key($fontKey);

$textstyle = choosology_css_sanitize(choosology_style_set_font_family(htmlspecialchars_decode((string) $own['textstyle']), $fontKey));
$linkstyle = choosology_css_sanitize(choosology_style_set_font_family(htmlspecialchars_decode((string) $own['linkstyle']), $fontKey));

require_once __DIR__ . '/../lib/choice-blind.php';
/* Missing from an older form: keep the blind on. */
$choiceBlind = array_key_exists('choice_blind', $data) ? (empty($data['choice_blind']) ? 0 : 1) : 1;

$digestNotify = isset($data['digest_notify']) ? strtolower(trim((string) $data['digest_notify'])) : 'off';
if (!in_array($digestNotify, array('off', 'daily', 'weekly'), true)) {
	$digestNotify = 'off';
}

$firstListing = false;
$listingNow = ($avail === 'public' || $avail === 'restricted');
$wasListing = ($oldAvail === 'public' || $oldAvail === 'restricted');
if ($listingNow && !$wasListing) {
	$firstListing = ($oldPublished === null || $oldPublished === '' || $oldPublished === '0000-00-00 00:00:00');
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

$set = array(
	'title' => $title,
	'description' => $description,
	'tags' => $tags,
	'avail' => $avail,
	'content_flags' => $contentFlagsCsv,
	'begin' => $begin,
	'pic' => $pic,
	'bgpic' => $bgpic,
	'bg' => $bg,
	'box' => $box,
	'border' => $border,
	'borderwidth' => $borderwidth,
	'textcolor' => $textcolor === '' ? null : $textcolor,
	'linkcolor' => $linkcolor === '' ? null : $linkcolor,
	'font' => $fontLabel,
	'textstyle' => $textstyle,
	'linkstyle' => $linkstyle,
	'digest_notify' => $digestNotify,
	'choice_blind' => $choiceBlind,
);
$saved = choosology_db_exec(
	$db,
	'UPDATE advs SET `' . implode('` = ?, `', array_keys($set)) . '` = ?, edited = NOW()' . ($firstListing ? ', published = NOW()' : '')
		. ' WHERE id = ? AND user = ?',
	array_merge(array_values($set), array($advid, $user))
);
if ($saved < 0) {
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
