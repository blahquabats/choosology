<?php
/**
 * Adventure review queue: enqueue on publish, hold under probation/flags,
 * and graduate / restrict / unpublish / reject from the Classic Admin hub.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/content-labels.php';
require_once __DIR__ . '/private-link.php';

/** Content flags that force a discovery hold until review. What a story is about never does: that is what its labels are for (lib/content-labels.php). */
const CHOOSOLOGY_REVIEW_HOLD_FLAGS = array('force_hold');

/** Flags authors could tick before there were labels. Kept on old stories until their settings are next saved. */
const CHOOSOLOGY_RETIRED_FLAGS = array('mature', 'sensitive');

/**
 * @param list<string>|string $flags
 * @return list<string>
 */
function choosology_adventure_review_normalize_flags($flags): array
{
	if (is_string($flags)) {
		$flags = preg_split('/[\s,]+/', strtolower($flags)) ?: array();
	}
	if (!is_array($flags)) {
		return array();
	}
	$out = array();
	foreach ($flags as $flag) {
		$flag = strtolower(trim((string) $flag));
		$flag = preg_replace('/[^a-z0-9_]/', '', $flag) ?: '';
		if ($flag === '' || in_array($flag, $out, true)) {
			continue;
		}
		$out[] = $flag;
	}
	return $out;
}

function choosology_adventure_review_flags_csv($flags): string
{
	return implode(',', choosology_adventure_review_normalize_flags($flags));
}

function choosology_adventure_review_flags_force_hold($flags): bool
{
	$normalized = choosology_adventure_review_normalize_flags($flags);
	foreach (CHOOSOLOGY_REVIEW_HOLD_FLAGS as $holdFlag) {
		if (in_array($holdFlag, $normalized, true)) {
			return true;
		}
	}
	return false;
}

function choosology_adventure_review_user_on_probation(mysqli $db, string $username): bool
{
	$username = trim($username);
	if ($username === '') {
		return false;
	}
	$esc = mysqli_real_escape_string($db, $username);
	$r = mysqli_query($db, "SELECT probation FROM users WHERE name='$esc' LIMIT 1");
	$row = $r ? mysqli_fetch_assoc($r) : null;
	return $row ? ((int) ($row['probation'] ?? 0) === 1) : false;
}

/**
 * @return array{ok:bool,error?:string,user?:string,probation?:bool}
 */
function choosology_adventure_review_set_probation(
	mysqli $db,
	string $target,
	bool $onProbation
): array {
	require_once __DIR__ . '/restricted-helpers.php';
	$name = choosology_restricted_find_user($db, $target);
	if ($name === null) {
		return array('ok' => false, 'error' => 'Unknown researcher.');
	}
	$bit = $onProbation ? 1 : 0;
	$esc = mysqli_real_escape_string($db, $name);
	$ok = mysqli_query($db, "UPDATE users SET probation=$bit WHERE name='$esc' LIMIT 1");
	if (!$ok) {
		return array('ok' => false, 'error' => 'Could not update probation.');
	}
	return array('ok' => true, 'user' => $name, 'probation' => $onProbation);
}

/**
 * Apply review-queue state after an availability change.
 *
 * @param list<string>|string $contentFlags
 * @param bool $suspect the publish check wants a person to look (choosology_label_check_hold())
 * @param bool $lookAgain and that is new since the story was last cleared
 * @return array{ok:bool,error?:string,review_status?:string,review_hold?:int,content_flags?:string}
 */
