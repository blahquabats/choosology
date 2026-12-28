<?php
declare(strict_types=1);

/**
 * The one place that changes the database's structure. Loaded only when something is due
 * (lib/schema.php) and by scripts/upgrade_database.php.
 *
 * To add a table, column or index, add a line to choosology_schema_tables(): whatever is
 * missing is added, nothing is ever removed. A changed line does not change an existing
 * column; that, and anything about the rows themselves, goes in choosology_schema_changes(),
 * written so that running it again does nothing.
 *
 * New columns need a default (or NULL), so the code that is live while the upgrade runs
 * keeps working.
 */

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/db-helpers.php';

/** Seconds before a request tries again after an upgrade that failed. */
const CHOOSOLOGY_SCHEMA_RETRY = 60;

/**
 * Table => its columns and keys, one per line, as in CREATE TABLE. Tables marked with
 * 'choosology-schema.sql' below exist already; only what was added to them is listed.
 *
 * @return array<string,string>
 */
function choosology_schema_tables(): array
{
	return array(
		/* ---- Added to tables from choosology-schema.sql ---- */
		'advs' => "
			digest_notify varchar(16) NOT NULL DEFAULT 'off'
			digest_last_sent datetime NULL DEFAULT NULL
			review_status varchar(16) NOT NULL DEFAULT 'none'
			review_hold tinyint(1) NOT NULL DEFAULT 0
			restricted_mark tinyint(1) NOT NULL DEFAULT 0
			rereview_at datetime NULL DEFAULT NULL
			takedown_at datetime NULL DEFAULT NULL
			takedown_note varchar(500) NOT NULL DEFAULT ''
			content_flags varchar(255) NOT NULL DEFAULT ''
			content_labels varchar(255) NOT NULL DEFAULT ''
			labels_stated varchar(8) NOT NULL DEFAULT ''
			labels_at datetime NULL DEFAULT NULL
			labels_by varchar(45) NOT NULL DEFAULT ''
			labels_suggested varchar(255) NOT NULL DEFAULT ''
			publish_check text NULL
			featured tinyint(1) NOT NULL DEFAULT 0
			featured_at datetime NULL DEFAULT NULL
			featured_hash char(40) NOT NULL DEFAULT ''
			choice_blind tinyint(1) NOT NULL DEFAULT 1
			play_starts int unsigned NOT NULL DEFAULT 0
			last_played datetime NULL DEFAULT NULL
			followers_notified datetime NULL DEFAULT NULL
			read_words_total int NULL DEFAULT NULL
			read_words_play int NULL DEFAULT NULL
			read_endings int NULL DEFAULT NULL
			read_measured_at datetime NULL DEFAULT NULL
			words_counted_at datetime NULL DEFAULT NULL
			shelf_pos int NULL DEFAULT NULL
			shelf_color varchar(7) NULL DEFAULT NULL
			share_key char(20) NULL DEFAULT NULL
			UNIQUE KEY advs_share_key (share_key)
			KEY idx_advs_featured (featured, featured_at)",
		'users' => "
			newsletter tinyint(1) NOT NULL DEFAULT 0
			welcome_pending tinyint(1) NOT NULL DEFAULT 0
			probation tinyint(1) NOT NULL DEFAULT 0
			suspended_at datetime NULL DEFAULT NULL
			suspended_by varchar(45) NOT NULL DEFAULT ''
			suspended_reason varchar(500) NOT NULL DEFAULT ''
			reset_token varchar(64) NULL DEFAULT NULL
			reset_expires datetime NULL DEFAULT NULL
			date_format varchar(8) NOT NULL DEFAULT 'mdy'
			ui_mode varchar(16) NOT NULL DEFAULT 'classic'
			guide_enabled tinyint(1) NOT NULL DEFAULT 1
			office_open tinyint(1) NOT NULL DEFAULT 0
			color_theme varchar(10) NOT NULL DEFAULT ''
			prev_login datetime NULL DEFAULT NULL
			clipboard_auto tinyint(1) NOT NULL DEFAULT 1
			awards_seen_at datetime NULL DEFAULT NULL
			label_prefs varchar(400) NULL DEFAULT NULL
			shelf_sort varchar(10) NOT NULL DEFAULT 'edited'
			bulletin_prefs varchar(64) NOT NULL DEFAULT 'activity,drafts,notes,picks'
			bulletin_freq varchar(16) NOT NULL DEFAULT 'biweekly'
			bulletin_last_sent datetime NULL DEFAULT NULL
			bulletin_token char(32) NULL DEFAULT NULL
			UNIQUE KEY users_name (name)
			KEY users_email (email)",
		'ratings' => "
			anon_key char(32) NULL DEFAULT NULL
			rated_at datetime NULL DEFAULT NULL
			KEY ratings_adv_anon (adv, anon_key)
			KEY ratings_who (who)
			KEY ratings_owner (owner)",
		'comments' => "
			removed tinyint(1) NOT NULL DEFAULT 0
			parent int unsigned NOT NULL DEFAULT 0
			KEY comments_parent (parent)
			KEY comments_board (whichboard, date)
			KEY comments_author (author)",
		'messages' => "
			KEY messages_to (to_user, seen)",
		'oven' => "
			KEY oven_user (user)",
		'pics' => "
			KEY pics_user (user)",

		/* ---- The site's own tables ---- */
		/* What the site remembers about this database: 'schema' is what was last applied. */
		'site_state' => "
			name varchar(64) NOT NULL
			value text NOT NULL
			updated_at datetime NOT NULL
			PRIMARY KEY (name)",
		'signin_failures' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			ident char(64) NOT NULL
			ip varchar(45) NOT NULL DEFAULT ''
			failed_at datetime NOT NULL
			PRIMARY KEY (id)
			KEY ident_time (ident, failed_at)
			KEY ip_time (ip, failed_at)",
		'ending_finds' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			uname varchar(45) NOT NULL
			adv int unsigned NOT NULL
			screen int unsigned NOT NULL
			found_at datetime NOT NULL
			PRIMARY KEY (id)
			UNIQUE KEY ending_finds_user_adv_screen (uname, adv, screen)
			KEY ending_finds_adv_user (adv, uname)",
		/* The Experiment of the Day each day showed (lib/daily-adventure.php). */
		'daily_adventures' => "
			day date NOT NULL
			adv int unsigned NOT NULL
			PRIMARY KEY (day)
			KEY daily_adventures_adv (adv)",
		'career_follows' => "
			follower varchar(45) NOT NULL
			followed varchar(45) NOT NULL
			created_at datetime NOT NULL
			PRIMARY KEY (follower, followed)
			KEY followed (followed)",
		'label_reports' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			adv int unsigned NOT NULL
			label varchar(24) NOT NULL
			reader varchar(45) NOT NULL
			screen int unsigned NULL DEFAULT NULL
			status varchar(12) NOT NULL DEFAULT 'open'
			created_at datetime NOT NULL
			decided_at datetime NULL DEFAULT NULL
			decided_by varchar(45) NOT NULL DEFAULT ''
			PRIMARY KEY (id)
			UNIQUE KEY one_each (adv, label, reader)
			KEY status (status)
			KEY reader (reader, created_at)",
		'story_reports' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			adv int unsigned NOT NULL
			title varchar(255) NOT NULL DEFAULT ''
			author varchar(45) NOT NULL DEFAULT ''
			reader varchar(45) NOT NULL
			screen int unsigned NULL DEFAULT NULL
			note varchar(500) NOT NULL DEFAULT ''
			status varchar(12) NOT NULL DEFAULT 'open'
			created_at datetime NOT NULL
			decided_at datetime NULL DEFAULT NULL
			decided_by varchar(45) NOT NULL DEFAULT ''
			PRIMARY KEY (id)
			KEY adv (adv, status)
			KEY status (status)
			KEY reader (reader, created_at)",
		'comment_reports' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			comment_id int unsigned NOT NULL
			board varchar(45) NOT NULL DEFAULT ''
			author varchar(45) NOT NULL DEFAULT ''
			words text NOT NULL
			reader varchar(45) NOT NULL
			note varchar(500) NOT NULL DEFAULT ''
			status varchar(12) NOT NULL DEFAULT 'open'
			created_at datetime NOT NULL
			decided_at datetime NULL DEFAULT NULL
			decided_by varchar(45) NOT NULL DEFAULT ''
			PRIMARY KEY (id)
			KEY comment_id (comment_id, status)
			KEY status (status)
			KEY author (author)
			KEY reader (reader, created_at)",
		'clipboard_pad' => "
			uname varchar(45) NOT NULL
			body mediumtext NOT NULL
			updated_at datetime NOT NULL
			PRIMARY KEY (uname)",
		/* adv_id 0 = the general list; screen_id 0 = the whole experiment. */
		'clipboard_todos' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			uname varchar(45) NOT NULL
			adv_id int unsigned NOT NULL DEFAULT 0
			screen_id int unsigned NOT NULL DEFAULT 0
			body varchar(500) NOT NULL
			done tinyint(1) NOT NULL DEFAULT 0
			sort_order int NOT NULL DEFAULT 0
			created_at datetime NOT NULL
			done_at datetime NULL DEFAULT NULL
			PRIMARY KEY (id)
			KEY clipboard_todos_user_done (uname, done)
			KEY clipboard_todos_user_sort (uname, sort_order, id)
			KEY clipboard_todos_user_adv (uname, adv_id, done)",
		'clipboard_checklist' => "
			uname varchar(45) NOT NULL
			item_key varchar(64) NOT NULL
			dismissed tinyint(1) NOT NULL DEFAULT 0
			completed tinyint(1) NOT NULL DEFAULT 0
			updated_at datetime NOT NULL
			PRIMARY KEY (uname, item_key)",
		'user_achievements' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			uname varchar(45) NOT NULL
			achievement_key varchar(64) NOT NULL
			earned_at datetime NOT NULL
			level tinyint unsigned NOT NULL DEFAULT 1
			level_at datetime NULL DEFAULT NULL
			PRIMARY KEY (id)
			UNIQUE KEY user_achievements_user_key (uname, achievement_key)
			KEY user_achievements_user (uname)",
		'degree_catalog' => "
			degree_key varchar(40) NOT NULL
			label varchar(60) NOT NULL DEFAULT ''
			blurb varchar(160) NOT NULL DEFAULT ''
			grp varchar(16) NOT NULL DEFAULT 'authoring'
			metric varchar(32) NOT NULL DEFAULT ''
			level1 int unsigned NOT NULL DEFAULT 1
			level2 int unsigned NOT NULL DEFAULT 0
			level3 int unsigned NOT NULL DEFAULT 0
			level4 int unsigned NOT NULL DEFAULT 0
			reward int unsigned NOT NULL DEFAULT 0
			image2 varchar(255) NOT NULL DEFAULT ''
			image3 varchar(255) NOT NULL DEFAULT ''
			image4 varchar(255) NOT NULL DEFAULT ''
			active tinyint(1) NOT NULL DEFAULT 1
			sort int NOT NULL DEFAULT 0
			PRIMARY KEY (degree_key)",
		'datascrip_balances' => "
			uname varchar(45) NOT NULL
			balance int NOT NULL DEFAULT 0
			updated_at datetime NOT NULL
			PRIMARY KEY (uname)",
		'datascrip_ledger' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			uname varchar(45) NOT NULL
			amount int NOT NULL
			balance_after int NOT NULL
			reason_key varchar(64) NOT NULL
			memo varchar(255) NOT NULL DEFAULT ''
			actor varchar(45) NULL DEFAULT NULL
			idempotency_key varchar(128) NOT NULL
			created_at datetime NOT NULL
			PRIMARY KEY (id)
			UNIQUE KEY datascrip_ledger_user_idem (uname, idempotency_key)
			KEY datascrip_ledger_user_created (uname, created_at)
			KEY datascrip_ledger_created (created_at)",
		/* req_type/req_count: a requirement that grants the item; admin_edited: the built-in rows leave it alone. */
		'office_catalog' => "
			item_key varchar(64) NOT NULL
			kind varchar(16) NOT NULL
			slot varchar(32) NULL DEFAULT NULL
			label varchar(128) NOT NULL
			blurb varchar(255) NOT NULL DEFAULT ''
			price int NOT NULL DEFAULT 0
			asset_path varchar(255) NOT NULL DEFAULT ''
			sort int NOT NULL DEFAULT 0
			unlock_rule varchar(64) NOT NULL DEFAULT 'shop'
			req_type varchar(32) NOT NULL DEFAULT ''
			req_count int NOT NULL DEFAULT 0
			thumb_path varchar(255) NOT NULL DEFAULT ''
			perch_x smallint NULL DEFAULT NULL
			perch_y smallint NULL DEFAULT NULL
			active tinyint(1) NOT NULL DEFAULT 1
			admin_edited tinyint(1) NOT NULL DEFAULT 0
			PRIMARY KEY (item_key)
			KEY office_catalog_kind_slot (kind, slot)
			KEY office_catalog_sort (sort)",
		'office_inventory' => "
			uname varchar(45) NOT NULL
			item_key varchar(64) NOT NULL
			acquired_at datetime NOT NULL
			source varchar(64) NOT NULL DEFAULT ''
			PRIMARY KEY (uname, item_key)
			KEY office_inventory_item (item_key)
			KEY office_inventory_acquired (uname, acquired_at)",
		'office_loadout' => "
			uname varchar(45) NOT NULL
			slot varchar(32) NOT NULL
			item_key varchar(64) NOT NULL
			PRIMARY KEY (uname, slot)
			KEY office_loadout_item (item_key)",
		'office_trinket_slots' => "
			uname varchar(45) NOT NULL
			pedestal_index tinyint unsigned NOT NULL
			item_key varchar(64) NULL DEFAULT NULL
			PRIMARY KEY (uname, pedestal_index)
			KEY office_trinket_slots_item (item_key)",
		'guide_mascots' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			mascot_key varchar(64) NOT NULL
			display_name varchar(80) NOT NULL
			enabled tinyint(1) NOT NULL DEFAULT 1
			is_default tinyint(1) NOT NULL DEFAULT 0
			availability varchar(16) NOT NULL DEFAULT 'global'
			theme_json text NOT NULL
			lines_json mediumtext NOT NULL
			portraits_json text NOT NULL
			sort_order int NOT NULL DEFAULT 0
			PRIMARY KEY (id)
			UNIQUE KEY guide_mascots_key (mascot_key)",
		'guide_interactions' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			interaction_key varchar(64) NOT NULL
			title varchar(120) NOT NULL
			event_key varchar(64) NOT NULL
			feature_key varchar(64) NOT NULL DEFAULT ''
			surface varchar(16) NOT NULL DEFAULT 'both'
			audience varchar(16) NOT NULL DEFAULT 'both'
			mascot_key varchar(64) NOT NULL DEFAULT ''
			frequency varchar(24) NOT NULL DEFAULT 'once'
			priority int NOT NULL DEFAULT 100
			enabled tinyint(1) NOT NULL DEFAULT 1
			beats_json mediumtext NOT NULL
			PRIMARY KEY (id)
			UNIQUE KEY guide_interactions_key (interaction_key)
			KEY guide_interactions_event (event_key, enabled)",
		'guide_seen' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			subject_key varchar(128) NOT NULL
			feature_key varchar(64) NOT NULL
			surface varchar(16) NOT NULL
			first_seen_at datetime NOT NULL
			PRIMARY KEY (id)
			UNIQUE KEY guide_seen_once (subject_key, feature_key, surface)",
		'guide_progress' => "
			id int unsigned NOT NULL AUTO_INCREMENT
			subject_key varchar(128) NOT NULL
			interaction_key varchar(64) NOT NULL
			status varchar(24) NOT NULL
			beat_id varchar(64) NOT NULL DEFAULT ''
			snooze_until datetime NULL DEFAULT NULL
			updated_at datetime NOT NULL
			PRIMARY KEY (id)
			UNIQUE KEY guide_progress_once (subject_key, interaction_key)",
	);
}

