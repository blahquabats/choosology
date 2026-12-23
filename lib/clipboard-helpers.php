<?php
/**
 * Clipboard + achievement catalog (schema + helpers).
 * Safe to require after connect.php / mysqli is available.
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/degree-helpers.php';

/**
 * Ensure clipboard / achievement tables (and optional adv metrics columns) exist.
 */
function choosology_clipboard_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;

	@mysqli_query(
		$db,
		'CREATE TABLE IF NOT EXISTS clipboard_pad (
			uname varchar(45) NOT NULL,
			body mediumtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (uname)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
	);

	@mysqli_query(
		$db,
		'CREATE TABLE IF NOT EXISTS clipboard_todos (
			id int unsigned NOT NULL AUTO_INCREMENT,
			uname varchar(45) NOT NULL,
			adv_id int unsigned NOT NULL DEFAULT 0,
			screen_id int unsigned NOT NULL DEFAULT 0,
			body varchar(500) NOT NULL,
			done tinyint(1) NOT NULL DEFAULT 0,
			sort_order int NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			done_at datetime DEFAULT NULL,
			PRIMARY KEY (id),
			KEY clipboard_todos_user_done (uname, done),
			KEY clipboard_todos_user_sort (uname, sort_order, id),
			KEY clipboard_todos_user_adv (uname, adv_id, done)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
	);

	/* Per-experiment to-dos (adv_id 0 = the general list); tables made before that gain the column. */
	$todoCols = choosology_db_columns($db, 'clipboard_todos') ?? array();
	if ($todoCols && empty($todoCols['adv_id'])) {
		@mysqli_query($db, 'ALTER TABLE clipboard_todos ADD COLUMN adv_id int unsigned NOT NULL DEFAULT 0 AFTER uname');
		@mysqli_query($db, 'ALTER TABLE clipboard_todos ADD KEY clipboard_todos_user_adv (uname, adv_id, done)');
	}
	/* A to-do on an experiment's list may point at one of its screens (0 = the whole experiment). */
	if ($todoCols && empty($todoCols['screen_id'])) {
		@mysqli_query($db, 'ALTER TABLE clipboard_todos ADD COLUMN screen_id int unsigned NOT NULL DEFAULT 0 AFTER adv_id');
	}

	@mysqli_query(
		$db,
		'CREATE TABLE IF NOT EXISTS clipboard_checklist (
			uname varchar(45) NOT NULL,
			item_key varchar(64) NOT NULL,
			dismissed tinyint(1) NOT NULL DEFAULT 0,
			completed tinyint(1) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY (uname, item_key)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
	);

	@mysqli_query(
		$db,
		'CREATE TABLE IF NOT EXISTS user_achievements (
			id int unsigned NOT NULL AUTO_INCREMENT,
			uname varchar(45) NOT NULL,
			achievement_key varchar(64) NOT NULL,
			earned_at datetime NOT NULL,
			level tinyint unsigned NOT NULL DEFAULT 1,
			level_at datetime DEFAULT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY user_achievements_user_key (uname, achievement_key),
			KEY user_achievements_user (uname)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
	);

	choosology_degree_ensure_schema($db);

	$cols = choosology_db_columns($db, 'advs') ?? array();
	if (empty($cols['play_starts'])) {
		@mysqli_query($db, 'ALTER TABLE advs ADD COLUMN play_starts int unsigned NOT NULL DEFAULT 0');
	}
	if (empty($cols['last_played'])) {
		@mysqli_query($db, 'ALTER TABLE advs ADD COLUMN last_played datetime DEFAULT NULL');
	}

	if (!function_exists('choosology_ensure_ending_finds_table')) {
		require_once __DIR__ . '/ending-helpers.php';
	}
	choosology_ensure_ending_finds_table($db);
}

/**
 * Every Degree, with its levels and any changes made in Admin → Degrees (see lib/degree-helpers.php).
 *
 * @return array<string, array{label:string,blurb:string,group:string,metric:string,levels:array<int,int>,reward:int,images:array<int,string>,built_in:bool,active:bool}>
 */
function choosology_achievement_catalog(?mysqli $db = null): array
{
	if (!function_exists('choosology_datascrip_reward_catalog')) {
		require_once __DIR__ . '/datascrip-helpers.php';
	}
	return choosology_degree_merge(
		choosology_achievement_builtins(),
		choosology_degree_rows($db),
		choosology_datascrip_reward_catalog()['achievements']
	);
}

/**
 * The Degrees that come with the site, each first earned by doing the thing once.
 *
 * @return array<string, array{label:string,blurb:string,group:string}>
 */
