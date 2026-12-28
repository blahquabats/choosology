<?php
/**
 * How the member arranges and colours the binders in My Experiments.
 * JSON body: { "sort": "hand|color|title|edited", "order": [ids] } (order only with "hand"),
 * or { "id": 12, "color": "#rrggbb" } for one binder's colour ("" = match the experiment).
 */
ob_start();
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/shelf-helpers.php';
ob_end_clean();

choosology_json_start();

$user = choosology_json_user();
$data = choosology_json_body();
if (is_array($data) && isset($data['id'], $data['color'])) {
	$look = is_string($data['color']) ? choosology_shelf_save_color($db, $user, (int) $data['id'], $data['color']) : null;
	choosology_json_answer($look !== null ? array('ok' => 1) + $look : array('ok' => 0, 'error' => t('editor.shelf.save_failed')));
}
$order = is_array($data) && is_array($data['order'] ?? null) ? $data['order'] : array();
$ok = is_array($data) && choosology_shelf_save($db, $user, (string) ($data['sort'] ?? ''), $order);
choosology_json_answer($ok ? array('ok' => 1) : array('ok' => 0, 'error' => t('editor.shelf.save_failed')));
