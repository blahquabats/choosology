<?php
/**
 * JSON actions for the Classic Admin hub.
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../messagesfunc.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/office-admin-helpers.php';
require_once __DIR__ . '/../lib/guide-admin-helpers.php';
require_once __DIR__ . '/../lib/news-admin-helpers.php';
require_once __DIR__ . '/../lib/adventure-review-helpers.php';
require_once __DIR__ . '/../lib/story-review.php';
require_once __DIR__ . '/../lib/label-reports.php';
require_once __DIR__ . '/../lib/suspension.php';
require_once __DIR__ . '/../lib/daily-adventure.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
}

/**
 * @param array<string,mixed> $payload
 */
function choosology_restricted_json(array $payload, int $status = 200): void
{
	global $jsonFlags;
	http_response_code($status);
	echo json_encode($payload, $jsonFlags);
	exit;
}

if (!choosology_restricted_is_admin()) {
	choosology_restricted_json(array('ok' => 0, 'error' => 'Admin access required.'), 403);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
	$data = $_POST;
}
if (!is_array($data)) {
	choosology_restricted_json(array('ok' => 0, 'error' => 'Invalid request.'), 400);
}

$action = trim((string) ($data['action'] ?? 'state'));
$admin = (string) $_SESSION['user'];

if ($action === 'state') {
	$poses = choosology_guide_admin_expected_poses($db);
	$mascots = choosology_guide_load_mascots($db);
	foreach ($mascots as $index => $mascot) {
		$inventory = choosology_guide_pose_inventory((string) $mascot['key'], $poses);
		$mascots[$index]['pose_files'] = $inventory['found'];
		$mascots[$index]['pose_missing'] = $inventory['missing'];
		$mascots[$index]['shop'] = choosology_guide_admin_shop_note($db, $mascot);
	}
	choosology_restricted_json(array(
		'ok' => 1,
		'admin' => $admin,
		'users' => choosology_restricted_usernames($db),
		'degrees' => choosology_achievement_catalog($db),
		'degree_level_names' => array_map('choosology_degree_level_label', array(1 => 1, 2, 3, 4)),
		'degree_metrics' => array_map(static function (array $phrases): string { return $phrases[1]; }, choosology_office_requirement_types()),
		'degree_counts' => choosology_restricted_degree_counts($db),
		'news' => choosology_news_admin_desk($db),
		'comments' => choosology_restricted_pending_comments($db),
		'comments_waiting' => choosology_restricted_pending_comment_count($db),
		'adventures' => choosology_adventure_review_pending($db),
		'unlabelled' => choosology_story_review_unlabelled($db),
		'label_reports' => choosology_label_reports_waiting($db),
		'story_reports' => choosology_story_reports_waiting($db),
		'suspended' => choosology_suspended_accounts($db),
		'to_read' => count(choosology_story_review_queue($db)),
		'events' => choosology_guide_event_registry(),
		'features' => choosology_guide_feature_registry(),
		'highlights' => choosology_guide_highlight_registry(),
		'choices' => array_map(static fn(array $c): string => $c[1], choosology_guide_choice_registry()),
		'poses' => $poses,
		'mascots' => $mascots,
		'interactions' => choosology_guide_load_interactions($db),
	));
}

if ($action === 'scan_poses') {
	$key = strtolower(trim((string) ($data['key'] ?? '')));
	$poses = choosology_guide_admin_expected_poses($db);
	$inventory = choosology_guide_pose_inventory($key, $poses);
	choosology_restricted_json(array(
		'ok' => 1,
		'poses' => $inventory['poses'],
		'found' => $inventory['found'],
		'missing' => $inventory['missing'],
	));
}

if ($action === 'award_degree') {
	choosology_restricted_json(choosology_restricted_grant_degree(
		$db,
		$admin,
		(string) ($data['to'] ?? ''),
		(string) ($data['degree'] ?? ''),
		max(1, (int) ($data['level'] ?? 1))
	));
}

if ($action === 'degree_record') {
	choosology_restricted_json(choosology_restricted_degree_record(
		$db,
		(string) ($data['user'] ?? '')
	));
}

if ($action === 'save_news') {
	choosology_restricted_json(choosology_news_admin_save(
		$db,
		is_array($data['item'] ?? null) ? $data['item'] : array(),
		$admin
	));
}

if ($action === 'delete_news') {
	choosology_restricted_json(choosology_news_admin_delete(
		$db,
		(string) ($data['kind'] ?? ''),
		(int) ($data['id'] ?? 0)
	));
}

