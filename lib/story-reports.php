<?php
declare(strict_types=1);

/**
 * Members reporting a story that breaks the Terms (what a story is merely about is for its content
 * labels, lib/content-labels.php). A report goes to the admins and never to the author, who isn't
 * told there was one. It changes nothing by itself: one malicious report must not hide a story.
 *
 * A private story can be reported by someone who was given its link. The report is what lets admins
 * read it (choosology_story_report_readable_sql()); any other private story stays closed to review.
 *
 * Admins see reports first in Adventure Review and in storyreview.php, with who sent them. They
 * close them, or hide the story while they decide, which puts it in the review queue: accepting it
 * there closes the reports, unpublishing it (lib/takedown.php) or rejecting it, which deletes it,
 * ends them too.
 *
 * story_reports.status: open; held (the story is hidden for now); closed (nothing wrong);
 * unpublished (taken down for it); removed (deleted for it); gone (its author deleted it first). The rows outlive the story, with
 * its title and author, so there is a record of what was reported.
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/adventure-review-helpers.php';

/** Reports one member can send in a day. */
const CHOOSOLOGY_STORY_REPORT_DAILY = 10;

/** SQL: a report somebody still has to deal with. */
const CHOOSOLOGY_STORY_REPORT_WAITING = "status IN ('open', 'held')";

/** SQL: stories a review can open: the listed ones, and a private one that was reported or is waiting. */
function choosology_story_report_readable_sql(string $alias = 'a'): string
{
	return "($alias.avail IN ('public', 'restricted') OR ($alias.avail = 'private' AND ($alias.review_status = 'pending'
		OR EXISTS (SELECT 1 FROM story_reports readable WHERE readable.adv = $alias.id AND readable." . CHOOSOLOGY_STORY_REPORT_WAITING . '))))';
}

/** Whether this member can report this story: one they can read, listed or by its private link, not their own, once at a time. */
function choosology_story_report_allowed(mysqli $db, array $adv, string $viewer): bool
{
	return $viewer !== '' && $viewer !== (string) $adv['user'] && (in_array((string) $adv['avail'], array('public', 'restricted'), true) || choosology_private_link_given($adv)) && choosology_adventure_can_view($adv, $viewer)
		&& choosology_db_value($db, 'SELECT id FROM story_reports WHERE adv = ? AND reader = ? AND ' . CHOOSOLOGY_STORY_REPORT_WAITING, array((int) $adv['id'], $viewer)) === null;
}

/** @return array{ok:int,error?:string,said?:string} */
function choosology_story_report_send(mysqli $db, string $reader, int $advid, string $note, int $screen = 0): array
{
	$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($advid));
	if ($adv === null || !choosology_story_report_allowed($db, $adv, $reader)) {
		return array('ok' => 0, 'error' => t('common.invalid_request'));
	}
	if ((int) choosology_db_value($db, 'SELECT COUNT(*) FROM story_reports WHERE reader = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)', array($reader)) >= CHOOSOLOGY_STORY_REPORT_DAILY) {
		return array('ok' => 0, 'error' => t('labels.report.error_limit'));
	}
	if ($screen > 0 && choosology_db_value($db, 'SELECT id FROM advscreens WHERE id = ? AND advused = ?', array($screen, (string) $advid)) === null) {
		$screen = 0;
	}
	$first = choosology_db_value($db, 'SELECT id FROM story_reports WHERE adv = ? AND ' . CHOOSOLOGY_STORY_REPORT_WAITING, array($advid)) === null;
	$note = choosology_text_clip(trim($note), 500);
	$title = choosology_plain_text($adv['title']);
	choosology_db_must($db, "INSERT INTO story_reports (adv, title, author, reader, screen, note, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'open', NOW())",
		array($advid, choosology_text_clip($title, 200), (string) $adv['user'], $reader, $screen > 0 ? $screen : null, $note));
	if ($first) {
		choosology_story_report_tell_admins($db, $advid, $title, (string) $adv['user'], $reader, $note);
	}
	return array('ok' => 1, 'said' => t('labels.report.thanks'));
}

