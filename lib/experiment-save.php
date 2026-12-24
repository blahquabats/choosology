<?php
declare(strict_types=1);

/**
 * Creating an experiment and saving its settings, for Classic (ajax/newadventure.php,
 * ajax/saveadvmeta.php) and Lite (lite/write.php, lite/story-settings.php).
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/choosology-core.php';

/** Settings a form may send on their own; the rest then stay as they are. */
const CHOOSOLOGY_SETTINGS_PARTIAL = array('title', 'description', 'tags', 'avail', 'content_flags', 'begin', 'choice_blind', 'digest_notify');

/**
 * A new experiment with its first, empty screen.
 *
 * @return array{ok:int, id?:int, error?:string}
 */
function choosology_experiment_create(mysqli $db, string $user, string $title): array
{
	/* Titles are plain text; styling comes from the experiment's title settings. */
	$title = trim(strip_tags($title));
	if ($title === '') {
		return array('ok' => 0, 'error' => t('editor.experiments.name_required'));
	}
	$title = choosology_text_clip($title, 255);

	try {
		$newAdvId = choosology_db_transaction($db, static function () use ($db, $user, $title): int {
			choosology_db_must(
				$db,
				"INSERT INTO advs (user, created, edited, title, totalwordcount, avail) VALUES (?, NOW(), NOW(), ?, 0, 'none')",
				array($user, $title)
			);
			$advid = choosology_db_insert_id();
			choosology_db_must(
				$db,
				"INSERT INTO advscreens (user, title, name, text, screenbgcolor, screenboxcolor, screenbordercolor, screenborderwidth,
					use_defaults, created, advused, xpos, ypos, deleted, wordcount)
				 VALUES (?, '', ?, '', '#ffffff', '#ccddff', '#9999cc', 2, 1, NOW(), ?, ?, ?, 0, 0)",
				array($user, choosology_text_clip($title, 60), (string) $advid, CHOOSOLOGY_START_SCREEN_X, CHOOSOLOGY_START_SCREEN_Y)
			);
			choosology_db_must($db, 'UPDATE advs SET `begin` = ? WHERE id = ?', array((string) choosology_db_insert_id(), $advid));
			return $advid;
		});

		require_once __DIR__ . '/clipboard-helpers.php';
		choosology_award_achievement($db, $user, 'lab_initiate');
		choosology_clipboard_set_checklist_flag($db, $user, 'create_experiment', 'completed', 1);
		return array('ok' => 1, 'id' => $newAdvId);
	} catch (Throwable $e) {
		error_log('[choosology] creating an experiment failed: ' . $e->getMessage());
		return array('ok' => 0, 'error' => t('editor.experiments.create_failed'));
	}
}

/**
 * Save an experiment's settings. $data: the fields of Experiment settings (vised/advsettings.php).
 * With $partial, only the ones given change (CHOOSOLOGY_SETTINGS_PARTIAL). When the publish
 * check has something to show, nothing is saved and the answer has "check".
 *
 * @param array<string,mixed> $data
 * @return array<string,mixed> ok, and error / field / check, or review_status / review_hold
 */
