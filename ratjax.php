<?php

header('Content-Type: text/xml');
include ('connect.php');
require_once __DIR__ . '/lib/choosology-core.php';
if (!isset($_SESSION['user']))
{
	session_start();
}
if (isset($_SESSION['user']))
{

	$user = $_SESSION['user'];
}
else
{
	exit;
}

/* Saving goes through lib/rating-helpers.php (shared with Lite's rating form). */
require_once __DIR__ . '/lib/rating-helpers.php';

$id = intval($_GET['adv'] ?? 0);
$sid = intval($_GET['screen'] ?? 0);
$rating = intval($_GET['rating'] ?? 0);
echo "<response>";
$res = choosology_rating_save($db, (string) $user, $id, $sid, $rating);
if (!empty($res['ok'])) {
	$avgrate = (float) $res['average'];
	echo "<success>1</success>";
	echo "<advid>$id</advid>";
	echo "<rating>$avgrate</rating>";
	echo "<countlabel>" . htmlspecialchars(choosology_rating_count_label((int) $res['count']), ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</countlabel>";
	echo "<number>" . intval(($avgrate / 5) * 100) . "</number>";
	echo "<myrating>$rating</myrating>";
} else {
	echo "<success>0</success>";
}
echo "</response>";
