<?php
/**
 * "Follow Career With Interest": a member follows another member and gets a CLIC
 * notice when that member publishes a new experiment.
 *
 * Follows are private: the followed member isn't told, and no counts are shown.
 * Each experiment is announced once (advs.followers_notified), the first time
 * readers can actually find it: at publishing, or when an admin accepts one that
 * was held for review. Unlisting and listing it again says nothing new.
 *
 * Schema: sql/career_follows_setup.sql / choosology_follow_ensure_schema().
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db-helpers.php';

/** messages.message_type of the notices, so Lite can list them. */
const CHOOSOLOGY_FOLLOW_MESSAGE_TYPE = 'follow';

/**
 * Create the table and the once-only marker. Call it before changing an
 * experiment's availability: on its first run it marks everything already
 * published, so nothing old is ever announced.
 */
function choosology_follow_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	try {
		mysqli_query(
			$db,
			"CREATE TABLE IF NOT EXISTS career_follows (
				follower VARCHAR(45) NOT NULL,
				followed VARCHAR(45) NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (follower, followed),
				KEY followed (followed)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
		);
		$res = mysqli_query($db, "SHOW COLUMNS FROM advs LIKE 'followers_notified'");
		if ($res && mysqli_num_rows($res) === 0) {
			require_once __DIR__ . '/adventure-review-helpers.php';
			choosology_adventure_review_ensure_schema($db); /* review_hold, read below */
			mysqli_query($db, 'ALTER TABLE advs ADD COLUMN followers_notified DATETIME NULL DEFAULT NULL');
			mysqli_query(
				$db,
				"UPDATE advs SET followers_notified = NOW()
				 WHERE IFNULL(review_hold, 0) = 0
				   AND (avail IN ('public', 'restricted') OR published IS NOT NULL)"
			);
		}
	} catch (Throwable $e) {
		error_log('[choosology] career_follows schema: ' . $e->getMessage());
		$done = false;
	}
}

/**
 * The stored name of a member $viewer could follow, or null: signed out, their own
 * name, no such account, or a removed one.
 */
function choosology_follow_target(mysqli $db, string $viewer, string $name): ?string
{
	$viewer = trim($viewer);
	$name = trim($name);
	if ($viewer === '' || $name === '') {
		return null;
	}
	/* Removed accounts keep their row with an unusable password (lib/account-removal.php). */
	$stored = (string) choosology_db_value(
		$db,
		"SELECT name FROM users WHERE name = ? AND pass NOT LIKE '!removed-%' ORDER BY id LIMIT 1",
		array($name)
	);
	return $stored === '' || strcasecmp($stored, $viewer) === 0 ? null : $stored;
}

function choosology_follow_is_following(mysqli $db, string $follower, string $followed): bool
{
	choosology_follow_ensure_schema($db);
	return choosology_db_value(
		$db,
		'SELECT 1 FROM career_follows WHERE follower = ? AND followed = ? LIMIT 1',
		array($follower, $followed)
	) !== null;
}

/**
 * Start or stop following. Asking for the state it's already in is fine.
 *
 * @return array{ok:int,following?:int,name?:string,error?:string}
 */
function choosology_follow_set(mysqli $db, string $follower, string $name, bool $follow): array
{
	$follower = trim($follower);
	if ($follower === '') {
		return array('ok' => 0, 'error' => t('common.not_signed_in'));
	}
	choosology_follow_ensure_schema($db);
	$target = choosology_follow_target($db, $follower, $name);
	if ($target === null) {
		return array('ok' => 0, 'error' => t('reader.follow.error_unavailable'));
	}
	$changed = $follow
		? choosology_db_exec($db, 'INSERT IGNORE INTO career_follows (follower, followed, created_at) VALUES (?, ?, NOW())', array($follower, $target))
		: choosology_db_exec($db, 'DELETE FROM career_follows WHERE follower = ? AND followed = ?', array($follower, $target));
	if ($changed < 0) {
		return array('ok' => 0, 'error' => t('reader.follow.error_save'));
	}
	return array('ok' => 1, 'following' => $follow ? 1 : 0, 'name' => $target);
}

/** Forget both sides of a removed account's follows. */
function choosology_follow_remove_account(mysqli $db, string $name): void
{
	choosology_db_exec($db, 'DELETE FROM career_follows WHERE follower = ? OR followed = ?', array($name, $name));
}

/**
 * Tell an author's followers about an experiment, if readers can find it now and
 * it hasn't been announced before. Safe to call after any save or review decision.
 * A Restricted experiment is announced only to followers who can open one.
 *
 * @return int notices sent
 */
