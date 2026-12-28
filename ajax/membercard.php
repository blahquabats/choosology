<?php
/** The card over a member's name: GET user=. Members only; {ok: 0} when there is no card to show. */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/member-card.php';

choosology_json_start();

$html = choosology_member_card_html($db, (string) ($_SESSION['user'] ?? ''), choosology_get('user'));
choosology_json_answer($html === null ? array('ok' => 0) : array('ok' => 1, 'html' => $html));
