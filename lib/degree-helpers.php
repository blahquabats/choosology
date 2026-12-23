<?php
/**
 * Degree levels: one achievement in up to four versions (Associate's, Bachelor's, Master's,
 * Doctorate), each reached at a higher count of the same thing.
 *
 * The built-in Degrees are defined in code (choosology_achievement_catalog() plus
 * choosology_degree_builtin_levels()); degree_catalog holds only what an admin added or
 * changed (Admin → Degrees). A member's level is user_achievements.level and never goes down.
 */

require_once __DIR__ . '/db-helpers.php';
require_once __DIR__ . '/i18n.php';

const CHOOSOLOGY_DEGREE_MAX_LEVEL = 4;

/**
 * What the higher levels of the built-in Degrees count, and the totals for levels 2 to 4.
 * Their first level always comes from doing the thing once. Not listed = one level. A third
 * value, true, means the first of what it counts is that thing, so the count can award it too.
 *
 * @return array<string, array{0:string,1:list<int>,2?:bool}>
 */
function choosology_degree_builtin_levels(): array
{
	return array(
		'lab_initiate' => array('experiments', array(3, 10, 25)),
		'screenwright' => array('screens', array(25, 100, 300)),
		'field_release' => array('published', array(3, 8, 20)),
		'terminal_specimen' => array('endings', array(10, 50, 200), true),
		'taskmaster' => array('todos_done', array(10, 50, 150)),
		'results_analyst' => array('plays', array(50, 250, 1000)),
	);
}

function choosology_degree_level_label(int $level): string
{
	switch ($level) {
		case 1: return t('office.level.associate');
		case 2: return t('office.level.bachelor');
		case 3: return t('office.level.master');
		case 4: return t('office.level.doctorate');
	}
	return '';
}

/** Pedestal picture for a level; '' = the plain one drawn into the room. */
function choosology_degree_pedestal_path(int $level): string
{
	$metal = array(2 => 'copper', 3 => 'silver', 4 => 'gold')[$level] ?? '';
	return $metal === '' ? '' : 'images/office/pedestal__' . $metal . '.png';
}

function choosology_degree_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	/* CREATE TABLE IF NOT EXISTS only when it is missing: this runs on nearly every request. */
	if (choosology_db_columns($db, 'degree_catalog') === null) {
		@mysqli_query(
			$db,
			"CREATE TABLE IF NOT EXISTS degree_catalog (
				degree_key varchar(40) NOT NULL,
				label varchar(60) NOT NULL DEFAULT '',
				blurb varchar(160) NOT NULL DEFAULT '',
				grp varchar(16) NOT NULL DEFAULT 'authoring',
				metric varchar(32) NOT NULL DEFAULT '',
				level1 int unsigned NOT NULL DEFAULT 1,
				level2 int unsigned NOT NULL DEFAULT 0,
				level3 int unsigned NOT NULL DEFAULT 0,
				level4 int unsigned NOT NULL DEFAULT 0,
				reward int unsigned NOT NULL DEFAULT 0,
				image2 varchar(255) NOT NULL DEFAULT '',
				image3 varchar(255) NOT NULL DEFAULT '',
				image4 varchar(255) NOT NULL DEFAULT '',
				active tinyint(1) NOT NULL DEFAULT 1,
				sort int NOT NULL DEFAULT 0,
				PRIMARY KEY (degree_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
		);
	}
	$cols = choosology_db_columns($db, 'user_achievements');
	if ($cols !== null && !isset($cols['level'])) {
		@mysqli_query($db, 'ALTER TABLE user_achievements ADD COLUMN level tinyint unsigned NOT NULL DEFAULT 1, ADD COLUMN level_at datetime DEFAULT NULL');
	}
}

/**
 * What admins added or changed, by Degree key. Read once per request; pass true after saving.
 *
 * @return array<string, array<string,mixed>>
 */
function choosology_degree_rows(?mysqli $db, bool $fresh = false): array
{
	static $rows = null;
	if ($db === null) {
		/* Callers that only need names (a ledger line) have no connection at hand; pages keep theirs here. */
		$db = ($GLOBALS['db'] ?? null) instanceof mysqli ? $GLOBALS['db'] : null;
	}
	if ($db === null) {
		return array();
	}
	if ($rows === null || $fresh) {
		choosology_degree_ensure_schema($db);
		$rows = array();
		foreach (choosology_db_all($db, 'SELECT * FROM degree_catalog ORDER BY sort, degree_key') as $row) {
			$rows[(string) $row['degree_key']] = $row;
		}
	}
	return $rows;
}