/**
 * Pure: a table's lines, sorted into columns and keys.
 *
 * @return array{columns:array<string,string>, keys:array<string,string>} name => its line
 */
function choosology_schema_lines(string $definition): array
{
	$out = array('columns' => array(), 'keys' => array());
	foreach (preg_split('/\R/', $definition) ?: array() as $line) {
		$line = trim($line);
		if ($line === '') {
			continue;
		}
		if (preg_match('/^PRIMARY KEY/', $line)) {
			$out['keys']['PRIMARY'] = $line;
		} elseif (preg_match('/^(?:UNIQUE )?KEY (\w+) /', $line, $m)) {
			$out['keys'][$m[1]] = $line;
		} else {
			$name = (string) strtok($line, ' ');
			$out['columns'][$name] = "`$name`" . substr($line, strlen($name));
		}
	}
	return $out;
}

/** @return array<string,array<string,mixed>> a table's columns as they are now, by name */
function choosology_schema_columns(mysqli $db, string $table): array
{
	$out = array();
	$r = mysqli_query($db, "SHOW COLUMNS FROM `$table`");
	while ($r instanceof mysqli_result && ($row = mysqli_fetch_assoc($r))) {
		$out[(string) $row['Field']] = $row;
	}
	return $out;
}

/**
 * Add whatever is missing from the tables above.
 *
 * @param list<string> $log what was done
 * @return array<string,true> "table.column" for each column that was added
 */
