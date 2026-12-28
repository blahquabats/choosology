<?php
/** How a page under ajax/ reads its request and answers it in JSON. */

require_once __DIR__ . '/i18n.php';

/** Say the answer is JSON, and not to be kept. After ob_end_clean(), before the first answer. */
function choosology_json_start(): void
{
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	header('X-Content-Type-Options: nosniff');
}

/** Send the answer and stop. */
function choosology_json_answer(array $payload, int $status = 200): never
{
	if ($status !== 200) {
		http_response_code($status);
	}
	echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

/** The signed-in member's name. A visitor is told to sign in, and nothing after this runs. */
function choosology_json_user(): string
{
	if (empty($_SESSION['user'])) {
		choosology_json_answer(array('ok' => 0, 'error' => t('common.not_signed_in')));
	}
	return (string) $_SESSION['user'];
}

/** The JSON the request was sent with, or null when it isn't an object or a list. */
function choosology_json_body(): ?array
{
	$data = json_decode((string) file_get_contents('php://input'), true);
	return is_array($data) ? $data : null;
}