function choosology_adventure_review_on_avail_change(
	mysqli $db,
	int $advid,
	string $owner,
	string $newAvail,
	string $oldAvail,
	$contentFlags = '',
	bool $suspect = false,
	bool $lookAgain = false
): array {
	if ($advid < 1) {
		return array('ok' => false, 'error' => 'Invalid experiment id.');
	}
	$flagsCsv = choosology_adventure_review_flags_csv($contentFlags);
	$flagsEsc = mysqli_real_escape_string($db, $flagsCsv);
	$id = (int) $advid;

	$listed = ($newAvail === 'public' || $newAvail === 'restricted');
	$wasListed = ($oldAvail === 'public' || $oldAvail === 'restricted');
	$hold = (
		choosology_adventure_review_user_on_probation($db, $owner)
		|| choosology_adventure_review_flags_force_hold($flagsCsv)
		|| $suspect
	) ? 1 : 0;

	if ($listed && !$wasListed) {
		/* Fresh public/restricted listing enters the review queue. */
		$ok = mysqli_query(
			$db,
			"UPDATE advs
			 SET review_status='pending',
			     rereview_at=IF(restricted_mark=1, NOW(), NULL),
			     review_hold=$hold,
			     content_flags='$flagsEsc'
			 WHERE id=$id LIMIT 1"
		);
		if (!$ok) {
			return array('ok' => false, 'error' => 'Could not enqueue adventure for review.');
		}
		return array(
			'ok' => true,
			'review_status' => 'pending',
			'review_hold' => $hold,
			'content_flags' => $flagsCsv,
		);
	}

	if ($listed && $wasListed) {
		/* Already listed: keep graduation state; only refresh flags / pending hold. */
		$cur = mysqli_query($db, "SELECT review_status FROM advs WHERE id=$id LIMIT 1");
		$curRow = $cur ? mysqli_fetch_assoc($cur) : null;
		$status = (string) ($curRow['review_status'] ?? 'pending');
		if ($status === 'none' || $status === 'rejected' || ($suspect && $lookAgain)) {
			$status = 'pending';
		}
		$holdSql = ($status === 'pending') ? $hold : 0;
		$ok = mysqli_query(
			$db,
			"UPDATE advs
			 SET review_status='$status',
			     review_hold=$holdSql,
			     content_flags='$flagsEsc'
			 WHERE id=$id LIMIT 1"
		);
		if (!$ok) {
			return array('ok' => false, 'error' => 'Could not update review state.');
		}
		return array(
			'ok' => true,
			'review_status' => $status,
			'review_hold' => $holdSql,
			'content_flags' => $flagsCsv,
		);
	}

	/* A private story is only looked at when a report or an administrator has closed it. */
	if ($newAvail === 'private' && $suspect) {
		choosology_db_must($db, "UPDATE advs SET review_status = 'pending', review_hold = 1, rereview_at = NULL, content_flags = ? WHERE id = ?", array($flagsCsv, $id));
		return array('ok' => true, 'review_status' => 'pending', 'review_hold' => 1, 'content_flags' => $flagsCsv);
	}

	/* Leaving the public/restricted shelf clears queue membership. */
	$ok = mysqli_query(
		$db,
		"UPDATE advs
		 SET review_status='none',
		     rereview_at=NULL,
		     review_hold=0,
		     content_flags='$flagsEsc'
		 WHERE id=$id LIMIT 1"
	);
	if (!$ok) {
		return array('ok' => false, 'error' => 'Could not update review state.');
	}
	return array(
		'ok' => true,
		'review_status' => 'none',
		'review_hold' => 0,
		'content_flags' => $flagsCsv,
	);
}

/**
 * SQL fragment for browse/home/search discovery (alias-aware).
 *
 * Listed = public (or restricted when the viewer opted in), never held. Stories labelled as
 * explicit need the same opting in ($includeExplicit, the same as $includeRestricted unless said).
 * A list for readers adds choosology_label_reader_sql() (lib/content-labels.php).
 */
function choosology_adventure_discovery_sql(string $alias = 'a', ?bool $includeRestricted = null, ?bool $includeExplicit = null): string
{
	global $db;
	$alias = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'a';
	if ($includeRestricted === null) {
		$includeRestricted = (!empty($_SESSION['view_restricted']) && (int) $_SESSION['view_restricted'] === 1)
			|| (
				!empty($_SESSION['usertype'])
				&& (int) $_SESSION['usertype'] >= 1
			);
	}
	$hold = "IFNULL({$alias}.review_hold,0)=0";
	$explicit = ($includeExplicit ?? $includeRestricted) ? '' : " AND FIND_IN_SET('explicit', {$alias}.content_labels)=0";
	$parts = array("({$alias}.avail='public' AND $hold$explicit)");
	if ($includeRestricted) {
		$parts[] = "({$alias}.avail='restricted' AND $hold)";
	}
	return '(' . implode(' OR ', $parts) . ')';
}

