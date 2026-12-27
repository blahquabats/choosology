<?php
/** The card over a member's name: GET user=. Members only; {ok: 0} when there is no card to show. */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/member-card.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$html = choosology_member_card_html($db, (string) ($_SESSION['user'] ?? ''), choosology_get('user'));
echo json_encode($html === null ? array('ok' => 0) : array('ok' => 1, 'html' => $html), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
