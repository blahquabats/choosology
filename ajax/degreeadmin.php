<?php
/**
 * JSON actions for Admin → Degrees: list every Degree with its levels, and save one
 * (with optional trinket PNGs per level, sent as data URLs).
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/degree-admin-helpers.php';
ob_end_clean();

choosology_json_start();

if (!choosology_restricted_is_admin()) {
	choosology_json_answer(array('ok' => 0, 'error' => 'Admin access required.'), 403);
}
$data = choosology_json_body();
if ($data === null) {
	choosology_json_answer(array('ok' => 0, 'error' => 'Invalid request.'), 400);
}

$listing = static function () use ($db): array {
	$metrics = array();
	foreach (choosology_degree_admin_metrics() as $key => $phrases) {
		$metrics[] = array('value' => $key, 'label' => ucfirst($phrases[1]));
	}
	return array(
		'ok' => 1,
		'degrees' => choosology_degree_admin_list($db),
		'metrics' => $metrics,
		'level_names' => array_map('choosology_degree_level_label', array(1 => 1, 2, 3, 4)),
		'pedestals' => array_map(static function (int $l): string {
			$path = choosology_degree_pedestal_path($l);
			return $path === '' ? '' : choosology_office_asset_url($path);
		}, array(1 => 1, 2, 3, 4)),
		'blurb_max' => CHOOSOLOGY_DEGREE_BLURB_MAX,
	);
};

$action = (string) ($data['action'] ?? 'list');
if ($action === 'list') {
	choosology_json_answer($listing());
}
if ($action === 'save') {
	$images = array();
	foreach (is_array($data['images'] ?? null) ? $data['images'] : array() as $level => $url) {
		$bytes = choosology_office_decode_image_data((string) $url);
		if ($bytes === '') {
			choosology_json_answer(array('ok' => 0, 'error' => 'A picture could not be read.'), 400);
		}
		$images[(int) $level] = $bytes;
	}
	$res = choosology_degree_admin_save(
		$db,
		is_array($data['degree'] ?? null) ? $data['degree'] : array(),
		$images,
		array_map('intval', is_array($data['reset_images'] ?? null) ? $data['reset_images'] : array())
	);
	if (!$res['ok']) {
		choosology_json_answer(array('ok' => 0, 'error' => $res['error'] ?? 'Could not save.'), 400);
	}
	choosology_json_answer(array('key' => $res['key']) + $listing());
}
choosology_json_answer(array('ok' => 0, 'error' => 'Unknown action.'), 400);
