<?php
/**
 * Admin → Degrees: add a Degree, or change one's wording, what it counts, the totals for its
 * up to four levels, its DataScrip and its trinket pictures. Admin-only English, like the
 * other admin tools.
 */

require_once __DIR__ . '/clipboard-helpers.php';
require_once __DIR__ . '/office-helpers.php';
require_once __DIR__ . '/office-admin-helpers.php';

const CHOOSOLOGY_DEGREE_BLURB_MAX = 160;

/** What a Degree can count ("Degrees earned" would count itself). */
function choosology_degree_admin_metrics(): array
{
	$types = choosology_office_requirement_types();
	unset($types['degrees']);
	return $types;
}

/**
 * Pure: check a posted Degree. A built-in keeps its first level (doing the thing once).
 *
 * @param array|null $existing its choosology_achievement_catalog() entry
 * @return array{ok:bool,error?:string,degree?:array{label:string,blurb:string,group:string,metric:string,levels:array<int,int>,reward:int,active:bool}}
 */
function choosology_degree_admin_validate(array $in, ?array $existing): array
{
	$fail = static function (string $error): array {
		return array('ok' => false, 'error' => $error);
	};
	$line = static function (string $key) use ($in): string {
		return trim(preg_replace('/\s+/u', ' ', (string) ($in[$key] ?? '')) ?? '');
	};
	$builtIn = $existing !== null && $existing['built_in'];
	$label = $line('label');
	if ($label === '' || mb_strlen($label) > 60) {
		return $fail('Give the Degree a name (up to 60 characters).');
	}
	$blurb = $line('blurb');
	if ($blurb === '' || mb_strlen($blurb) > CHOOSOLOGY_DEGREE_BLURB_MAX) {
		return $fail('Say what it is for (up to ' . CHOOSOLOGY_DEGREE_BLURB_MAX . ' characters).');
	}
	$group = (string) ($in['group'] ?? '');
	if (!in_array($group, array('authoring', 'reading', 'office'), true)) {
		return $fail('Choose a group.');
	}
	$metric = (string) ($in['metric'] ?? '');
	if ($metric !== '' && !isset(choosology_degree_admin_metrics()[$metric])) {
		return $fail('Choose what it counts.');
	}
	$posted = is_array($in['levels'] ?? null) ? $in['levels'] : array();
	$levels = array();
	$ended = false;
	for ($l = 1; $l <= CHOOSOLOGY_DEGREE_MAX_LEVEL; $l++) {
		$raw = trim((string) ($posted[$l] ?? ''));
		if ($l === 1 && ($builtIn || $metric === '')) {
			$levels[1] = 1;
			continue;
		}
		if ($raw === '' || $raw === '0') {
			if ($l === 1) {
				return $fail("The Associate's level needs a total.");
			}
			$ended = true;
			continue;
		}
		$n = ctype_digit($raw) ? (int) $raw : 0;
		if ($n < 1 || $n > 1000000) {
			return $fail('Level totals must be whole numbers from 1 to 1000000.');
		}
		if ($metric === '') {
			return $fail('Choose what the higher levels count.');
		}
		if ($ended) {
			return $fail('Fill the levels in order, without skipping one.');
		}
		if ($n <= ($levels[$l - 1] ?? 0)) {
			return $fail('Each level needs a higher total than the one before it.');
		}
		$levels[$l] = $n;
	}
	$reward = (int) ($in['reward'] ?? 0);
	if ($reward < 0 || $reward > 10000) {
		return $fail('DataScrip must be between 0 and 10000.');
	}
	return array('ok' => true, 'degree' => array(
		'label' => $label, 'blurb' => $blurb, 'group' => $group, 'metric' => count($levels) > 1 || !$builtIn ? $metric : '',
		'levels' => $levels, 'reward' => $reward, 'active' => $builtIn || !empty($in['active']),
	));
}

/** Pure: a free key for a new Degree, from its name. */
function choosology_degree_new_key(string $label, array $catalog): string
{
	$slug = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label) ?? ''), '_');
	$slug = trim(substr($slug !== '' ? $slug : 'degree', 0, 34), '_');
	$key = $slug;
	for ($n = 2; isset($catalog[$key]); $n++) {
		$key = $slug . '_' . $n;
	}
	return $key;
}

/**
 * Add or change a Degree. $images: level => PNG bytes; level 1 is the trinket itself.
 * $reset: levels (2-4) that go back to their default picture.
 *
 * @param array<int,string> $images
 * @param list<int> $reset
 * @return array{ok:bool,error?:string,key?:string}
 */