/** One CLIC message for a story's first report; the rest are read beside the story. */
function choosology_story_report_tell_admins(mysqli $db, int $advid, string $title, string $author, string $reader, string $note): void
{
	require_once dirname(__DIR__) . '/messagesfunc.php';
	$title = $title !== '' ? $title : t('messages.system.untitled');
	$body = '<p>' . th('messages.system.story_report_body', array('name' => $reader, 'title' => $title, 'author' => $author)) . '</p>'
		. ($note !== '' ? '<p>' . th('messages.system.report_note', array('note' => $note)) . '</p>' : '')
		. '<p><a href="' . htmlspecialchars(choosology_site_url('storyreview.php?id=' . $advid), ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . th('messages.system.story_report_open') . '</a></p>';
	foreach (choosology_admin_usernames() as $admin) {
		if (strcasecmp($admin, $reader) !== 0) {
			choosology_send_message($admin, $reader, t('messages.system.story_report_subject', array('title' => $title)), $body, 'report');
		}
	}
}

/**
 * Reports waiting for an admin, oldest first: all of them, or one story's.
 *
 * @return list<array{adv:int,title:string,author:string,reader:string,screen:int,note:string,held:bool,at:string}>
 */
function choosology_story_reports_waiting(mysqli $db, int $advid = 0): array
{
	return array_map(static fn(array $r): array => array(
		'adv' => (int) $r['adv'], 'title' => (string) $r['title'], 'author' => (string) $r['author'], 'reader' => (string) $r['reader'],
		'screen' => (int) $r['screen'], 'note' => (string) $r['note'], 'held' => $r['status'] === 'held', 'at' => substr((string) $r['created_at'], 0, 16),
	), choosology_db_all($db, 'SELECT adv, title, author, reader, screen, note, status, created_at FROM story_reports
		WHERE ' . CHOOSOLOGY_STORY_REPORT_WAITING . ($advid > 0 ? ' AND adv = ?' : '') . ' ORDER BY id', $advid > 0 ? array($advid) : array()));
}

/** Whether an admin is keeping this story hidden over a report; saving its settings must not undo that. */
function choosology_story_reports_holding(mysqli $db, int $advid): bool
{
	return choosology_db_value($db, "SELECT id FROM story_reports WHERE adv = ? AND status = 'held'", array($advid)) !== null;
}

/**
 * An admin's answer: 'close' (nothing wrong) or 'hold' (hide it while they decide).
 *
 * @return array{ok:bool,error?:string}
 */
function choosology_story_report_settle(mysqli $db, string $admin, int $advid, string $answer): array
{
	$waiting = choosology_story_reports_waiting($db, $advid);
	if (!$waiting || !in_array($answer, array('close', 'hold'), true)) {
		return array('ok' => false, 'error' => 'Nobody is waiting on that report.');
	}
	if ($answer === 'hold') {
		choosology_db_must($db, "UPDATE story_reports SET status = 'held' WHERE adv = ? AND status = 'open'", array($advid));
		choosology_db_must($db, "UPDATE advs SET review_status = 'pending', review_hold = 1 WHERE id = ? AND avail IN ('public', 'restricted', 'private')", array($advid));
		return array('ok' => true);
	}
	if (in_array(true, array_column($waiting, 'held'), true)) {
		return array('ok' => false, 'error' => 'It is hidden: accept, unpublish or delete the story to finish.');
	}
	choosology_story_reports_finish($db, $advid, 'closed', $admin);
	return array('ok' => true);
}

/** Every waiting report on a story gets the same ending: 'closed', 'unpublished', 'removed' or 'gone'. */
function choosology_story_reports_finish(mysqli $db, int $advid, string $status, string $by): void
{
	choosology_db_must($db, 'UPDATE story_reports SET status = ?, decided_at = NOW(), decided_by = ? WHERE adv = ? AND ' . CHOOSOLOGY_STORY_REPORT_WAITING, array($status, $by, $advid));
}

/** A member has left: what they reported stays, without their name. */
function choosology_story_reports_remove_account(mysqli $db, string $name): void
{
	choosology_db_must($db, "UPDATE story_reports SET reader = '[deleted user]' WHERE reader = ?", array($name));
	choosology_db_must($db, "UPDATE story_reports SET status = 'gone', decided_at = NOW() WHERE author = ? AND " . CHOOSOLOGY_STORY_REPORT_WAITING, array($name));
}

/** The option under the labels a reader can suggest: opens to "Are you sure?" and the button. No script needed. */
function choosology_story_report_html(int $advid, string $surface, int $screen): string
{
	$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	$lite = $surface === 'lite';
	return '<div class="labels-report"><details><summary>' . th('labels.report.open') . '</summary>'
		. '<form method="post" action="' . $h($lite ? choosology_lite_url('suggest-label.php?id=' . $advid) : choosology_site_url('ajax/labels.php')) . '">'
		. '<input type="hidden" name="op" value="report"><input type="hidden" name="id" value="' . $advid . '"><input type="hidden" name="screen" value="' . $screen . '">'
		. '<p>' . th('labels.report.sure') . '</p>'
		. '<label>' . th('labels.report.note') . ' <textarea name="note" rows="3" maxlength="500"></textarea></label>'
		. '<p class="labels-suggest-actions"><button type="submit" class="' . ($lite ? 'lite-btn' : 'labels-btn') . '">' . th('labels.report.send') . '</button> <span role="status"></span></p></form></details>'
		. '<p><a href="' . $h($lite ? choosology_lite_url('terms.php') : choosology_site_url('index.php') . '#/terms') . '" target="_blank" rel="noopener">' . th('labels.report.terms') . '</a></p></div>';
}
