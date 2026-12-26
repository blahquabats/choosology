<?php
declare(strict_types=1);

/**
 * Private stories: "Anyone you give the link to". The link has a key nobody can guess
 * (advs.share_key), never the story's number, which opens nothing: numbers can be counted through.
 *
 * Opening the link remembers the key in the visitor's session, so that everything after it (the next
 * screen, a rating, a comment) works by the story's number as it does for any other story. The key
 * stays in the address while reading, so a bookmark or a refresh next week works too.
 *
 * The key is made when its author first needs it and stays the same until they ask for a new one,
 * which ends the old link at once, for people part-way through too. It opens the story only
 * while it is Private: never while Unpublished, held, or unpublished by an administrator.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/share-helpers.php';

/** Lower case only: the column doesn't tell cases apart. Starts with a letter, so it never looks like a story's number (scripts/lite-route.js knows this shape too). */
const CHOOSOLOGY_PRIVATE_KEY = '/^[a-z][a-z0-9]{19}$/D';

/** Pure: a new key, about 100 bits. */
function choosology_private_key_new(): string
{
	$letters = 'abcdefghijkmnpqrstuvwxyz';
	$key = $letters[random_int(0, strlen($letters) - 1)];
	$all = $letters . '23456789';
	while (strlen($key) < 20) {
		$key .= $all[random_int(0, strlen($all) - 1)];
	}
	return $key;
}

/** Pure: whether a story's key opens it now. @param array<string,mixed> $adv an advs row */
function choosology_private_link_works(array $adv): bool
{
	return ($adv['avail'] ?? '') === 'private' && (int) ($adv['review_hold'] ?? 0) === 0 && ($adv['takedown_at'] ?? null) === null;
}

/** The link to a private story, for its author; '' when it has none that works. @param array<string,mixed> $adv an advs row */
function choosology_private_link_url(mysqli $db, array $adv): string
{
	if (!choosology_private_link_works($adv)) {
		return '';
	}
	$id = (int) $adv['id'];
	$key = (string) ($adv['share_key'] ?? '');
	if ($key === '') {
		/* Two pages may ask at once: the first one's key stays. */
		choosology_db_must($db, 'UPDATE advs SET share_key = ?, edited = edited WHERE id = ? AND share_key IS NULL', array(choosology_private_key_new(), $id));
		$key = (string) choosology_db_value($db, 'SELECT share_key FROM advs WHERE id = ?', array($id));
	}
	return choosology_absolute_url('lite/view.php?key=' . $key);
}

/** A new key for its author's private story: the old link stops working. */
function choosology_private_link_reset(mysqli $db, string $author, int $advid): bool
{
	$adv = choosology_db_one($db, 'SELECT avail, review_hold, takedown_at FROM advs WHERE id = ? AND user = ?', array($advid, $author));
	if ($adv === null || !choosology_private_link_works($adv)) {
		return false;
	}
	choosology_db_must($db, 'UPDATE advs SET share_key = ?, edited = edited WHERE id = ?', array(choosology_private_key_new(), $advid));
	return true;
}

/** The story a key belongs to, or 0. From now on this visitor has been given the link. */
function choosology_private_link_open(mysqli $db, string $key): int
{
	if (!preg_match(CHOOSOLOGY_PRIVATE_KEY, $key)) {
		return 0;
	}
	$id = (int) choosology_db_value($db, 'SELECT id FROM advs WHERE share_key = ?', array($key));
	if ($id > 0) {
		$_SESSION['private_links'][$id] = $key;
	}
	return $id;
}

/** Whether this visitor was given a private story's link. @param array<string,mixed> $adv an advs row */
function choosology_private_link_given(array $adv): bool
{
	$key = (string) ($adv['share_key'] ?? '');
	return $key !== '' && choosology_private_link_works($adv)
		&& hash_equals($key, (string) ($_SESSION['private_links'][(int) ($adv['id'] ?? 0)] ?? ''));
}

/**
 * The link in a story's settings, with the Share button and, there, the way to replace it: in
 * Classic scripts/adv-settings.js sends that, in Lite it is part of the form around it. '' for a
 * story that has none.
 *
 * @param array<string,mixed> $adv an advs row
 */
function choosology_private_link_html(mysqli $db, array $adv, string $surface, bool $replace = false): string
{
	$url = htmlspecialchars(choosology_private_link_url($db, $adv), ENT_QUOTES, 'UTF-8');
	if ($url === '') {
		return '';
	}
	$lite = $surface === 'lite';
	return '<div class="private-link" data-private-link><label class="' . ($lite ? 'write-label' : 'labpanel-label') . '" for="private_link">' . th('editor.settings.private_link') . '</label>'
		. '<span class="private-link-row"><input type="text" id="private_link" class="' . ($lite ? '' : 'labpanel-input') . '" value="' . $url . '" readonly>'
		. choosology_share_button_html((int) $adv['id'], choosology_plain_text($adv['title']), $lite ? 'write-btn' : 'labpanel-btn', choosology_private_link_url($db, $adv)) . '</span>'
		. ($replace ? '<details class="private-link-new"><summary>' . th('editor.settings.new_link') . '</summary><p>' . th('editor.settings.new_link_sure') . '</p><button class="'
			. ($lite ? 'write-btn" type="submit" name="op" value="newlink' : 'labpanel-btn" type="button" id="as_new_link') . '">' . th('editor.settings.new_link') . '</button></details>' : '')
		. '</div>'
		. ($lite ? choosology_private_link_script() : '');
}

/** Lite loads the Share script only where there is something to share. */
function choosology_private_link_script(): string
{
	$src = static fn(string $file): string => '<script src="' . htmlspecialchars(choosology_site_url(choosology_asset($file)), ENT_QUOTES, 'UTF-8') . '"></script>';
	return choosology_i18n_script_html(array('reader')) . $src('scripts/i18n.js') . $src('scripts/share-story.js');
}