if ($action === 'award_scrip') {
	$scope = (string) ($data['scope'] ?? 'one');
	$result = choosology_datascrip_admin_grant(
		$db,
		$admin,
		(string) ($data['to'] ?? ''),
		(int) ($data['amount'] ?? 0),
		(string) ($data['memo'] ?? ''),
		$scope === 'all'
	);
	if (!empty($result['ok'])) {
		$result['formatted'] = choosology_datascrip_format((int) $result['amount']);
	}
	choosology_restricted_json($result);
}

if ($action === 'moderate_comment') {
	choosology_restricted_json(choosology_restricted_moderate_comment(
		$db,
		(string) ($data['mode'] ?? ''),
		(int) ($data['comment_id'] ?? 0),
		is_array($data['comment_ids'] ?? null) ? $data['comment_ids'] : array(),
		$admin
	));
}

/* The Experiment of the Day: its approved list, and finding stories to approve (scripts/daily-admin.js). */
if ($action === 'daily') {
	choosology_restricted_json(array(
		'ok' => 1,
		'today' => choosology_daily_today($db),
		'approved' => choosology_daily_approved($db),
		'found' => choosology_daily_find($db, (string) ($data['find'] ?? '')),
	));
}
if ($action === 'daily_approve') {
	choosology_restricted_json(choosology_daily_approve($db, (int) ($data['adventure_id'] ?? 0), !empty($data['on'])));
}
if ($action === 'daily_today') {
	choosology_restricted_json(choosology_daily_use_today($db, (int) ($data['adventure_id'] ?? 0)));
}

if ($action === 'settle_report') {
	choosology_restricted_json(choosology_story_report_settle($db, $admin, (int) ($data['adventure_id'] ?? 0), (string) ($data['answer'] ?? '')));
}

if ($action === 'settle_label') {
	choosology_restricted_json(choosology_label_report_settle($db, $admin, (int) ($data['adventure_id'] ?? 0), (string) ($data['label'] ?? ''), !empty($data['applies'])));
}

if ($action === 'moderate_adventure') {
	choosology_restricted_json(choosology_adventure_review_moderate(
		$db,
		$admin,
		(string) ($data['mode'] ?? ''),
		(int) ($data['adventure_id'] ?? 0),
		(string) ($data['note'] ?? '')
	));
}

if ($action === 'suspend') {
	choosology_restricted_json(choosology_suspend($db, $admin, (string) ($data['user'] ?? ''), (string) ($data['reason'] ?? '')));
}

if ($action === 'unsuspend') {
	choosology_restricted_json(choosology_unsuspend($db, (string) ($data['user'] ?? '')));
}

if ($action === 'set_probation') {
	choosology_restricted_json(choosology_adventure_review_set_probation(
		$db,
		(string) ($data['user'] ?? ''),
		!empty($data['probation'])
	));
}

if ($action === 'save_mascot') {
	choosology_restricted_json(choosology_guide_admin_save_mascot(
		$db,
		is_array($data['mascot'] ?? null) ? $data['mascot'] : array()
	));
}
if ($action === 'save_interaction') {
	choosology_restricted_json(choosology_guide_admin_save_interaction(
		$db,
		is_array($data['interaction'] ?? null) ? $data['interaction'] : array()
	));
}
if ($action === 'delete_mascot') {
	choosology_restricted_json(choosology_guide_admin_delete_mascot(
		$db,
		(string) ($data['key'] ?? '')
	));
}
if ($action === 'delete_interaction') {
	choosology_restricted_json(choosology_guide_admin_delete_interaction(
		$db,
		(string) ($data['key'] ?? '')
	));
}
if ($action === 'reset_mascot') {
	choosology_restricted_json(choosology_guide_admin_reset_mascot(
		$db,
		(string) ($data['key'] ?? '')
	));
}
if ($action === 'reset_interaction') {
	choosology_restricted_json(choosology_guide_admin_reset_interaction(
		$db,
		(string) ($data['key'] ?? '')
	));
}
if ($action === 'preview_interaction') {
	choosology_restricted_json(choosology_guide_admin_preview(
		$db,
		is_array($data['interaction'] ?? null) ? $data['interaction'] : array(),
		(string) ($data['beat_id'] ?? ''),
		(string) ($data['mascot_key'] ?? '')
	));
}
if ($action === 'reset_my_guide_progress') {
	$subject = choosology_guide_subject_key();
	choosology_db_exec($db, 'DELETE FROM guide_progress WHERE subject_key = ?', array($subject));
	choosology_db_exec($db, 'DELETE FROM guide_seen WHERE subject_key = ?', array($subject));
	/* The tour of the side buttons too, from the next visit to Home. */
	$_SESSION['choosology_first_login'] = 1;
	choosology_restricted_json(array('ok' => 1));
}

choosology_restricted_json(array('ok' => 0, 'error' => 'Unknown action.'), 400);