function choosology_achievement_builtins(): array
{
	return array(
		'lab_initiate' => array(
			'label' => t('office.degree.lab_initiate'),
			'blurb' => t('office.degree.lab_initiate_blurb'),
			'group' => 'authoring',
		),
		'screenwright' => array(
			'label' => t('office.degree.screenwright'),
			'blurb' => t('office.degree.screenwright_blurb'),
			'group' => 'authoring',
		),
		'field_release' => array(
			'label' => t('office.degree.field_release'),
			'blurb' => t('office.degree.field_release_blurb'),
			'group' => 'authoring',
		),
		'terminal_specimen' => array(
			'label' => t('office.degree.terminal_specimen'),
			'blurb' => t('office.degree.terminal_specimen_blurb'),
			'group' => 'reading',
		),
		'clipboard_clerk' => array(
			'label' => t('office.degree.clipboard_clerk'),
			'blurb' => t('office.degree.clipboard_clerk_blurb'),
			'group' => 'office',
		),
		'scribbler' => array(
			'label' => t('office.degree.scribbler'),
			'blurb' => t('office.degree.scribbler_blurb'),
			'group' => 'office',
		),
		'taskmaster' => array(
			'label' => t('office.degree.taskmaster'),
			'blurb' => t('office.degree.taskmaster_blurb'),
			'group' => 'office',
		),
		'results_analyst' => array(
			'label' => t('office.degree.results_analyst'),
			'blurb' => t('office.degree.results_analyst_blurb'),
			'group' => 'office',
		),
		'orientation_complete' => array(
			'label' => t('office.degree.orientation_complete'),
			'blurb' => t('office.degree.orientation_complete_blurb'),
			'group' => 'office',
		),
	);
}

/**
 * New-user clipboard checklist definitions.
 * auto: condition key checked server-side; completing awards achievement_key.
 *
 * @return list<array{key:string,label:string,hint:string,achievement:string,auto:string}>
 */
function choosology_clipboard_checklist_defs(): array
{
	return array(
		array(
			'key' => 'create_experiment',
			'label' => t('office.check.create_experiment'),
			'hint' => t('office.check.create_experiment_hint'),
			'achievement' => 'lab_initiate',
			'auto' => 'has_adventure',
		),
		array(
			'key' => 'edit_screen',
			'label' => t('office.check.edit_screen'),
			'hint' => t('office.check.edit_screen_hint'),
			'achievement' => 'screenwright',
			'auto' => 'has_screenwright',
		),
		array(
			'key' => 'publish_experiment',
			'label' => t('office.check.publish_experiment'),
			'hint' => t('office.check.publish_experiment_hint'),
			'achievement' => 'field_release',
			'auto' => 'has_public',
		),
		array(
					'key' => 'open_clipboard',
			'label' => t('office.check.open_clipboard'),
			'hint' => t('office.check.open_clipboard_hint'),
			'achievement' => 'clipboard_clerk',
			'auto' => 'visited_clipboard',
		),
		array(
			'key' => 'write_note',
			'label' => t('office.check.write_note'),
			'hint' => t('office.check.write_note_hint'),
			'achievement' => 'scribbler',
			'auto' => 'has_note',
		),
		array(
			'key' => 'add_todo',
			'label' => t('office.check.add_todo'),
			'hint' => t('office.check.add_todo_hint'),
			'achievement' => 'taskmaster',
			'auto' => 'has_todo',
		),
		array(
			'key' => 'review_results',
			'label' => t('office.check.review_results'),
			'hint' => t('office.check.review_results_hint'),
			'achievement' => 'results_analyst',
			'auto' => 'visited_results',
		),
	);
}

/**
 * Award a Degree at a level, or raise a held one to it (a level never goes down). Each level
 * passed pays its DataScrip once. True when something changed.
 */
function choosology_award_achievement(mysqli $db, string $uname, string $key, int $level = 1): bool
{
	$uname = trim($uname);
	$key = trim($key);
	$degree = choosology_achievement_catalog($db)[$key] ?? null;
	if ($uname === '' || $degree === null) {
		return false;
	}
	$level = max(1, min($level, count($degree['levels'])));
	choosology_clipboard_ensure_schema($db);
	$from = 0;
	$changed = choosology_db_exec(
		$db,
		'INSERT IGNORE INTO user_achievements (uname, achievement_key, earned_at, level, level_at) VALUES (?, ?, NOW(), ?, NOW())',
		array($uname, $key, $level)
	) > 0;
	if (!$changed && $level > 1) {
		$from = (int) choosology_db_value($db, 'SELECT level FROM user_achievements WHERE uname = ? AND achievement_key = ?', array($uname, $key));
		/* "level = ?" so two requests arriving together raise it once. */
		$changed = $from > 0 && $from < $level && choosology_db_exec(
			$db,
			'UPDATE user_achievements SET level = ?, level_at = NOW() WHERE uname = ? AND achievement_key = ? AND level = ?',
			array($level, $uname, $key, $from)
		) > 0;
	}
	if (!$changed) {
		return false;
	}
	if (!function_exists('choosology_datascrip_on_achievement')) {
		require_once __DIR__ . '/datascrip-helpers.php';
	}
	for ($l = $from + 1; $l <= $level; $l++) {
		choosology_datascrip_on_achievement($db, $uname, $key, $l);
	}
	if (!function_exists('choosology_office_on_achievement')) {
		require_once __DIR__ . '/office-helpers.php';
	}
	choosology_office_on_achievement($db, $uname, $key);
	return true;
}

/**
 * Every offered Degree (and any retired one the member holds) with where they stand.
 * $progress also counts how they got there and how far along the next level is.
 *
 * @return list<array{key:string,label:string,title:string,blurb:string,group:string,earned_at:?string,level:int,level_at:?string,levels:list<array{level:int,label:string,requirement:string}>,raised:string,fill:array<int,int>,progress:string}>
 */
