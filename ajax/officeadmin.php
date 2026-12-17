<?php
/**
 * JSON actions for Admin → Office Shop: list every item, and save one (with an
 * optional PNG sent as a data URL, checked against its slot's size).
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/office-admin-helpers.php';
ob_end_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function choosology_officeadmin_json(array $payload, int $status = 200): void
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

if (!choosology_restricted_is_admin()) {
	choosology_officeadmin_json(array('ok' => 0, 'error' => 'Admin access required.'), 403);
}

/* GET ?template=<slot>[&item=<key>]: a PNG of the slot's area to draw over. */
if (isset($_GET['template'])) {
	$slot = preg_replace('/[^a-z]/', '', (string) $_GET['template']);
	$png = choosology_office_template_png($db, $slot, preg_replace('/[^a-z0-9_]/', '', (string) ($_GET['item'] ?? '')));
	if ($png === '') {
		http_response_code(404);
		exit;
	}
	header('Content-Type: image/png');
	header('Content-Disposition: attachment; filename="office-template-' . $slot . '.png"');
	echo $png;
	exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
	choosology_officeadmin_json(array('ok' => 0, 'error' => 'Invalid request.'), 400);
}
$action = (string) ($data['action'] ?? 'list');

$listing = static function () use ($db): array {
	$types = array();
	foreach (choosology_office_requirement_types() as $key => $phrases) {
		$types[] = array('value' => $key, 'label' => ucfirst($phrases[1]), 'one' => $phrases[0], 'many' => $phrases[1]);
	}
	return array(
		'ok' => 1,
		'items' => choosology_office_admin_list($db),
		'slots' => choosology_office_admin_slots(),
		'requirements' => $types,
		'gd' => function_exists('imagecreatefrompng'),
		/* Always-present layers, so the editor can preview a piece in the room. */
		'room' => array(
			'fixtures' => choosology_office_asset_url('images/office/room__fixtures.png'),
			'props' => choosology_office_asset_url('images/office/room__desk_props.png'),
		),
	);
};

if ($action === 'list') {
	choosology_officeadmin_json($listing());
}

if ($action === 'save') {
	$item = is_array($data['item'] ?? null) ? $data['item'] : array();
	$bytes = choosology_office_decode_image_data((string) ($data['image_data'] ?? ''));
	if (($data['image_data'] ?? '') !== '' && $bytes === '') {
		choosology_officeadmin_json(array('ok' => 0, 'error' => 'The image could not be read.'), 400);
	}
	$res = choosology_office_admin_save($db, $item, $bytes);
	if (!$res['ok']) {
		choosology_officeadmin_json(array('ok' => 0, 'error' => $res['error'] ?? 'Could not save.'), 400);
	}
	choosology_officeadmin_json(array('item_key' => $res['item_key']) + $listing());
}

choosology_officeadmin_json(array('ok' => 0, 'error' => 'Unknown action.'), 400);