/**
 * Whether a viewer may open an adventure outside browse (direct link / play). A private one opens
 * for whoever was given its link; what needs opting in when it is listed needs it here too.
 *
 * @param array<string,mixed> $adv
 */
function choosology_adventure_can_view(array $adv, string $viewer = ''): bool
{
	$owner = (string) ($adv['user'] ?? '');
	$avail = (string) ($adv['avail'] ?? 'none');
	if ($avail === 'removed') {
		return false;
	}
	$hold = (int) ($adv['review_hold'] ?? 0) === 1;
	$viewer = $viewer !== '' ? $viewer : (string) ($_SESSION['user'] ?? '');
	$isOwner = ($viewer !== '' && $viewer === $owner);
	$isAdmin = !empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1;

	if ($isOwner || $isAdmin) {
		return true;
	}
	if ($hold) {
		return false;
	}
	$optedIn = !empty($_SESSION['view_restricted']) && (int) $_SESSION['view_restricted'] === 1;
	if ($avail === 'public') {
		return $optedIn || !in_array('explicit', explode(',', (string) ($adv['content_labels'] ?? '')), true);
	}
	if ($avail === 'private') {
		return choosology_private_link_given($adv)
			&& ($optedIn || ((int) $adv['restricted_mark'] === 0 && !in_array('explicit', explode(',', (string) $adv['content_labels']), true)));
	}
	return $avail === 'restricted' && $optedIn;
}

/**
 * @return list<array<string,mixed>>
 */
function choosology_adventure_review_pending(mysqli $db, int $limit = 100): array
{
	$limit = max(1, min(250, $limit));
	$out = array();
	$r = mysqli_query(
		$db,
		"SELECT a.id, a.title, a.user, a.avail, a.description, a.tags, a.content_flags, a.content_labels, a.labels_stated, a.labels_by, a.publish_check,
		        a.review_status, a.review_hold, a.rereview_at, a.takedown_at, a.takedown_note, a.featured, a.featured_at, a.published, a.edited, a.pic,
		        IFNULL(u.probation,0) AS author_probation
		 FROM advs a
		 LEFT JOIN users u ON u.name = a.user
		 WHERE a.review_status='pending'
		 ORDER BY COALESCE(a.published, a.edited) ASC, a.id ASC
		 LIMIT $limit"
	);
	if (!$r) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($r)) {
		$flags = choosology_adventure_review_normalize_flags((string) ($row['content_flags'] ?? ''));
		$held = (int) ($row['review_hold'] ?? 0) === 1;
		$holdReasons = array();
		if ($held && (int) ($row['author_probation'] ?? 0) === 1) {
			$holdReasons[] = 'probation';
		}
		foreach (CHOOSOLOGY_REVIEW_HOLD_FLAGS as $flag) {
			if (in_array($flag, $flags, true)) {
				$holdReasons[] = $flag;
			}
		}
		$check = json_decode((string) ($row['publish_check'] ?? ''), true);
		if ($held) {
			$holdReasons = array_merge($holdReasons, $check['hold'] ?? array());
		}
		$picId = (int) ($row['pic'] ?? 0);
		$picUrl = '';
		if ($picId > 0 && function_exists('getPicUrl')) {
			$picUrl = getPicUrl($picId, true);
		} elseif ($picId > 0 && function_exists('choosology_site_url')) {
			$picUrl = choosology_site_url('ajax/pic.php?id=' . $picId . '&thumb=1');
		}
		$out[] = array(
			'id' => (int) ($row['id'] ?? 0),
			'title' => choosology_plain_text($row['title'] ?? ''),
			'user' => (string) ($row['user'] ?? ''),
			'avail' => (string) ($row['avail'] ?? ''),
			'description' => choosology_plain_text($row['description'] ?? ''),
			'tags' => choosology_plain_text($row['tags'] ?? ''),
			'content_flags' => $flags,
			'content_labels' => (string) $row['content_labels'],
			'labels_stated' => (string) $row['labels_stated'],
			'labels_by' => (string) $row['labels_by'],
			'publish_check' => $check['findings'] ?? array(),
			'review_status' => (string) ($row['review_status'] ?? ''),
			'review_hold' => $held,
			'rereview_at' => (string) $row['rereview_at'],
			'takedown_at' => (string) $row['takedown_at'],
			'takedown_note' => (string) $row['takedown_note'],
			'featured' => (int) ($row['featured'] ?? 0) === 1,
			'featured_at' => (string) ($row['featured_at'] ?? ''),
			'author_probation' => (int) ($row['author_probation'] ?? 0) === 1,
			'hold_reasons' => $holdReasons,
			'published' => (string) ($row['published'] ?? ''),
			'edited' => (string) ($row['edited'] ?? ''),
			'pic' => $picId,
			'pic_url' => $picUrl,
		);
	}
	return $out;
}