function choosology_user_achievements(mysqli $db, string $uname, bool $progress = false): array
{
	choosology_clipboard_ensure_schema($db);
	$catalog = choosology_achievement_catalog($db);
	$rows = array();
	foreach (choosology_db_all($db, 'SELECT achievement_key, earned_at, level, level_at FROM user_achievements WHERE uname = ?', array($uname)) as $row) {
		$rows[(string) $row['achievement_key']] = $row;
	}
	$counts = $progress ? choosology_degree_counts($db, $uname, $catalog) : array();
	$out = array();
	foreach ($catalog as $key => $degree) {
		$row = $rows[$key] ?? null;
		if ($row === null && !$degree['active']) {
			continue;
		}
		$level = $row === null ? 0 : max(1, (int) $row['level']);
		$levels = array();
		if (choosology_degree_has_levels($degree, $level)) {
			for ($l = 1; $l <= max($level, count($degree['levels'])); $l++) {
				$levels[] = array('level' => $l, 'label' => choosology_degree_level_label($l), 'requirement' => choosology_degree_requirement($degree, $l));
			}
		}
		$have = (int) ($counts[$degree['metric']] ?? 0);
		/* The bar: one part per level, or a single one for a one-level Degree that counts something. */
		$fill = array();
		if ($progress && ($levels !== array() || choosology_degree_requirement($degree, 1) !== '')) {
			for ($l = 1; $l <= max(1, count($levels)); $l++) {
				$fill[$l] = choosology_degree_fill($degree, $level, $have, $l);
			}
		}
		$out[] = array(
			'key' => (string) $key,
			'label' => $degree['label'],
			'title' => $level > 0 ? choosology_degree_title($degree, $level) : $degree['label'],
			'blurb' => $degree['blurb'],
			'group' => $degree['group'],
			'earned_at' => $row === null ? null : (string) $row['earned_at'],
			'level' => $level,
			'level_at' => $row === null ? null : (string) ($row['level_at'] ?? $row['earned_at']),
			'levels' => $levels,
			'raised' => $progress ? choosology_degree_raised_text($degree, $level, $have) : '',
			'fill' => $fill,
			'progress' => $progress ? choosology_degree_progress_text($degree, $level, $have) : '',
		);
	}
	return $out;
}

function choosology_clipboard_set_checklist_flag(mysqli $db, string $uname, string $itemKey, string $field, int $value): void
{
	if (!in_array($field, array('dismissed', 'completed'), true)) {
		return;
	}
	choosology_clipboard_ensure_schema($db);
	$escU = mysqli_real_escape_string($db, $uname);
	$escK = mysqli_real_escape_string($db, $itemKey);
	$val = $value ? 1 : 0;
	@mysqli_query(
		$db,
		"INSERT INTO clipboard_checklist (uname, item_key, dismissed, completed, updated_at)
		 VALUES ('$escU', '$escK', " . ($field === 'dismissed' ? $val : 0) . ', ' . ($field === 'completed' ? $val : 0) . ", NOW())
		 ON DUPLICATE KEY UPDATE `$field` = $val, updated_at = NOW()"
	);
}

/**
 * Evaluate checklist auto-conditions for a user.
 *
 * @param array<string,bool> $sessionFlags e.g. visited_clipboard, visited_results
 * @return array<string,bool>
 */
function choosology_clipboard_eval_auto(mysqli $db, string $uname, array $sessionFlags = array()): array
{
	choosology_clipboard_ensure_schema($db);
	$escU = mysqli_real_escape_string($db, $uname);

	$hasAdv = false;
	$hasPublic = false;
	$r = mysqli_query($db, "SELECT avail FROM advs WHERE user = '$escU' LIMIT 50");
	if ($r) {
		while ($row = mysqli_fetch_assoc($r)) {
			$hasAdv = true;
			if ((string) ($row['avail'] ?? '') === 'public') {
				$hasPublic = true;
			}
		}
	}

	$hasNote = false;
	$nr = mysqli_query($db, "SELECT LENGTH(TRIM(body)) AS L FROM clipboard_pad WHERE uname = '$escU' LIMIT 1");
	if ($nr && ($nrow = mysqli_fetch_assoc($nr)) && (int) ($nrow['L'] ?? 0) > 0) {
		$hasNote = true;
	}

	$hasTodo = false;
	$tr = mysqli_query($db, "SELECT id FROM clipboard_todos WHERE uname = '$escU' LIMIT 1");
	if ($tr && mysqli_num_rows($tr) > 0) {
		$hasTodo = true;
	}

	$hasScreenwright = false;
	$ar = mysqli_query($db, "SELECT achievement_key FROM user_achievements WHERE uname = '$escU' AND achievement_key = 'screenwright' LIMIT 1");
	if ($ar && mysqli_num_rows($ar) > 0) {
		$hasScreenwright = true;
	}

	return array(
		'has_adventure' => $hasAdv,
		'has_public' => $hasPublic,
		'has_note' => $hasNote,
		'has_todo' => $hasTodo,
		'has_screenwright' => $hasScreenwright,
		'visited_clipboard' => !empty($sessionFlags['visited_clipboard']),
		'visited_results' => !empty($sessionFlags['visited_results']),
	);
}

/**
 * Evaluate auto conditions and complete checklist items + award achievements.
 *
 * @param array<string,bool> $sessionFlags e.g. visited_clipboard, visited_results
 * @return list<string> newly completed item keys
 */
