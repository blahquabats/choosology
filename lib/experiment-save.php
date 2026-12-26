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
const CHOOSOLOGY_SETTINGS_PARTIAL = array('title', 'description', 'tags', 'avail', 'content_labels', 'labels_stated', 'begin', 'choice_blind', 'digest_notify');

/**
 * A new experiment with its first, empty screen.
 *
 * @return array{ok:int, id?:int, error?:string}
 */
function choosology_experiment_create(mysqli $db, string $user, string $title): array
{
	/* Titles are plain text; styling comes from the experiment's title settings. */
	$title = trim($title);
	if ($title === '') {
		return array('ok' => 0, 'error' => t('editor.experiments.name_required'));
	}

	try {
		$newAdvId = choosology_db_transaction($db, static function () use ($db, $user, $title): int {
			choosology_db_must(
				$db,
				"INSERT INTO advs (user, created, edited, title, totalwordcount, avail) VALUES (?, NOW(), NOW(), ?, 0, 'none')",
				array($user, choosology_plain_store($title, 255))
			);
			$advid = choosology_db_insert_id();
			choosology_db_must(
				$db,
				"INSERT INTO advscreens (user, title, name, text, screenbgcolor, screenboxcolor, screenbordercolor, screenborderwidth,
					use_defaults, created, advused, xpos, ypos, deleted, wordcount)
				 VALUES (?, '', ?, '', '#ffffff', '#ccddff', '#9999cc', 2, 1, NOW(), ?, ?, ?, 0, 0)",
				array($user, choosology_plain_store($title, 60), (string) $advid, CHOOSOLOGY_START_SCREEN_X, CHOOSOLOGY_START_SCREEN_Y)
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
		$data += array('title' => choosology_plain_text($own['title']), 'description' => choosology_plain_text($own['description']), 'tags' => choosology_plain_text($own['tags']), 'begin' => $own['begin'], 'avail' => $own['avail']);
	}

	/* Title, notes and tags are plain text, kept as typed (choosology_plain_store()). */
	$title = trim((string) ($data['title'] ?? ''));
	if ($title === '') {
		return array('ok' => 0, 'error' => t('editor.settings.error_title'), 'field' => 'title');
	}
	$title = choosology_plain_store($title, 255);
	$description = choosology_plain_store((string) ($data['description'] ?? ''), 275);

	$tags = trim((string) ($data['tags'] ?? ''));
	$tagParts = array_values(array_filter(array_map('trim', explode(',', $tags)), static function ($x) {
		return $x !== '';
	}));
	$tagParts = array_slice($tagParts, 0, 10);
	$tagParts = array_map(static function ($x) {
		return choosology_plain_store($x, 50);
	}, $tagParts);
	$tags = implode(',', $tagParts); /* ten of 50: always fits */

	$avail = isset($data['avail']) ? trim((string) $data['avail']) : 'none';
	if (!in_array($avail, array('public', 'private', 'none', 'restricted'), true)) {
		$avail = 'none';
	}
	require_once __DIR__ . '/restricted-mark.php';
	require_once __DIR__ . '/takedown.php';
	$avail = choosology_restricted_mark_avail($avail, (int) $own['restricted_mark'] === 1);

	require_once __DIR__ . '/adventure-review-helpers.php';
	/* What the author says is in it. A form without the question (an older page) changes nothing. */
	require_once __DIR__ . '/content-labels.php';
	require_once __DIR__ . '/label-reports.php';
	$labels = choosology_labels_list(array_merge(choosology_labels_list($data['content_labels'] ?? $own['content_labels']), choosology_label_reports_upheld($db, $advid)));
	$stated = choosology_labels_stated($data['labels_stated'] ?? $own['labels_stated']);
	$answered = $labels !== choosology_labels_list($own['content_labels']) || $stated !== (string) $own['labels_stated'];
	/* A set of labels says more than the flags it replaced. */
	$contentFlagsCsv = choosology_adventure_review_flags_csv(
		$stated === '' ? (string) $own['content_flags'] : array_diff(choosology_adventure_review_normalize_flags((string) $own['content_flags']), CHOOSOLOGY_RETIRED_FLAGS)
	);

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

	$listingNow = ($avail === 'public' || $avail === 'restricted');
	$wasListing = ($oldAvail === 'public' || $oldAvail === 'restricted');
	/* Lists for readers rest on the answer. One field saved on its own (a new title) doesn't bring it up. */
	if ($listingNow && $stated === '' && (!$partial || !$wasListing || array_key_exists('labels_stated', $given))) {
		return array('ok' => 0, 'error' => t('editor.settings.error_labels'), 'field' => 'labels');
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
	if ($listingNow && !$wasListing) {
		$firstListing = ($oldPublished === null || $oldPublished === '' || $oldPublished === '0000-00-00 00:00:00');
	}

	/*
	 * Publish check: before an experiment goes from unlisted to listed, or its labels change
	 * while it is, tell its author about anything found that the labels don't already say.
	 * Nothing is saved until they choose "Publish anyway", which sends back the fingerprint of
	 * the warning they saw. A story never disappears for review without its author being told.
	 */
	require_once __DIR__ . '/publish-check.php';
	$checkFindings = $listingNow ? choosology_publish_check_for($db, $advid, $title, $description, $tags, (int) $begin) : array();
	$holdWhy = choosology_label_check_hold($checkFindings, $labels);
	/* Cleared by a moderator: only taking the explicit label off brings it back to them. */
	$lookAgain = in_array('unlabelled_explicit', $holdWhy, true) && in_array('explicit', choosology_labels_list($own['content_labels']), true);
	$newHold = $holdWhy && (int) $own['review_hold'] === 0 && ($lookAgain || !in_array((string) $own['review_status'], array('cleared', 'restricted'), true));
	if ($listingNow && (!$wasListing || $answered || $newHold)) {
		$toWarn = choosology_publish_check_to_warn($checkFindings, $labels, $stated);
		if (!choosology_publish_check_acknowledged($toWarn, (string) ($data['check_ack'] ?? ''))) {
			return array(
				'ok' => 0,
				'error' => t('editor.publish_check.status'),
				'check' => array(
					'fingerprint' => choosology_publish_check_fingerprint($toWarn),
					'findings' => choosology_publish_check_shown($toWarn),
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
		'content_labels' => implode(',', $labels),
		'labels_stated' => $stated,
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
		'UPDATE advs SET `' . implode('` = ?, `', array_keys($set)) . '` = ?, edited = NOW()' . ($firstListing ? ', published = NOW()' : '') . ($answered ? ", labels_at = NOW(), labels_by = ''" : '')
			. ' WHERE id = ? AND user = ?',
		array_merge(array_values($set), array($advid, $user))
	);
	if ($saved < 0) {
		return array('ok' => 0, 'error' => t('editor.settings.error_db'));
	}

	choosology_label_reports_saved($db, $advid, $labels, $user);

	$review = choosology_adventure_review_on_avail_change(
		$db,
		$advid,
		$user,
		$avail,
		$oldAvail,
		$contentFlagsCsv,
		$holdWhy || choosology_story_reports_holding($db, $advid) || choosology_takedown_holds($own),
		$lookAgain
	);
	if (empty($review['ok'])) {
		return array(
			'ok' => 0,
			'error' => $review['error'] ?? t('editor.settings.error_review'),
		);
	}

	/* What the check found goes along to Adventure Review (cleared when it's no longer listed). */
	choosology_publish_check_store($db, $advid, $checkFindings ?: null, $holdWhy);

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

	require_once __DIR__ . '/private-link.php';
	$link = $avail === 'private' ? choosology_private_link_url($db, (array) choosology_db_one($db, 'SELECT id, avail, share_key, review_hold, takedown_at FROM advs WHERE id = ?', array($advid))) : '';
	return array(
		'ok' => 1,
		'private_link' => $link,
		'review_status' => $review['review_status'] ?? null,
		'review_hold' => !empty($review['review_hold']) ? 1 : 0,
	);
}
