<?php
/**
 * Save a screen's text, label and choices from the screen editor (scripts/screen-editor.js).
 * Answers "ok", or "Error: …" for the editor to show.
 */
define('CHOOSOLOGY_RAW_REQUEST', true); /* reads the request as sent (AGENTS.md "Request input") */
include ('../connect.php');
include ('../auxfuncs.php');
require_once __DIR__ . '/../lib/screen-save.php';
if (empty($_SESSION['user'])) {
	/* The editor takes anything else for a save. */
	die('Error: ' . t('editor.screen.error_signed_out'));
}
$user = (string) $_SESSION['user'];

$choices = array();
for ($c = 1; $c <= 8; $c++) {
	/* An empty choice is left as it is: removing one is done in the graph. */
	if (choosology_post('choice' . $c) !== '') {
		$choices[$c] = array(choosology_post('choice' . $c), choosology_post('choice' . $c . 'id'));
	}
}
$error = choosology_screen_save($db, $user, choosology_post_int('sid'), choosology_post('screenlabel'), choosology_post('content'), $choices);
echo $error === '' ? 'ok' : 'Error: ' . $error;
