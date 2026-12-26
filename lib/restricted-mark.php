<?php
declare(strict_types=1);

/**
 * The Restricted mark: a site administrator decided that only readers who opt in may find a story
 * (Adventure Review, "Accept as Restricted"). advs.restricted_mark holds the decision, apart from
 * advs.avail, so that taking a story down and listing it again doesn't undo it. Only accepting the
 * story as Public lifts it. Its author can ask for another look (advs.rereview_at); listing a
 * marked story again asks by itself.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';

/** Pure: who can read a story once its author has chosen $avail. "restricted" is never theirs to choose. */
function choosology_restricted_mark_avail(string $avail, bool $marked): string
{
	return in_array($avail, array('public', 'restricted'), true) ? ($marked ? 'restricted' : 'public') : $avail;
}

/** Pure: whether its author can ask now. @param array<string,mixed> $adv an advs row */
function choosology_rereview_can_request(array $adv): bool
{
	return (int) $adv['restricted_mark'] === 1 && (string) $adv['avail'] === 'restricted'
		&& $adv['rereview_at'] === null && (int) $adv['review_hold'] === 0;
}

/** Puts a Restricted story back in the review queue. It stays listed as Restricted meanwhile. */
function choosology_rereview_request(mysqli $db, string $author, int $advid): bool
{
	$adv = choosology_db_one($db, 'SELECT avail, restricted_mark, rereview_at, review_hold FROM advs WHERE id = ? AND user = ?', array($advid, $author));
	if ($adv === null || !choosology_rereview_can_request($adv)) {
		return false;
	}
	choosology_db_must($db, "UPDATE advs SET review_status = 'pending', rereview_at = NOW() WHERE id = ?", array($advid));
	return true;
}

/**
 * Tells an author what was decided, from the administrator who decided it, so that they can answer.
 *
 * @param string $what 'restricted', 'rereview_lifted' or 'rereview_kept'
 * @param array<string,mixed> $adv id, user and title
 */
function choosology_restricted_tell_author(string $what, array $adv, string $admin): void
{
	if ((string) $adv['user'] === $admin) {
		return;
	}
	[$subject, $body] = array(
		'restricted' => array('messages.system.restricted_subject', 'messages.system.restricted_body'),
		'rereview_lifted' => array('messages.system.rereview_lifted_subject', 'messages.system.rereview_lifted_body'),
		'rereview_kept' => array('messages.system.rereview_kept_subject', 'messages.system.rereview_kept_body'),
	)[$what];
	require_once dirname(__DIR__) . '/messagesfunc.php';
	choosology_send_message(
		(string) $adv['user'],
		$admin,
		t($subject),
		'<p>' . th($body, array('title' => choosology_message_story_title($adv['title']))) . '</p>'
			. '<p><a href="#/edit/' . (int) $adv['id'] . '">' . th('messages.system.open_experiment') . '</a></p>',
		'system'
	);
}

/**
 * Pure: the settings line about where a story stands, as a message key: held, listed for everyone,
 * or '' (not listed, or Restricted, which has its own note). @param array<string,mixed> $adv
 */
function choosology_listed_note_key(array $adv): string
{
	if ((string) $adv['avail'] === 'private') {
		return (int) $adv['review_hold'] === 1 ? 'editor.settings.review_held_private' : '';
	}
	if (!in_array((string) $adv['avail'], array('public', 'restricted'), true)) {
		return '';
	}
	if ((int) $adv['review_hold'] === 1) {
		return 'editor.settings.review_held';
	}
	return (string) $adv['avail'] === 'public' ? 'editor.settings.listed' : '';
}

/**
 * What a marked story's settings say about it, with the button. '' for any other story.
 *
 * @param array<string,mixed> $adv an advs row
 * @param string $surface 'classic' (scripts/adv-settings.js sends the request) or 'lite' (part of the form)
 */
function choosology_restricted_note_html(array $adv, string $surface): string
{
	if ((int) $adv['restricted_mark'] !== 1) {
		return '';
	}
	$p = '<p class="' . ($surface === 'lite' ? 'write-small' : 'labpanel-note') . '">';
	$html = $p . th('editor.settings.restricted_note') . '</p>';
	if ((string) $adv['avail'] !== 'restricted') {
		return $html . $p . th('editor.settings.restricted_relist') . '</p>';
	}
	if (choosology_rereview_can_request($adv)) {
		return $html . '<p><button class="' . ($surface === 'lite' ? 'write-btn" type="submit" name="op" value="rereview' : 'labpanel-btn" type="button" id="as_rereview') . '">'
			. th('editor.settings.rereview') . '</button></p>';
	}
	return $adv['rereview_at'] === null ? $html : $html . $p . th('editor.settings.rereview_asked') . '</p>';
}