function choosology_experiment_settings_save(mysqli $db, string $user, int $advid, array $data, bool $partial = false): array
{
	$own = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ? AND user = ?', array($advid, $user));
	if ($own === null) {
		return array('ok' => 0, 'error' => t('editor.settings.not_found'));
	}
	$oldAvail = (string) ($own['avail'] ?? '');
	$oldPublished = $own['published'] ?? null;
	$given = $data;
	if ($partial) {
		/* The checks below look at these whether or not the form had them. */
		$data += array('title' => $own['title'], 'description' => $own['description'], 'tags' => $own['tags'], 'begin' => $own['begin'], 'avail' => $own['avail'],
			'content_flags' => $own['content_flags']);
	}

	/* Title, notes and tags are plain text (lib/html-sanitizer.php); older rows are cleaned when shown. */
	$title = isset($data['title']) ? trim(strip_tags((string) $data['title'])) : '';
	if ($title === '') {
		return array('ok' => 0, 'error' => t('editor.settings.error_title'), 'field' => 'title');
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

	require_once __DIR__ . '/adventure-review-helpers.php';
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
			return array('ok' => 0, 'error' => t('editor.settings.error_begin_invalid'), 'field' => 'begin');
		}
		$beginId = (int) $beginRaw;
		$chk = choosology_db_value($db, "SELECT id FROM advscreens WHERE id = ? AND advused = ? AND IFNULL(deleted,0) NOT IN (1, '1')", array($beginId, (string) $advid));
		if ($chk === null) {
			return array('ok' => 0, 'error' => t('editor.settings.error_begin_gone'), 'field' => 'begin');
		}
		$begin = (string) $beginId;
	}
	/* Readers of a shared experiment need somewhere to begin. */
	if ($beginRaw === '' && $avail !== 'none') {
		return array('ok' => 0, 'error' => t('editor.settings.error_begin'), 'field' => 'begin');
	}

	$picRaw = isset($data['pic']) ? trim((string) $data['pic']) : '';
	$pic = null;
	if ($picRaw !== '' && ctype_digit($picRaw)) {
		$pid = (int) $picRaw;
		if ($pid > 0) {
			$puser = choosology_db_value($db, 'SELECT user FROM pics WHERE id = ?', array($pid));
			if ($puser === null) {
				return array('ok' => 0, 'error' => t('editor.settings.error_icon_missing'));
			}
			if ($puser !== $user && $puser !== '&everyone') {
				return array('ok' => 0, 'error' => t('editor.settings.error_icon_not_yours'));
			}
			$pic = (string) $pid;
		}
	}

	$bgpic = isset($data['bgpic']) ? (int) $data['bgpic'] : 0;
	if ($bgpic > 0) {
		$puser = choosology_db_value($db, 'SELECT user FROM pics WHERE id = ?', array($bgpic));
		if ($puser === null) {
			return array('ok' => 0, 'error' => t('editor.settings.error_bg_missing'));
		}
		if ($puser !== $user && $puser !== '&everyone') {
			return array('ok' => 0, 'error' => t('editor.settings.error_bg_not_yours'));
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

	require_once __DIR__ . '/choice-blind.php';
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
	require_once __DIR__ . '/publish-check.php';
	$checkFindings = $listingNow ? choosology_publish_check_for($db, $advid, $title, $description, $tags) : array();
	if ($listingNow && !$wasListing) {
		$toWarn = choosology_publish_check_to_warn($checkFindings, $contentFlags);
		if (!choosology_publish_check_acknowledged($toWarn, $checkFindings, (string) ($data['check_ack'] ?? ''))) {
			return array(
				'ok' => 0,
				'error' => t('editor.publish_check.status'),
				'check' => array(
					'fingerprint' => choosology_publish_check_fingerprint($toWarn),
					'findings' => choosology_publish_check_trim($toWarn),
				),
			);
		}
	}

	/* Before the listing changes: its first run marks what is already published as announced. */
	require_once __DIR__ . '/follow-helpers.php';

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
	if ($partial) {
		$set = array_intersect_key($set, array_flip(array_intersect(CHOOSOLOGY_SETTINGS_PARTIAL, array_keys($given))));
		if (!$set) {
			return array('ok' => 0, 'error' => t('common.invalid_request'));
		}
	}
	$saved = choosology_db_exec(
		$db,
		'UPDATE advs SET `' . implode('` = ?, `', array_keys($set)) . '` = ?, edited = NOW()' . ($firstListing ? ', published = NOW()' : '')
			. ' WHERE id = ? AND user = ?',
		array_merge(array_values($set), array($advid, $user))
	);
	if ($saved < 0) {
		return array('ok' => 0, 'error' => t('editor.settings.error_db'));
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
		return array(
			'ok' => 0,
			'error' => $review['error'] ?? t('editor.settings.error_review'),
		);
	}

	/* What the check found goes along to Adventure Review (cleared when it's no longer listed). */
	choosology_publish_check_store($db, $advid, $checkFindings ?: null);

	/* The word count is kept with every save (binder thickness in My Experiments, Results). */
	require_once __DIR__ . '/story-metrics.php';
	choosology_story_words_update($db, (int) $advid);

	/* Measure length and shape when the story is published, and on every settings
	   save while it is listed (edits to a listed story are live until working
	   copies exist; then only publishing will measure). */
	if ($avail === 'public' || $avail === 'restricted') {
		choosology_story_metrics_update($db, (int) $advid);
	}

	if ($avail === 'public' || $avail === 'restricted') {
		require_once __DIR__ . '/clipboard-helpers.php';
		choosology_award_achievement($db, $user, 'field_release');
		choosology_clipboard_set_checklist_flag($db, $user, 'publish_experiment', 'completed', 1);
	}

	/* Tell the author's followers, once, when readers can first find it (not while it's held for review). */
	if ($listingNow) {
		choosology_follow_notify_published($db, $advid);
	}

	return array(
		'ok' => 1,
		'review_status' => $review['review_status'] ?? null,
		'review_hold' => !empty($review['review_hold']) ? 1 : 0,
	);
}
