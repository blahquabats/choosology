<?php
/**
 * "Start with another" on Classic Home: the next approved story after ?after=, first page open.
 * Answers with the story's HTML, or nothing when there is no other.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/home-helpers.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$id = choosology_daily_after($db, choosology_get_int('after'));
$story = choosology_home_story($db, $id);
echo $story === null ? '' : choosology_home_story_html($story, $id === choosology_daily_for_reader($db, choosology_daily_ready($db)), true);