function choosology_degree_admin_save(mysqli $db, array $in, array $images = array(), array $reset = array()): array
{
	choosology_clipboard_ensure_schema($db);
	choosology_office_ensure_schema($db);
	$catalog = choosology_achievement_catalog($db);
	$key = trim((string) ($in['key'] ?? ''));
	$existing = $key !== '' ? ($catalog[$key] ?? null) : null;
	if ($key !== '' && $existing === null) {
		return array('ok' => false, 'error' => 'That Degree no longer exists.');
	}
	$check = choosology_degree_admin_validate($in, $existing);
	if (!$check['ok']) {
		return $check;
	}
	$degree = $check['degree'];
	if ($existing === null) {
		$key = choosology_degree_new_key($degree['label'], $catalog);
	}
	$trinketKey = 'trinket__' . $key;
	$trinket = choosology_office_catalog_map($db)[$trinketKey] ?? null;
	foreach ($images as $l => $bytes) {
		if (!isset($degree['levels'][$l])) {
			return array('ok' => false, 'error' => choosology_degree_level_label((int) $l) . ' has a picture but no total.');
		}
		$img = choosology_office_image_check($bytes, 'trinket');
		if (!$img['ok']) {
			return array('ok' => false, 'error' => choosology_degree_level_label((int) $l) . ': ' . $img['error']);
		}
	}
	if ($trinket === null && !isset($images[1]) && $images !== array()) {
		return array('ok' => false, 'error' => "Add the Associate's picture first: the trinket starts with it.");
	}

	/* The trinket: a new one with the first picture; an existing one when its picture or wording changed. */
	$tLabel = trim((string) ($in['trinket_label'] ?? ''));
	$tBlurb = trim((string) ($in['trinket_blurb'] ?? ''));
	$tLabel = $tLabel !== '' ? $tLabel : (string) ($trinket['label'] ?? $degree['label']);
	if (isset($images[1]) || ($trinket !== null && ($tLabel !== $trinket['label'] || $tBlurb !== $trinket['blurb']))) {
		$saved = choosology_office_admin_save($db, array(
			'item_key' => $trinket !== null ? $trinketKey : '', 'slot' => 'trinket', 'label' => $tLabel, 'blurb' => $tBlurb,
			'price' => $trinket['price'] ?? 0, 'req_type' => $trinket['req_type'] ?? '', 'req_count' => $trinket['req_count'] ?? 0,
			'active' => $trinket['active'] ?? true,
		), $images[1] ?? '', $key);
		if (!$saved['ok']) {
			return array('ok' => false, 'error' => 'Trinket: ' . $saved['error']);
		}
	}

	$row = choosology_degree_rows($db)[$key] ?? array();
	$paths = array();
	for ($l = 2; $l <= CHOOSOLOGY_DEGREE_MAX_LEVEL; $l++) {
		$paths[$l] = in_array($l, $reset, true) ? '' : (string) ($row['image' . $l] ?? '');
		if (isset($images[$l])) {
			$dir = choosology_office_upload_dir_ready();
			$file = 'degree__' . $key . '__' . $l . '.png';
			if ($dir === '' || @file_put_contents($dir . DIRECTORY_SEPARATOR . $file, $images[$l]) === false) {
				return array('ok' => false, 'error' => 'Could not save the picture.');
			}
			$paths[$l] = choosology_office_upload_asset_path($file, substr(md5($images[$l]), 0, 10));
		}
	}

	/* A built-in's own wording is left to the message catalog. */
	$builtin = choosology_achievement_builtins()[$key] ?? null;
	$n = $degree['levels'];
	$ok = choosology_db_exec(
		$db,
		'INSERT INTO degree_catalog (degree_key, label, blurb, grp, metric, level1, level2, level3, level4, reward, image2, image3, image4, active, sort)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		 ON DUPLICATE KEY UPDATE label = VALUES(label), blurb = VALUES(blurb), grp = VALUES(grp), metric = VALUES(metric),
			level1 = VALUES(level1), level2 = VALUES(level2), level3 = VALUES(level3), level4 = VALUES(level4), reward = VALUES(reward),
			image2 = VALUES(image2), image3 = VALUES(image3), image4 = VALUES(image4), active = VALUES(active)',
		array(
			$key,
			$builtin !== null && $degree['label'] === $builtin['label'] ? '' : $degree['label'],
			$builtin !== null && $degree['blurb'] === $builtin['blurb'] ? '' : $degree['blurb'],
			$degree['group'], $degree['metric'], $n[1], $n[2] ?? 0, $n[3] ?? 0, $n[4] ?? 0, $degree['reward'],
			$paths[2], $paths[3], $paths[4], $degree['active'] ? 1 : 0, count($catalog),
		)
	);
	if ($ok < 0) {
		return array('ok' => false, 'error' => 'Could not save the Degree.');
	}
	choosology_degree_rows($db, true);
	return array('ok' => true, 'key' => $key);
}

/**
 * Every Degree for the editor: its catalog entry, trinket, picture per level and holders per level.
 *
 * @return list<array<string,mixed>>
 */
function choosology_degree_admin_list(mysqli $db): array
{
	choosology_clipboard_ensure_schema($db);
	$holders = array();
	foreach (choosology_db_all($db, 'SELECT achievement_key, level, COUNT(*) AS n FROM user_achievements GROUP BY achievement_key, level') as $row) {
		$holders[(string) $row['achievement_key']][(int) $row['level']] = (int) $row['n'];
	}
	$items = choosology_office_catalog_map($db);
	$rows = choosology_degree_rows($db);
	$out = array();
	foreach (choosology_achievement_catalog($db) as $key => $d) {
		$trinket = $items['trinket__' . $key] ?? null;
		$pictures = array();
		$own = array();
		for ($l = 1; $l <= CHOOSOLOGY_DEGREE_MAX_LEVEL; $l++) {
			$path = $trinket === null ? '' : choosology_degree_trinket_path($d, $l, (string) $trinket['asset_path']);
			$pictures[$l] = $path === '' ? '' : choosology_office_asset_url($path);
			$own[$l] = $l > 1 && (string) ($rows[$key]['image' . $l] ?? '') !== '';
		}
		$requirements = array();
		foreach (array_keys($d['levels']) as $l) {
			$requirements[$l] = choosology_degree_requirement($d, $l);
		}
		$out[] = array('key' => (string) $key, 'pictures' => $pictures, 'own_pictures' => $own, 'requirements' => $requirements,
			'trinket' => $trinket === null ? null : array('label' => $trinket['label'], 'blurb' => $trinket['blurb']),
			'holders' => (object) ($holders[$key] ?? array())) + $d;
	}
	return $out;
}
