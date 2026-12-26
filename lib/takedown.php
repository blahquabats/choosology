<?php
declare(strict_types=1);

/**
 * Unpublishing somebody's story instead of deleting it (Adventure Review, "Unpublish"). It goes back
 * to its author as an unpublished one, whole, with the administrator's note in a CLIC message and in
 * its settings. advs.takedown_at and takedown_note stay until an administrator accepts it again:
 * while they do, publishing it, or making it Private with a link to share, holds it in the review
 * queue, where nobody can read it.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/choosology-core.php';

/**
 * Any listed story, waiting for review or not, and a private one that was reported.
 *
 * @return array{ok:bool,error?:string,action?:string,id?:int}
 */
function choosology_takedown(mysqli $db, string $admin, int $advid, string $note): array
{
	$note = choosology_text_clip(trim($note), 500);
	if ($note === '') {
		return array('ok' => false, 'error' => 'Unpublishing needs a note to the author.');
	}
	require_once __DIR__ . '/story-reports.php';
	$adv = choosology_db_one($db, 'SELECT id, user, title FROM advs a WHERE id = ? AND ' . choosology_story_report_readable_sql('a'), array($advid));
	if ($adv === null) {
		return array('ok' => false, 'error' => 'That experiment isn’t published.');
	}
	choosology_db_must(
		$db,
		"UPDATE advs SET avail = 'none', review_status = 'none', review_hold = 0, rereview_at = NULL, publish_check = NULL, takedown_at = NOW(), takedown_note = ? WHERE id = ?",
		array($note, $advid)
	);
	/* It answers whoever reported the story. */
	choosology_story_reports_finish($db, $advid, 'unpublished', $admin);
	choosology_takedown_tell_author('unpublished', $adv, $admin, $note);
	return array('ok' => true, 'action' => 'unpublish', 'id' => $advid);
}

/**
 * From the administrator who decided it, so that its author can answer.
 *
 * @param string $what 'unpublished', 'republished' or, for a Private one, 'relinked'
 * @param array<string,mixed> $adv id, user and title
 */
function choosology_takedown_tell_author(string $what, array $adv, string $admin, string $note = ''): void
{
	if ((string) $adv['user'] === $admin) {
		return;
	}
	require_once dirname(__DIR__) . '/messagesfunc.php';
	$title = array('title' => choosology_message_story_title($adv['title']));
	$body = $what === 'unpublished'
		? '<p>' . th('messages.system.unpublished_body', $title) . '</p><p>'
			. th('messages.system.unpublished_note', array(), array('note' => nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8'), false))) . '</p><p>'
			. th('messages.system.unpublished_next') . '</p>'
		: '<p>' . th($what === 'relinked' ? 'messages.system.relinked_body' : 'messages.system.republished_body', $title) . '</p>';
	choosology_send_message(
		(string) $adv['user'],
		$admin,
		t(array('unpublished' => 'messages.system.unpublished_subject', 'republished' => 'messages.system.republished_subject', 'relinked' => 'messages.system.relinked_subject')[$what]),
		$body . '<p><a href="#/edit/' . (int) $adv['id'] . '">' . th('messages.system.open_experiment') . '</a></p>',
		'system'
	);
}

/** Pure: whether publishing this story, or sharing it by its link, holds it for review. @param array<string,mixed> $adv an advs row */
function choosology_takedown_holds(array $adv): bool
{
	return $adv['takedown_at'] !== null;
}

/** What such a story's settings say about it. '' for any other. @param array<string,mixed> $adv an advs row */
function choosology_takedown_note_html(array $adv, string $surface): string
{
	if (!choosology_takedown_holds($adv)) {
		return '';
	}
	$class = $surface === 'lite' ? 'write-small' : 'labpanel-note';
	$note = nl2br(htmlspecialchars((string) $adv['takedown_note'], ENT_QUOTES, 'UTF-8'), false);
	return '<p class="' . $class . '" data-takedown>' . th('editor.settings.takedown_note', array(), array('note' => $note)) . '</p>'
		. (in_array((string) $adv['avail'], array('public', 'restricted'), true) ? '' : '<p class="' . $class . '">' . th('editor.settings.takedown_again') . '</p>');
}
