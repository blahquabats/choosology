<?php
/**
 * JSON actions for Admin → Degrees: list every Degree with its levels, and save one
 * (with optional trinket PNGs per level, sent as data URLs).
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/degree-admin-helpers.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function choosology_degreeadmin_json(array $payload, int $status = 200): void
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

if (!choosology_restricted_is_admin()) {
	choosology_degreeadmin_json(array('ok' => 0, 'error' => 'Admin access required.'), 403);
}
$data = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($data)) {
	choosology_degreeadmin_json(array('ok' => 0, 'error' => 'Invalid request.'), 400);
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
	choosology_degreeadmin_json($listing());
}
if ($action === 'save') {
	$images = array();
	foreach (is_array($data['images'] ?? null) ? $data['images'] : array() as $level => $url) {
		$bytes = choosology_office_decode_image_data((string) $url);
		if ($bytes === '') {
			choosology_degreeadmin_json(array('ok' => 0, 'error' => 'A picture could not be read.'), 400);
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
		choosology_degreeadmin_json(array('ok' => 0, 'error' => $res['error'] ?? 'Could not save.'), 400);
	}
	choosology_degreeadmin_json(array('key' => $res['key']) + $listing());
}
choosology_degreeadmin_json(array('ok' => 0, 'error' => 'Unknown action.'), 400);