/**
 * Pure: the built-in Degrees with their levels, then the admin's changes and additions.
 *
 * @param array<string, array{label:string,blurb:string,group:string}> $builtins
 * @param array<string, array<string,mixed>> $rows degree_catalog
 * @param array<string,int> $rewards DataScrip for the first level of each built-in
 * @return array<string, array{label:string,blurb:string,group:string,metric:string,levels:array<int,int>,reward:int,images:array<int,string>,built_in:bool,active:bool,first_counts:bool}>
 */
function choosology_degree_merge(array $builtins, array $rows, array $rewards): array
{
	$out = array();
	$higher = choosology_degree_builtin_levels();
	foreach ($builtins as $key => $d) {
		list($metric, $counts) = $higher[$key] ?? array('', array());
		$levels = array(1 => 1);
		$images = array();
		foreach ($counts as $i => $n) {
			$levels[$i + 2] = $n;
			$images[$i + 2] = 'images/office/trinket__' . $key . '__' . ($i + 2) . '.png';
		}
		$out[$key] = $d + array(
			'metric' => $metric, 'levels' => $levels, 'reward' => (int) ($rewards[$key] ?? 0),
			'images' => $images, 'built_in' => true, 'active' => true, 'first_counts' => $higher[$key][2] ?? false,
		);
	}
	foreach ($rows as $key => $row) {
		$base = $out[$key] ?? null;
		$levels = array(1 => max(1, (int) $row['level1']));
		$images = array();
		for ($l = 2; $l <= CHOOSOLOGY_DEGREE_MAX_LEVEL; $l++) {
			if ((string) $row['metric'] === '' || (int) $row['level' . $l] < 1) {
				break;
			}
			$levels[$l] = (int) $row['level' . $l];
			$images[$l] = (string) $row['image' . $l] !== '' ? (string) $row['image' . $l] : (string) ($base['images'][$l] ?? '');
		}
		$out[$key] = array(
			/* A built-in's untouched wording stays with the message catalog. */
			'label' => (string) $row['label'] !== '' ? (string) $row['label'] : (string) ($base['label'] ?? $key),
			'blurb' => (string) $row['blurb'] !== '' ? (string) $row['blurb'] : (string) ($base['blurb'] ?? ''),
			'group' => (string) $row['grp'],
			'metric' => (string) $row['metric'],
			'levels' => $levels,
			'reward' => (int) $row['reward'],
			'images' => $images,
			'built_in' => $base !== null,
			'active' => $base !== null || (int) $row['active'] === 1,
			/* Not once an admin has it count something else. */
			'first_counts' => !empty($base['first_counts']) && $base['metric'] === (string) $row['metric'],
		);
	}
	return $out;
}

/** Does a holder's level need naming? (A Degree with one level is just the Degree.) */
function choosology_degree_has_levels(array $degree, int $held = 0): bool
{
	return $held > 1 || count($degree['levels']) > 1;
}

/** "Field Release, Master's", or just the name when there is only one level. */
function choosology_degree_title(array $degree, int $level): string
{
	return choosology_degree_has_levels($degree, $level)
		? t('office.level.titled', array('degree' => $degree['label'], 'level' => choosology_degree_level_label($level)))
		: (string) $degree['label'];
}

/** "100 screens written"; '' for a built-in's first level, which has no count. */
function choosology_degree_requirement(array $degree, int $level): string
{
	if (!isset($degree['levels'][$level]) || $degree['metric'] === '' || ($degree['built_in'] && $level === 1)) {
		return '';
	}
	if (!function_exists('choosology_office_requirement_label')) {
		require_once __DIR__ . '/office-admin-helpers.php';
	}
	return choosology_office_requirement_label(array('req_type' => $degree['metric'], 'req_count' => $degree['levels'][$level]));
}

/** "7 of 10 experiments created", towards the next level (or a one-level Degree); '' when there is none to count towards. */
function choosology_degree_progress_text(array $degree, int $held, int $have): string
{
	$req = $degree['active'] ? choosology_degree_requirement($degree, $held + 1) : '';
	return $req === '' ? '' : t('office.level.progress', array('progress' => $have, 'requirement' => $req));
}

/**
 * Pure: how full a level's part of the Degrees page bar is, 0-100. The next level fills from
 * the total of the one before it; only a level that is held is ever full, and any start shows.
 */