function choosology_schema_add_missing(mysqli $db, array &$log): array
{
	$added = array();
	foreach (choosology_schema_tables() as $table => $definition) {
		$want = choosology_schema_lines($definition);
		if (choosology_db_columns($db, $table) === null) {
			mysqli_query(
				$db,
				"CREATE TABLE IF NOT EXISTS `$table` (" . implode(', ', array_merge(array_values($want['columns']), array_values($want['keys']))) .
				') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
			);
			$log[] = "added table $table";
			continue;
		}
		/* All of a table's columns in one statement: a big table is rebuilt once, not once each. */
		$missing = array_diff_key($want['columns'], choosology_schema_columns($db, $table));
		if ($missing) {
			mysqli_query($db, "ALTER TABLE `$table` ADD COLUMN " . implode(', ADD COLUMN ', $missing));
			$log[] = "$table: added " . implode(', ', array_keys($missing));
			foreach (array_keys($missing) as $column) {
				$added["$table.$column"] = true;
			}
		}
		$have = array();
		$r = mysqli_query($db, "SHOW INDEX FROM `$table`");
		while ($r instanceof mysqli_result && ($row = mysqli_fetch_assoc($r))) {
			$have[(string) $row['Key_name']] = true;
		}
		foreach (array_diff_key($want['keys'], $have) as $name => $line) {
			choosology_schema_add_key($db, $table, $name, $line, $log);
		}
	}
	return $added;
}