/**
 * Permanently remove an adventure (admin moderation path).
 *
 * @return array{ok:bool,error?:string,title?:string,owner?:string}
 */
function choosology_adventure_review_delete(mysqli $db, int $advid): array
{
	if ($advid < 1) {
		return array('ok' => false, 'error' => 'Invalid experiment id.');
	}
	require_once __DIR__ . '/experiment-delete.php';
	$row = choosology_db_one($db, 'SELECT title, user FROM advs WHERE id = ?', array($advid));
	if ($row === null) {
		return array('ok' => false, 'error' => 'Experiment not found.');
	}
	try {
		choosology_experiment_delete($db, $advid, (string) $row['user']);
	} catch (Throwable $e) {
		error_log('[choosology] removing experiment ' . $advid . ' failed: ' . $e->getMessage());
		return array('ok' => false, 'error' => 'Could not remove experiment.');
	}
	return array('ok' => true, 'title' => choosology_plain_text($row['title']), 'owner' => (string) $row['user']);
}

/**
 * @param list<string>|null $labels for a story nobody has labelled: what the moderator says is in
 *   it. An author's own answer is never changed here.
 * @return array{ok:bool,error?:string,action?:string,id?:int,message_id?:int}
 */
function choosology_adventure_review_moderate(
	mysqli $db,
	string $admin,
	string $action,
	int $advid,
	string $note = '',
	?array $labels = null
): array {
	require_once __DIR__ . '/follow-helpers.php';
	require_once __DIR__ . '/restricted-mark.php';
	require_once __DIR__ . '/takedown.php';
	$admin = trim($admin);
	$action = trim($action);
	$note = trim($note);
	if ($admin === '' || $advid < 1) {
		return array('ok' => false, 'error' => 'Admin and experiment id are required.');
	}
	if ($action === 'unpublish') {
		return choosology_takedown($db, $admin, $advid, $note);
	}
	if (!in_array($action, array('accept', 'accept_restricted', 'reject'), true)) {
		return array('ok' => false, 'error' => 'Invalid adventure review action.');
	}

	$idEsc = mysqli_real_escape_string($db, (string) $advid);
	$r = mysqli_query(
		$db,
		"SELECT id, title, user, avail, review_status, labels_stated, restricted_mark, rereview_at, takedown_at
		 FROM advs WHERE id='$idEsc' LIMIT 1"
	);
	$row = $r ? mysqli_fetch_assoc($r) : null;
	if (!$row) {
		return array('ok' => false, 'error' => 'Experiment not found.');
	}
	$unlabelled = in_array((string) $row['avail'], array('public', 'restricted'), true) && (string) $row['labels_stated'] === '';
	if ((string) ($row['review_status'] ?? '') !== 'pending' && !$unlabelled) {
		return array('ok' => false, 'error' => 'Experiment is not awaiting review.');
	}
	if ($unlabelled && $action !== 'reject') {
		if ($labels === null) {
			return array('ok' => false, 'error' => 'Nobody has labeled this one yet: read it and say what is in it.');
		}
		choosology_db_must(
			$db,
			"UPDATE advs SET content_labels = ?, labels_stated = 'all', labels_at = NOW(), labels_by = ? WHERE id = ? AND labels_stated = ''",
			array(implode(',', choosology_labels_list($labels)), $admin, $advid)
		);
		require_once __DIR__ . '/label-reports.php';
		choosology_label_reports_lab_labeled($db, $advid, choosology_labels_list($labels), $admin);
	}

	$title = choosology_plain_text($row['title'] ?? 'Untitled');
	$owner = (string) ($row['user'] ?? '');
	/* Accepting a story hidden over a report, or removing one, answers whoever reported it. */
	require_once __DIR__ . '/story-reports.php';
	$reported = choosology_story_reports_holding($db, $advid);

	/* A private one goes back to being private, whatever else was decided about it before. */
	if ((string) $row['avail'] === 'private' && $action !== 'reject') {
		if ($action !== 'accept') {
			return array('ok' => false, 'error' => 'It is private: accept it, unpublish it or delete it.');
		}
		choosology_db_must($db, "UPDATE advs SET review_status = 'cleared', review_hold = 0, takedown_at = NULL, takedown_note = '' WHERE id = ?", array($advid));
		if ($reported) {
			choosology_story_reports_finish($db, $advid, 'closed', $admin);
		}
		if (choosology_takedown_holds($row)) {
			choosology_takedown_tell_author('relinked', $row, $admin);
		}
		return array('ok' => true, 'action' => 'accept', 'id' => $advid);
	}

	if ($action === 'accept') {
		$ok = mysqli_query(
			$db,
			"UPDATE advs
			 SET review_status='cleared', review_hold=0, avail='public', restricted_mark=0, rereview_at=NULL, takedown_at=NULL, takedown_note=''
			 WHERE id='$idEsc' LIMIT 1"
		);
		if (!$ok) {
			return array('ok' => false, 'error' => 'Could not accept experiment.');
		}
		if ($reported) {
			choosology_story_reports_finish($db, $advid, 'closed', $admin);
		}
		/* One that was held is findable from now on; others were announced when published. */
		choosology_follow_notify_published($db, $advid);
		if ((int) $row['restricted_mark'] === 1) {
			choosology_restricted_tell_author('rereview_lifted', $row, $admin);
		} elseif (choosology_takedown_holds($row)) {
			choosology_takedown_tell_author('republished', $row, $admin);
		}
		return array('ok' => true, 'action' => 'accept', 'id' => $advid);
	}

	if ($action === 'accept_restricted') {
		$ok = mysqli_query(
			$db,
			"UPDATE advs
			 SET review_status='restricted', review_hold=0, avail='restricted', restricted_mark=1, rereview_at=NULL, takedown_at=NULL, takedown_note=''
			 WHERE id='$idEsc' LIMIT 1"
		);
		if (!$ok) {
			return array('ok' => false, 'error' => 'Could not mark experiment Restricted.');
		}
		if ($reported) {
			choosology_story_reports_finish($db, $advid, 'closed', $admin);
		}
		choosology_follow_notify_published($db, $advid);
		/* One already Restricted that nobody asked about again is no news to its author. */
		if ((int) $row['restricted_mark'] !== 1 || $row['rereview_at'] !== null) {
			choosology_restricted_tell_author((int) $row['restricted_mark'] === 1 ? 'rereview_kept' : 'restricted', $row, $admin);
		}
		return array('ok' => true, 'action' => 'accept_restricted', 'id' => $advid);
	}

	/* reject */
	if ($note === '') {
		return array('ok' => false, 'error' => 'A brief note for the creator is required when rejecting.');
	}
	$note = choosology_text_clip($note, 500);
	$deleted = choosology_adventure_review_delete($db, $advid);
	if (empty($deleted['ok'])) {
		return array('ok' => false, 'error' => $deleted['error'] ?? 'Could not remove experiment.');
	}
	/* Deleting it marked them "gone", as when an author does it. */
	choosology_db_must($db, "UPDATE story_reports SET status = 'removed', decided_by = ? WHERE adv = ? AND status = 'gone'", array($admin, $advid));

	$messageId = 0;
	if ($owner !== '' && function_exists('choosology_send_message')) {
		/* The note goes out as text: its line breaks become <br>, nothing in it is markup. */
		$private = (string) $row['avail'] === 'private';
		$body = th($private ? 'messages.system.deleted_body' : 'messages.system.rejected_body', array('title' => $title), array(
			'note' => nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8'), false),
		));
		$messageId = (int) choosology_send_message(
			$owner,
			$admin,
			t($private ? 'messages.system.deleted_subject' : 'messages.system.rejected_subject'),
			$body,
			'system'
		);
	}

	return array(
		'ok' => true,
		'action' => 'reject',
		'id' => $advid,
		'message_id' => $messageId,
	);
}