function choosology_clipboard_sync_checklist(mysqli $db, string $uname, array $sessionFlags = array()): array
{
	choosology_clipboard_ensure_schema($db);
	$escU = mysqli_real_escape_string($db, $uname);
	$completedNow = array();
	$autoMap = choosology_clipboard_eval_auto($db, $uname, $sessionFlags);

	$state = array();
	$sr = mysqli_query($db, "SELECT item_key, dismissed, completed FROM clipboard_checklist WHERE uname = '$escU'");
	if ($sr) {
		while ($row = mysqli_fetch_assoc($sr)) {
			$state[(string) $row['item_key']] = array(
				'dismissed' => (int) ($row['dismissed'] ?? 0) === 1,
				'completed' => (int) ($row['completed'] ?? 0) === 1,
			);
		}
	}

	foreach (choosology_clipboard_checklist_defs() as $def) {
		$key = $def['key'];
		$st = $state[$key] ?? array('dismissed' => false, 'completed' => false);
		if ($st['completed'] || $st['dismissed']) {
			continue;
		}
		$auto = $def['auto'];
		if (!empty($autoMap[$auto])) {
			choosology_clipboard_set_checklist_flag($db, $uname, $key, 'completed', 1);
			choosology_award_achievement($db, $uname, $def['achievement']);
			$completedNow[] = $key;
		}
	}

	return $completedNow;
}

/**
 * @return array{body:string,updated_at:?string}
 */
function choosology_clipboard_get_pad(mysqli $db, string $uname): array
{
	choosology_clipboard_ensure_schema($db);
	$escU = mysqli_real_escape_string($db, $uname);
	$r = mysqli_query($db, "SELECT body, updated_at FROM clipboard_pad WHERE uname = '$escU' LIMIT 1");
	if ($r && ($row = mysqli_fetch_assoc($r))) {
		return array(
			'body' => (string) ($row['body'] ?? ''),
			'updated_at' => (string) ($row['updated_at'] ?? ''),
		);
	}
	return array('body' => '', 'updated_at' => null);
}

function choosology_clipboard_save_pad(mysqli $db, string $uname, string $body): bool
{
	choosology_clipboard_ensure_schema($db);
	if (strlen($body) > 50000) {
		$body = substr($body, 0, 50000);
	}
	$escU = mysqli_real_escape_string($db, $uname);
	$escB = mysqli_real_escape_string($db, $body);
	$ok = mysqli_query(
		$db,
		"INSERT INTO clipboard_pad (uname, body, updated_at) VALUES ('$escU', '$escB', NOW())
		 ON DUPLICATE KEY UPDATE body = VALUES(body), updated_at = NOW()"
	);
	if ($ok && trim($body) !== '') {
		choosology_award_achievement($db, $uname, 'scribbler');
		choosology_clipboard_set_checklist_flag($db, $uname, 'write_note', 'completed', 1);
	}
	return (bool) $ok;
}

/** Longest to-do, in characters (the column holds 500). */
const CHOOSOLOGY_TODO_MAX_CHARS = 500;

/** Most to-dos one list call returns. */
const CHOOSOLOGY_TODO_LIST_LIMIT = 200;

/** A stored title as plain text for the to-do lists ('' when it has none). */
function choosology_clipboard_plain_title(string $stored): string
{
	return choosology_title_text($stored);
}

/**
 * Pure: a to-do as typed, trimmed and cut to the column size ('' when empty).
 */
function choosology_clipboard_todo_body(string $body): string
{
	$body = trim(preg_replace('/\s+/u', ' ', $body) ?? $body);
	if ($body === '') {
		return '';
	}
	if (function_exists('mb_substr')) {
		return mb_substr($body, 0, CHOOSOLOGY_TODO_MAX_CHARS, 'UTF-8');
	}
	return substr($body, 0, CHOOSOLOGY_TODO_MAX_CHARS);
}

/**
 * The member's to-dos, open ones first. $advId null lists every list; 0 the
 * general list; a story id that story's list. A to-do whose experiment is gone
 * (deleted, or no longer the member's) shows on the general list, so nothing
 * written down is lost.
 *
 * @return list<array{id:int,adv_id:int,title:string,screen_id:int,screen_name:string,body:string,done:bool,created_at:string,done_at:?string}>
 */
function choosology_clipboard_list_todos(mysqli $db, string $uname, ?int $advId = null): array
{
	choosology_clipboard_ensure_schema($db);
	$rows = choosology_db_all(
		$db,
		"SELECT t.id, t.adv_id, t.screen_id, t.body, t.done, t.created_at, t.done_at, a.id AS live_adv, a.title,
			s.id AS live_screen, s.name AS screen_name
		 FROM clipboard_todos t
		 LEFT JOIN advs a ON a.id = t.adv_id AND a.user = t.uname AND a.avail <> 'removed'
		 LEFT JOIN advscreens s ON s.id = t.screen_id AND s.advused = CAST(t.adv_id AS CHAR) AND IFNULL(s.deleted, 0) <> 1
		 WHERE t.uname = ?
		 ORDER BY t.done ASC, t.sort_order ASC, t.id ASC
		 LIMIT ?",
		array($uname, CHOOSOLOGY_TODO_LIST_LIMIT)
	);
	$out = array();
	foreach ($rows as $row) {
		$adv = $row['live_adv'] !== null ? (int) $row['live_adv'] : 0;
		if ($advId !== null && $adv !== $advId) {
			continue;
		}
		$doneAt = $row['done_at'] ?? null;
		/* A screen that was deleted (or never belonged to the list's experiment) no longer counts. */
		$screen = ($adv > 0 && $row['live_screen'] !== null) ? (int) $row['live_screen'] : 0;
		$out[] = array(
			'id' => (int) ($row['id'] ?? 0),
			'adv_id' => $adv,
			'title' => $adv > 0 ? choosology_clipboard_plain_title((string) ($row['title'] ?? '')) : '',
			'screen_id' => $screen,
			'screen_name' => $screen > 0 ? choosology_clipboard_screen_name((string) ($row['screen_name'] ?? '')) : '',
			'body' => (string) ($row['body'] ?? ''),
			'done' => (int) ($row['done'] ?? 0) === 1,
			'created_at' => (string) ($row['created_at'] ?? ''),
			'done_at' => ($doneAt !== null && $doneAt !== '') ? (string) $doneAt : null,
		);
	}
	return $out;
}

