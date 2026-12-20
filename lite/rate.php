<?php
/**
 * Lite: save a rating from an end screen's dropdown, then go back to it.
 */
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/rating-helpers.php';

global $db;

$rawBody = file_get_contents('php://input');
$form = choosology_raw_form_fields($rawBody === false ? '' : $rawBody);
$advid = (int) ($form['adv'] ?? 0);
$screen = (int) ($form['screen'] ?? 0);
$from = (int) ($form['from'] ?? 0);
$back = $advid > 0
	? 'view.php?id=' . $advid . ($screen > 0 ? '&screen=' . $screen : '') . ($from > 0 ? '&from=' . $from : '') . '&rated=1'
	: 'browse.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $advid > 0) {
	$token = (string) ($_SESSION['lite_rate_token'] ?? '');
	if ($token === '' || !hash_equals($token, (string) ($form['token'] ?? ''))) {
		$text = t('reader.rating.form_expired');
	} else {
		$res = choosology_rating_save($db, (string) ($_SESSION['user'] ?? ''), $advid, $screen, (int) ($form['rating'] ?? 0));
		$text = !empty($res['ok']) ? t('reader.rating.saved') : (string) ($res['error'] ?? t('reader.rating.error_save'));
	}
	$_SESSION['lite_rate_flash'] = array('adv' => $advid, 'text' => $text);
}
header('Location: ' . choosology_lite_url($back));
exit;