function choosology_follow_notify_published(mysqli $db, int $advid): int
{
	choosology_follow_ensure_schema($db);
	/* Claim it first, so two saves at once can't both announce it. */
	$claimed = choosology_db_exec(
		$db,
		"UPDATE advs SET followers_notified = NOW()
		 WHERE id = ? AND followers_notified IS NULL
		   AND avail IN ('public', 'restricted') AND IFNULL(review_hold, 0) = 0",
		array($advid)
	);
	if ($claimed !== 1) {
		return 0;
	}
	$adv = choosology_db_one($db, 'SELECT title, user, avail FROM advs WHERE id = ?', array($advid));
	if ($adv === null) {
		return 0;
	}
	require_once dirname(__DIR__) . '/messagesfunc.php';
	$author = (string) $adv['user'];
	$link = static function (string $href): string {
		return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">';
	};
	$body = '<p>' . th('messages.system.follow_body', array(
		'name' => $author,
		'title' => choosology_message_story_title($adv['title']),
	)) . '</p>'
		. '<p>' . $link('#/view/' . $advid) . th('messages.system.open_experiment') . '</a></p>'
		. '<p>' . th('messages.system.follow_stop', array('name' => $author), array(
			'link_start' => $link('#/author/' . rawurlencode($author)),
			'link_end' => '</a>',
		)) . '</p>';
	$who = (string) $adv['avail'] === 'restricted' ? 'AND (u.view_restricted = 1 OR u.usertype >= 1)' : '';
	$sent = choosology_db_exec(
		$db,
		"INSERT INTO messages (to_user, from_user, sent_date, body, seen, message_type, title, to_deleted, from_deleted)
		 SELECT DISTINCT f.follower, 'Choosology', NOW(), ?, 0, ?, ?, 0, 0
		 FROM career_follows f
		 INNER JOIN users u ON u.name = f.follower
		 WHERE f.followed = ? $who",
		array(
			$body,
			CHOOSOLOGY_FOLLOW_MESSAGE_TYPE,
			choosology_message_subject(t('messages.system.follow_subject', array('name' => $author))),
			$author,
		)
	);
	if ($sent < 0) {
		choosology_db_exec($db, 'UPDATE advs SET followers_notified = NULL WHERE id = ?', array($advid));
		return 0;
	}
	return $sent;
}

/**
 * Unread notices for Lite, which has no CLIC inbox: the experiments they are about,
 * newest first, leaving out any the member can no longer open.
 *
 * @return list<array{id:int,title:string,author:string}>
 */
function choosology_follow_unread(mysqli $db, string $user, int $limit = 5): array
{
	require_once __DIR__ . '/adventure-review-helpers.php';
	$out = array();
	$rows = choosology_db_all(
		$db,
		'SELECT body FROM messages
		 WHERE to_user = ? AND message_type = ? AND seen = 0 AND IFNULL(to_deleted, 0) = 0
		 ORDER BY id DESC LIMIT 50',
		array($user, CHOOSOLOGY_FOLLOW_MESSAGE_TYPE)
	);
	foreach ($rows as $row) {
		if (count($out) >= $limit || !preg_match('~href="#/view/(\d+)"~', (string) $row['body'], $m)) {
			continue;
		}
		$adv = choosology_db_one($db, 'SELECT id, title, user, avail, review_hold FROM advs WHERE id = ?', array((int) $m[1]));
		if ($adv !== null && choosology_adventure_can_view($adv, $user)) {
			$out[] = array(
				'id' => (int) $adv['id'],
				'title' => choosology_title_text($adv['title']),
				'author' => (string) $adv['user'],
			);
		}
	}
	return $out;
}

/** Mark every one of this member's follow notices read (the Lite panel's button). */
function choosology_follow_mark_read(mysqli $db, string $user): void
{
	choosology_db_exec(
		$db,
		'UPDATE messages SET seen = 1 WHERE to_user = ? AND message_type = ? AND seen = 0',
		array($user, CHOOSOLOGY_FOLLOW_MESSAGE_TYPE)
	);
}

/** The Lite forms' session token. */
function choosology_follow_token(): string
{
	if (empty($_SESSION['lite_follow_token'])) {
		$_SESSION['lite_follow_token'] = bin2hex(random_bytes(16));
	}
	return (string) $_SESSION['lite_follow_token'];
}

/**
 * The button, or '' when $viewer can't follow $name (signed out, their own page).
 * Classic: a button scripts/follow.js runs. Lite: a small form posting to
 * lite/follow.php, which comes back to the Lite page $next.
 */
function choosology_follow_button_html(mysqli $db, string $viewer, string $name, string $surface, string $class = '', string $next = ''): string
{
	$target = choosology_follow_target($db, $viewer, $name);
	if ($target === null) {
		return '';
	}
	$h = static function (string $s): string {
		return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
	};
	$on = choosology_follow_is_following($db, $viewer, $target);
	$label = $on ? th('reader.follow.following') : th('reader.follow.follow');
	$title = $on ? ta('reader.follow.stop_title', array('name' => $target)) : ta('reader.follow.follow_title', array('name' => $target));
	$class = $h(trim('follow-career ' . $class) . ($on ? ' is-following' : ''));
	if ($surface !== 'lite') {
		return '<button type="button" class="' . $class . '" data-follow-user="' . $h($target) . '" data-following="' . ($on ? '1' : '0')
			. '" title="' . $title . '">' . $label . '</button>';
	}
	if (!function_exists('choosology_lite_url')) {
		require_once __DIR__ . '/lite-helpers.php';
	}
	return '<form method="post" action="' . $h(choosology_lite_url('follow.php')) . '" class="lite-follow">'
		. '<input type="hidden" name="token" value="' . $h(choosology_follow_token()) . '">'
		. '<input type="hidden" name="user" value="' . $h($target) . '">'
		. '<input type="hidden" name="op" value="' . ($on ? 'stop' : 'follow') . '">'
		. '<input type="hidden" name="next" value="' . $h($next) . '">'
		. '<button type="submit" class="' . $class . ' lite-btn lite-btn--small" title="' . $title . '">' . $label . '</button></form>';
}