/**
 * Pure: to-dos grouped into lists for the Clipboard. The general list comes
 * first, then each experiment's list in the order its first to-do appears
 * (open work first, as the rows arrive). $currentAdv's list moves to the very
 * front and is included even when empty, so the editor's experiment always has
 * a place to add to.
 *
 * @param list<array{id:int,adv_id:int,title:string,body:string,done:bool}> $todos
 * @return list<array{adv_id:int,title:string,current:bool,open:int,todos:list<array>}>
 */
function choosology_clipboard_todo_groups(array $todos, int $currentAdv = 0, string $currentTitle = ''): array
{
	$groups = array();
	$order = array();
	foreach ($todos as $todo) {
		$adv = (int) ($todo['adv_id'] ?? 0);
		if (!isset($groups[$adv])) {
			$groups[$adv] = array(
				'adv_id' => $adv,
				'title' => $adv > 0 ? (string) ($todo['title'] ?? '') : '',
				'current' => false,
				'open' => 0,
				'todos' => array(),
			);
			$order[] = $adv;
		}
		$groups[$adv]['todos'][] = $todo;
		if (empty($todo['done'])) {
			$groups[$adv]['open']++;
		}
	}
	if ($currentAdv > 0 && !isset($groups[$currentAdv])) {
		$groups[$currentAdv] = array(
			'adv_id' => $currentAdv,
			'title' => $currentTitle,
			'current' => false,
			'open' => 0,
			'todos' => array(),
		);
		$order[] = $currentAdv;
	}
	/* General list first, then experiments; the current experiment ahead of everything. */
	usort($order, static function (int $a, int $b) use ($order, $currentAdv): int {
		$rank = static function (int $id) use ($order, $currentAdv): array {
			if ($currentAdv > 0 && $id === $currentAdv) {
				return array(0, 0);
			}
			return array($id === 0 ? 1 : 2, (int) array_search($id, $order, true));
		};
		return $rank($a) <=> $rank($b);
	});
	$out = array();
	foreach ($order as $adv) {
		$g = $groups[$adv];
		$g['current'] = $currentAdv > 0 && $adv === $currentAdv;
		$out[] = $g;
	}
	return $out;
}

/**
 * Experiments a member can file a to-do under (their own, most recently edited first).
 *
 * @return list<array{id:int,title:string}>
 */
function choosology_clipboard_todo_targets(mysqli $db, string $uname, int $limit = 30): array
{
	$rows = choosology_db_all(
		$db,
		"SELECT id, title FROM advs WHERE user = ? AND avail <> 'removed' ORDER BY edited DESC, id DESC LIMIT ?",
		array($uname, max(1, min(100, $limit)))
	);
	$out = array();
	foreach ($rows as $row) {
		$out[] = array(
			'id' => (int) $row['id'],
			'title' => choosology_clipboard_plain_title((string) ($row['title'] ?? '')),
		);
	}
	return $out;
}

/** The plain title of one of the member's experiments, or null when it isn't theirs. */
function choosology_clipboard_owned_adv_title(mysqli $db, string $uname, int $advId): ?string
{
	if ($advId < 1) {
		return null;
	}
	$row = choosology_db_one(
		$db,
		"SELECT title FROM advs WHERE id = ? AND user = ? AND avail <> 'removed' LIMIT 1",
		array($advId, $uname)
	);
	return $row === null ? null : choosology_clipboard_plain_title((string) ($row['title'] ?? ''));
}