function choosology_degree_fill(array $degree, int $held, int $have, int $level): int
{
	if ($level <= $held) {
		return 100;
	}
	if ($level !== $held + 1 || choosology_degree_requirement($degree, $level) === '') {
		return 0;
	}
	$from = $held > 0 ? (int) ($degree['levels'][$held] ?? 0) : 0;
	$done = $have - $from;
	return $done < 1 ? 0 : max(4, min(96, (int) floor(100 * $done / max(1, $degree['levels'][$level] - $from))));
}

/** What the next level takes and how far along the member is, for a trinket's card; '' when there is none to count towards. */
function choosology_degree_next_text(array $degree, int $held, int $have): string
{
	$req = $degree['active'] ? choosology_degree_requirement($degree, $held + 1) : '';
	return $req === '' ? '' : t('office.level.next', array('level' => choosology_degree_level_label($held + 1), 'requirement' => $req, 'progress' => $have));
}

/**
 * How a holder got past the first level: "Raised to Master's for 100 screens written."; '' at
 * level 1. When their count ($have) is short of it, an admin granted it, so no count is claimed.
 */
function choosology_degree_raised_text(array $degree, int $level, int $have): string
{
	if ($level < 2) {
		return '';
	}
	$req = $have >= ($degree['levels'][$level] ?? 0) ? choosology_degree_requirement($degree, $level) : '';
	$label = choosology_degree_level_label($level);
	return $req !== ''
		? t('office.level.raised_for', array('level' => $label, 'requirement' => $req))
		: t('office.level.raised', array('level' => $label));
}

/** The trinket's picture at a level: that level's own, else the nearest one below, else the trinket's. */
function choosology_degree_trinket_path(?array $degree, int $level, string $base): string
{
	for ($l = $level; $degree !== null && $l > 1; $l--) {
		if (($degree['images'][$l] ?? '') !== '') {
			return (string) $degree['images'][$l];
		}
	}
	return $base;
}

/** @return array<string,int> Degree key => level held */
function choosology_degree_held(mysqli $db, string $uname): array
{
	choosology_degree_ensure_schema($db);
	$out = array();
	foreach (choosology_db_all($db, 'SELECT achievement_key, level FROM user_achievements WHERE uname = ?', array(trim($uname))) as $row) {
		$out[(string) $row['achievement_key']] = max(1, (int) $row['level']);
	}
	return $out;
}

/**
 * The member's count for each thing the given Degrees measure.
 *
 * @param array<string,array> $degrees
 * @return array<string,int>
 */
function choosology_degree_counts(mysqli $db, string $uname, array $degrees): array
{
	if (!function_exists('choosology_office_requirement_metrics')) {
		require_once __DIR__ . '/office-admin-helpers.php';
	}
	return choosology_office_requirement_metrics($db, $uname, array_values(array_unique(array_filter(array_column($degrees, 'metric')))));
}

/** Pure: Degrees whose counts could still raise this member. A built-in's first level comes from its event, unless its count starts with it. */
function choosology_degree_open(array $catalog, array $held): array
{
	return array_filter($catalog, static function (array $d, $key) use ($held): bool {
		$have = (int) ($held[$key] ?? 0);
		return $d['active'] && $d['metric'] !== '' && $have < count($d['levels']) && ($have > 0 || !$d['built_in'] || !empty($d['first_counts']));
	}, ARRAY_FILTER_USE_BOTH);
}

/** Pure: the highest level a count reaches. */
function choosology_degree_level_for(array $degree, int $count): int
{
	$level = 0;
	foreach ($degree['levels'] as $l => $n) {
		if ($count >= $n) {
			$level = $l;
		}
	}
	return $level;
}

/**
 * Award every Degree level the member's counts have reached. Only reads when nothing changed.
 *
 * @return list<string> keys awarded or raised now
 */
function choosology_degree_sync(mysqli $db, string $uname): array
{
	$uname = trim($uname);
	if ($uname === '') {
		return array();
	}
	if (!function_exists('choosology_award_achievement')) {
		require_once __DIR__ . '/clipboard-helpers.php';
	}
	choosology_clipboard_ensure_schema($db);
	$held = choosology_degree_held($db, $uname);
	$open = choosology_degree_open(choosology_achievement_catalog($db), $held);
	$counts = choosology_degree_counts($db, $uname, $open);
	$out = array();
	foreach ($open as $key => $degree) {
		$level = choosology_degree_level_for($degree, (int) ($counts[$degree['metric']] ?? 0));
		if ($level > (int) ($held[$key] ?? 0) && choosology_award_achievement($db, $uname, (string) $key, $level)) {
			$out[] = (string) $key;
		}
	}
	return $out;
}