/** Add one index. A unique one that existing rows don't allow is added as an ordinary one, and said so. */
function choosology_schema_add_key(mysqli $db, string $table, string $name, string $line, array &$log): void
{
	try {
		mysqli_query($db, "ALTER TABLE `$table` ADD $line");
		$log[] = "$table: added index $name";
	} catch (mysqli_sql_exception $e) {
		if ($e->getCode() !== 1062 || strncmp($line, 'UNIQUE ', 7) !== 0) {
			throw $e;
		}
		mysqli_query($db, "ALTER TABLE `$table` ADD " . substr($line, 7));
		$log[] = "WARNING $table: index $name is not unique, because rows share a value (" . $e->getMessage() .
			'). Rename one of them, drop the index, and run php scripts/upgrade_database.php --force';
	}
}

/**
 * Changes to columns that already existed, and to the rows. Each does nothing the second time.
 *
 * @param array<string,true> $added see choosology_schema_add_missing()
 * @param list<string> $log
 */
function choosology_schema_changes(mysqli $db, array $added, array &$log): void
{
	$run = static function (string $sql, string $what) use ($db, &$log): void {
		mysqli_query($db, $sql);
		$n = mysqli_affected_rows($db);
		if ($what !== '' && ($n > 0 || strncmp($sql, 'ALTER', 5) === 0)) {
			$log[] = $what . ($n > 0 ? " ($n rows)" : '');
		}
	};

	$users = choosology_schema_columns($db, 'users');
	/* Room for password_hash() (lib/password-helpers.php). */
	if (preg_match('/char\((\d+)\)/i', (string) ($users['pass']['Type'] ?? ''), $m) && (int) $m[1] < 255) {
		$run('ALTER TABLE users MODIFY pass VARCHAR(255) NOT NULL', 'users: pass holds longer hashes');
	}
	/* It was stamped by every change to a member's row, a sent bulletin included; signing in sets it
	   (choosology_record_visit()). Its zero-date default also made every ALTER fail in strict mode. */
	$last = $users['lastlogin'] ?? array();
	if ($last && ((string) $last['Null'] !== 'YES' || stripos((string) $last['Extra'], 'on update') !== false)) {
		$run('ALTER TABLE users MODIFY lastlogin TIMESTAMP NULL DEFAULT NULL', 'users: lastlogin changes only when a member signs in');
		$run("UPDATE users SET lastlogin = NULL WHERE lastlogin < '1971-01-02'", 'users: never signed in is NULL');
	}

	/* advscreens columns that had no default, so adding a screen failed in strict mode. The owner
	   and story stay required. */
	if (array_key_exists('screenbgcolor', $screens = choosology_schema_columns($db, 'advscreens')) && $screens['screenbgcolor']['Default'] === null) {
		$run("ALTER TABLE advscreens
			ALTER COLUMN `name` SET DEFAULT '',
			ALTER COLUMN `screenbgcolor` SET DEFAULT '#ffffff',
			ALTER COLUMN `screenboxcolor` SET DEFAULT '#ccddff',
			ALTER COLUMN `screenbordercolor` SET DEFAULT '#9999cc',
			ALTER COLUMN `wordcount` SET DEFAULT 0,
			MODIFY `created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP", 'advscreens: column defaults');
	}

	/* 500 typed characters take more room once escaped (lib/comment-helpers.php). */
	if (stripos((string) (choosology_schema_columns($db, 'comments')['text']['Type'] ?? ''), 'varchar') === 0) {
		$run('ALTER TABLE comments MODIFY `text` TEXT NOT NULL', 'comments: longer text fits');
	}

	/* What was listed before Adventure Review existed counts as reviewed. */
	$run("UPDATE advs SET review_status = 'cleared', review_hold = 0
		WHERE avail IN ('public', 'restricted') AND review_status = 'none'", 'advs: already listed, marked reviewed');
	/* Restricted before the mark was kept apart from who can read it (lib/restricted-mark.php). */
	if (isset($added['advs.restricted_mark'])) {
		$run("UPDATE advs SET restricted_mark = 1 WHERE avail = 'restricted'", 'advs: Restricted stories keep the mark');
	}
	/* What was published before following existed counts as announced (lib/follow-helpers.php). */
	if (isset($added['advs.followers_notified'])) {
		$run("UPDATE advs SET followers_notified = NOW()
			WHERE IFNULL(review_hold, 0) = 0 AND (avail IN ('public', 'restricted') OR published IS NOT NULL)", 'advs: already published, marked announced');
	}

	/* Accounts removed before their choice labels, tags, old screens, notepad and to-dos went too. */
	require_once __DIR__ . '/account-removal.php';
	$erased = choosology_account_erase_leftovers($db);
	if ($erased > 0) {
		$log[] = "removed accounts: leftover writing erased ($erased rows)";
	}

	/* Built-in rows. */
	require_once __DIR__ . '/office-helpers.php';
	choosology_office_seed_catalog($db);
	choosology_office_store_perches($db);
	require_once __DIR__ . '/guide-helpers.php';
	choosology_guide_seed_defaults($db);
	$reworded = choosology_guide_refresh_lines($db);
	if ($reworded > 0) {
		$log[] = "lab guide: built-in lines brought up to date ($reworded rows)";
	}
}

/** Remember a fact about this database. */
function choosology_schema_remember(mysqli $db, string $name, string $value): void
{
	choosology_db_exec(
		$db,
		'INSERT INTO site_state (name, value, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
		array($name, $value)
	);
}

/**
 * Run the upgrade. Requests that arrive meanwhile wait for the one that got here first and
 * then find nothing left to do. A failed upgrade is logged and tried again a minute later.
 *
 * @return array{ok:bool, ran:bool, log:list<string>, error:string}
 */
function choosology_schema_upgrade(mysqli $db, string $want, bool $force = false): array
{
	$log = array();
	$result = static function (bool $ok, bool $ran, string $error = '') use (&$log): array {
		return array('ok' => $ok, 'ran' => $ran, 'log' => $log, 'error' => $error);
	};
	if (choosology_db_columns($db, 'users') === null || choosology_db_columns($db, 'advs') === null) {
		return $result(false, false, 'The site\'s tables are not here yet: import choosology-schema.sql first.');
	}

	$lock = "CONCAT('choosology_schema_', MD5(DATABASE()))";
	if ((int) choosology_db_value($db, "SELECT GET_LOCK($lock, 60)") !== 1) {
		return $result(false, false, 'Another upgrade is still running.');
	}
	$mode = (string) choosology_db_value($db, 'SELECT @@SESSION.sql_mode');
	try {
		if (!$force) {
			if (choosology_schema_state($db, 'schema') === $want) {
				return $result(true, false);
			}
			$failed = explode('|', choosology_schema_state($db, 'schema_failed'), 3);
			if ($failed[0] === $want && time() - (int) ($failed[1] ?? 0) < CHOOSOLOGY_SCHEMA_RETRY) {
				return $result(false, false, $failed[2] ?? '');
			}
		}
		ignore_user_abort(true);
		@set_time_limit(0);
		/* Old rows hold zero dates, which strict mode refuses to copy when a table is rebuilt. */
		$relaxed = array_diff(explode(',', $mode), array('NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES', 'TRADITIONAL'));
		choosology_db_exec($db, 'SET SESSION sql_mode = ?', array(implode(',', $relaxed)));

		$added = choosology_schema_add_missing($db, $log);
		choosology_schema_changes($db, $added, $log);
		choosology_schema_remember($db, 'schema', $want);
		/* The command prints them itself. */
		foreach (PHP_SAPI === 'cli' ? array() : $log as $line) {
			error_log('[choosology] database upgrade: ' . $line);
		}
		return $result(true, true);
	} catch (Throwable $e) {
		error_log('[choosology] database upgrade FAILED: ' . $e->getMessage());
		if (choosology_db_columns($db, 'site_state') !== null) {
			choosology_schema_remember($db, 'schema_failed', $want . '|' . time() . '|' . $e->getMessage());
		}
		return $result(false, true, $e->getMessage());
	} finally {
		choosology_db_exec($db, 'SET SESSION sql_mode = ?', array($mode));
		choosology_db_value($db, "SELECT RELEASE_LOCK($lock)");
	}
}