/** A stored screen name as plain text ('' when it has none). */
function choosology_clipboard_screen_name(string $stored): string
{
	return trim(html_entity_decode(strip_tags($stored), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/**
 * The screens of one of the member's experiments a to-do can point at, starting
 * screen first, then in the order they were made. Empty when it isn't theirs.
 *
 * @return list<array{id:int,name:string,start:bool}>
 */
function choosology_clipboard_adv_screens(mysqli $db, string $uname, int $advId): array
{
	$adv = $advId > 0
		? choosology_db_one($db, "SELECT `begin` FROM advs WHERE id = ? AND user = ? AND avail <> 'removed' LIMIT 1", array($advId, $uname))
		: null;
	if ($adv === null) {
		return array();
	}
	$begin = (int) ($adv['begin'] ?? 0);
	$rows = choosology_db_all(
		$db,
		'SELECT id, name FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) <> 1 ORDER BY (id = ?) DESC, id ASC LIMIT 500',
		array((string) $advId, $begin)
	);
	$out = array();
	foreach ($rows as $row) {
		$out[] = array(
			'id' => (int) $row['id'],
			'name' => choosology_clipboard_screen_name((string) ($row['name'] ?? '')),
			'start' => $begin > 0 && (int) $row['id'] === $begin,
		);
	}
	return $out;
}

/** Whether a screen belongs to an experiment and hasn't been deleted. */
function choosology_clipboard_screen_in_adv(mysqli $db, int $advId, int $screenId): bool
{
	if ($advId < 1 || $screenId < 1) {
		return false;
	}
	return choosology_db_one(
		$db,
		'SELECT id FROM advscreens WHERE id = ? AND advused = ? AND IFNULL(deleted, 0) <> 1 LIMIT 1',
		array($screenId, (string) $advId)
	) !== null;
}

/**
 * Open to-dos per experiment for the member: story id => count.
 *
 * @return array<int,int>
 */
function choosology_clipboard_open_todo_counts(mysqli $db, string $uname): array
{
	choosology_clipboard_ensure_schema($db);
	$rows = choosology_db_all(
		$db,
		'SELECT adv_id, COUNT(*) AS c FROM clipboard_todos WHERE uname = ? AND done = 0 AND adv_id > 0 GROUP BY adv_id',
		array($uname)
	);
	$out = array();
	foreach ($rows as $row) {
		$out[(int) $row['adv_id']] = (int) $row['c'];
	}
	return $out;
}

/**
 * Add a to-do. $advId 0 files it on the general list; otherwise the experiment
 * must be the member's. Returns the new id, or 0.
 */
function choosology_clipboard_add_todo(mysqli $db, string $uname, string $body, int $advId = 0, int $screenId = 0): int
{
	$body = choosology_clipboard_todo_body($body);
	if ($body === '' || $advId < 0) {
		return 0;
	}
	choosology_clipboard_ensure_schema($db);
	if ($advId > 0 && choosology_clipboard_owned_adv_title($db, $uname, $advId) === null) {
		return 0;
	}
	/* A screen that isn't this experiment's (or was just deleted) files the to-do for the whole experiment. */
	if (!choosology_clipboard_screen_in_adv($db, $advId, $screenId)) {
		$screenId = 0;
	}
	$n = choosology_db_exec(
		$db,
		'INSERT INTO clipboard_todos (uname, adv_id, screen_id, body, done, sort_order, created_at) VALUES (?, ?, ?, ?, 0, 0, NOW())',
		array($uname, $advId, $screenId, $body)
	);
	if ($n < 1) {
		return 0;
	}
	$id = choosology_db_insert_id();
	choosology_award_achievement($db, $uname, 'taskmaster');
	choosology_clipboard_set_checklist_flag($db, $uname, 'add_todo', 'completed', 1);
	return $id;
}

/**
 * Change a to-do's text, and its screen when $screenId is given (0 = the whole
 * experiment). The screen must belong to the to-do's experiment.
 */
function choosology_clipboard_edit_todo(mysqli $db, string $uname, int $id, string $body, ?int $screenId = null): bool
{
	$body = choosology_clipboard_todo_body($body);
	if ($id < 1 || $body === '') {
		return false;
	}
	choosology_clipboard_ensure_schema($db);
	$row = choosology_db_one($db, 'SELECT adv_id FROM clipboard_todos WHERE id = ? AND uname = ? LIMIT 1', array($id, $uname));
	if ($row === null) {
		return false;
	}
	if ($screenId === null) {
		return choosology_db_exec($db, 'UPDATE clipboard_todos SET body = ? WHERE id = ? AND uname = ? LIMIT 1', array($body, $id, $uname)) >= 0;
	}
	if (!choosology_clipboard_screen_in_adv($db, (int) $row['adv_id'], $screenId)) {
		$screenId = 0;
	}
	return choosology_db_exec(
		$db,
		'UPDATE clipboard_todos SET body = ?, screen_id = ? WHERE id = ? AND uname = ? LIMIT 1',
		array($body, $screenId, $id, $uname)
	) >= 0;
}

function choosology_clipboard_set_todo_done(mysqli $db, string $uname, int $id, bool $done): bool
{
	if ($id < 1) {
		return false;
	}
	choosology_clipboard_ensure_schema($db);
	$sql = $done
		? 'UPDATE clipboard_todos SET done = 1, done_at = NOW() WHERE id = ? AND uname = ? LIMIT 1'
		: 'UPDATE clipboard_todos SET done = 0, done_at = NULL WHERE id = ? AND uname = ? LIMIT 1';
	return choosology_db_exec($db, $sql, array($id, $uname)) > 0;
}

function choosology_clipboard_delete_todo(mysqli $db, string $uname, int $id): bool
{
	if ($id < 1) {
		return false;
	}
	choosology_clipboard_ensure_schema($db);
	return choosology_db_exec($db, 'DELETE FROM clipboard_todos WHERE id = ? AND uname = ? LIMIT 1', array($id, $uname)) > 0;
}

/**
 * Title HTML for the clipboard. Uses decode() with tags kept, the same call
 * Classic home featured titles use, so stored font markup renders.
 */
function choosology_clipboard_title_html(string $stored): string
{
	$html = choosology_title_html($stored);
	return trim(strip_tags($html)) === '' ? 'Untitled' : $html;
}

/**
 * @return array{id:int,title:string,edited:?string}|null
 */
function choosology_clipboard_last_edited_adv(mysqli $db, string $uname): ?array
{
	$escU = mysqli_real_escape_string($db, $uname);
	$r = mysqli_query(
		$db,
		"SELECT id, title, edited FROM advs WHERE user = '$escU' ORDER BY edited DESC, id DESC LIMIT 1"
	);
	if (!$r || !($row = mysqli_fetch_assoc($r))) {
		return null;
	}
	return array(
		'id' => (int) ($row['id'] ?? 0),
		'title' => choosology_clipboard_title_html((string) ($row['title'] ?? '')),
		'edited' => (string) ($row['edited'] ?? ''),
	);
}

/**
 * @return list<array<string,mixed>>
 */
function choosology_clipboard_experiment_metrics(mysqli $db, string $uname): array
{
	choosology_clipboard_ensure_schema($db);
	require_once __DIR__ . '/story-metrics.php';
	choosology_story_words_fill($db, $uname);
	$escU = mysqli_real_escape_string($db, $uname);
	$rows = array();
	$r = mysqli_query(
		$db,
		"SELECT id, title, avail, rating, edited, published, play_starts, last_played, totalwordcount
		 FROM advs WHERE user = '$escU' ORDER BY edited DESC, id DESC LIMIT 100"
	);
	if (!$r) {
		return $rows;
	}
	while ($adv = mysqli_fetch_assoc($r)) {
		$advid = (int) ($adv['id'] ?? 0);
		$screens = 0;
		$sr = mysqli_query(
			$db,
			"SELECT COUNT(*) AS c FROM advscreens WHERE advused = '$advid' AND IFNULL(deleted,0) NOT IN (1,'1')"
		);
		if ($sr && ($srow = mysqli_fetch_assoc($sr))) {
			$screens = (int) ($srow['c'] ?? 0);
		}
		$comments = 0;
		$cr = mysqli_query(
			$db,
			"SELECT COUNT(*) AS c FROM comments WHERE whichboard = 'adv$advid'"
		);
		if ($cr && ($crow = mysqli_fetch_assoc($cr))) {
			$comments = (int) ($crow['c'] ?? 0);
		}
		$endingFinds = 0;
		try {
			$er = mysqli_query(
				$db,
				"SELECT COUNT(*) AS c FROM ending_finds ef WHERE ef.adv = $advid AND " . choosology_not_author_sql('ef', 'uname')
			);
			if ($er && ($erow = mysqli_fetch_assoc($er))) {
				$endingFinds = (int) ($erow['c'] ?? 0);
			}
		} catch (Throwable $e) {
			$endingFinds = 0;
		}
		$ratings = 0;
		$rr = @mysqli_query($db, "SELECT COUNT(*) AS c FROM ratings r WHERE r.adv = $advid AND " . choosology_not_author_sql('r', 'who'));
		if ($rr && ($rrow = mysqli_fetch_assoc($rr))) {
			$ratings = (int) ($rrow['c'] ?? 0);
		}
		$rows[] = array(
			'id' => $advid,
			'title' => choosology_clipboard_title_html((string) ($adv['title'] ?? '')),
			'avail' => (string) ($adv['avail'] ?? 'none'),
			'rating' => (string) ($adv['rating'] ?? 'NA'),
			'rating_count' => $ratings,
			'edited' => (string) ($adv['edited'] ?? ''),
			'published' => (string) ($adv['published'] ?? ''),
			'play_starts' => (int) ($adv['play_starts'] ?? 0),
			'last_played' => (string) ($adv['last_played'] ?? ''),
			'wordcount' => (int) ($adv['totalwordcount'] ?? 0),
			'screens' => $screens,
			'comments' => $comments,
			'ending_finds' => $endingFinds,
		);
	}
	return $rows;
}

function choosology_adv_record_play_start(mysqli $db, int $advid): void
{
	if ($advid < 1) {
		return;
	}
	choosology_clipboard_ensure_schema($db);
	@mysqli_query(
		$db,
		"UPDATE advs SET play_starts = play_starts + 1, last_played = NOW() WHERE id = $advid LIMIT 1"
	);
	/* Daily play DataScrip for signed-in researchers. */
	if (!empty($_SESSION['user'])) {
		if (!function_exists('choosology_datascrip_try_daily_play')) {
			require_once __DIR__ . '/datascrip-helpers.php';
		}
		choosology_datascrip_try_daily_play($db, (string) $_SESSION['user']);
	}
}

function choosology_adv_touch_edited(mysqli $db, int $advid, string $owner): void
{
	if ($advid < 1 || $owner === '') {
		return;
	}
	$escU = mysqli_real_escape_string($db, $owner);
	@mysqli_query($db, "UPDATE advs SET edited = NOW() WHERE id = $advid AND user = '$escU' LIMIT 1");
	/* Its screens just changed, so its saved word count (binder thickness, Results) does too. */
	require_once __DIR__ . '/story-metrics.php';
	choosology_story_words_update($db, $advid);
}

/** Whether every checklist item is dismissed (the checklist is then hidden for good). */
function choosology_clipboard_checklist_cleared(array $checklist): bool
{
	if (!$checklist) {
		return false;
	}
	foreach ($checklist as $item) {
		if (empty($item['dismissed'])) {
			return false;
		}
	}
	return true;
}

/**
 * Unpublished experiments (not public, restricted or removed), most recently edited first:
 * what the Clipboard leads with, each with a way back into the editor.
 *
 * @return list<array{id:int,title:string,edited:string}>
 */
function choosology_clipboard_in_progress(mysqli $db, string $uname, int $limit = 5): array
{
	$escU = mysqli_real_escape_string($db, $uname);
	$limit = max(1, min(20, $limit));
	$r = mysqli_query(
		$db,
		"SELECT id, title, edited FROM advs
		 WHERE user = '$escU' AND avail NOT IN ('public', 'restricted', 'removed')
		 ORDER BY edited DESC, id DESC LIMIT $limit"
	);
	$out = array();
	$counts = choosology_clipboard_open_todo_counts($db, $uname);
	while ($r && ($row = mysqli_fetch_assoc($r))) {
		$out[] = array(
			'id' => (int) $row['id'],
			'title' => choosology_clipboard_title_html((string) ($row['title'] ?? '')),
			'edited' => nicedatetime((string) ($row['edited'] ?? ''), 'date'),
			'todo_open' => $counts[(int) $row['id']] ?? 0,
		);
	}
	return $out;
}

/**
 * Editor changes worth a refresher for members returning after a while, newest first.
 * Add a line here when the editor changes in a way a returning author should know about
 * (its wording goes in lang/en/office.json as office.editor_change.<name>).
 *
 * @return list<array{date:string,text:string}>
 */
function choosology_editor_changes(): array
{
	return array(
		array('date' => '2026-12-22', 'text' => t('office.editor_change.delete_undo')),
		array('date' => '2026-12-22', 'text' => t('office.editor_change.empty_screens')),
		array('date' => '2026-12-21', 'text' => t('office.editor_change.todos')),
		array('date' => '2026-12-19', 'text' => t('office.editor_change.add_choice_screen')),
		array('date' => '2026-12-19', 'text' => t('office.editor_change.panels')),
		array('date' => '2026-12-19', 'text' => t('office.editor_change.colours')),
		array('date' => '2026-12-13', 'text' => t('office.editor_change.preview')),
		array('date' => '2026-12-13', 'text' => t('office.editor_change.blind')),
		array('date' => '2026-12-12', 'text' => t('office.editor_change.autosave')),
		array('date' => '2026-12-12', 'text' => t('office.editor_change.undo')),
		array('date' => '2026-12-12', 'text' => t('office.editor_change.structures')),
		array('date' => '2026-12-12', 'text' => t('office.editor_change.instant_save')),
	);
}

/**
 * Editor changes made after $since ('Y-m-d H:i:s').
 *
 * @return list<string>
 */
function choosology_editor_changes_since(string $since): array
{
	$sinceTs = strtotime($since);
	$out = array();
	foreach (choosology_editor_changes() as $c) {
		$ts = strtotime($c['date'] . ' 00:00:00');
		if ($sinceTs === false || ($ts !== false && $ts > $sinceTs)) {
			$out[] = $c['text'];
		}
	}
	return $out;
}

/**
 * "Since your last visit": new comments and ratings on the member's experiments (from
 * other people), lab notes posted, and editor changes, all after $since.
 *
 * @return array{since:string,away_days:int,comments:list<array{id:int,title:string,count:int}>,ratings:list<array{id:int,title:string,count:int}>,notes:list<array{id:int,headline:string}>,editor:list<string>}
 */
function choosology_clipboard_since_visit(mysqli $db, string $uname, string $since): array
{
	$escU = mysqli_real_escape_string($db, $uname);
	$escS = mysqli_real_escape_string($db, $since);
	$sinceTs = strtotime($since);
	$out = array(
		'since' => nicedatetime($since, 'date'),
		'away_days' => $sinceTs ? (int) floor((time() - $sinceTs) / 86400) : 0,
		'comments' => array(),
		'ratings' => array(),
		'notes' => array(),
		'editor' => choosology_editor_changes_since($since),
	);
	$r = mysqli_query(
		$db,
		"SELECT a.id, a.title, COUNT(*) AS c FROM comments c
		 INNER JOIN advs a ON c.whichboard = CONCAT('adv', a.id)
		 WHERE a.user = '$escU' AND c.author <> a.user AND c.`date` > '$escS'
		 GROUP BY a.id, a.title ORDER BY c DESC, a.id DESC LIMIT 5"
	);
	while ($r && ($row = mysqli_fetch_assoc($r))) {
		$out['comments'][] = array('id' => (int) $row['id'], 'title' => choosology_clipboard_title_html((string) $row['title']), 'count' => (int) $row['c']);
	}
	if (!function_exists('choosology_rating_ensure_schema')) {
		require_once __DIR__ . '/rating-helpers.php';
	}
	choosology_rating_ensure_schema($db);
	$r = mysqli_query(
		$db,
		"SELECT a.id, a.title, COUNT(*) AS c FROM ratings r
		 INNER JOIN advs a ON a.id = r.adv
		 WHERE a.user = '$escU' AND r.who <> a.user AND r.rated_at > '$escS'
		 GROUP BY a.id, a.title ORDER BY c DESC, a.id DESC LIMIT 5"
	);
	while ($r && ($row = mysqli_fetch_assoc($r))) {
		$out['ratings'][] = array('id' => (int) $row['id'], 'title' => choosology_clipboard_title_html((string) $row['title']), 'count' => (int) $row['c']);
	}
	$r = mysqli_query($db, "SELECT id, headline FROM news WHERE whenposted > '$escS' ORDER BY whenposted DESC LIMIT 3");
	while ($r && ($row = mysqli_fetch_assoc($r))) {
		$out['notes'][] = array('id' => (int) $row['id'], 'headline' => trim(strip_tags(html_entity_decode((string) $row['headline'], ENT_QUOTES, 'UTF-8'))));
	}
	return $out;
}
