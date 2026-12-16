<?php
/**
 * Lite: stop the Lab bulletin from the link at the bottom of every bulletin.
 * Opening the link only asks; the button stops it (so mail scanners that follow
 * links can't unsubscribe anyone). No sign-in needed: the link carries a per-member token.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once dirname(__DIR__) . '/lib/bulletin-helpers.php';
choosology_lite_bootstrap();

global $db;
choosology_bulletin_ensure_schema($db);

$rawBody = file_get_contents('php://input');
$form = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
	? choosology_raw_form_fields($rawBody === false ? '' : $rawBody)
	: array();
$name = trim(choosology_undo_connect_string_mutation((string) ($form['u'] ?? $_GET['u'] ?? '')));
$token = (string) ($form['t'] ?? $_GET['t'] ?? '');

$valid = false;
$subscribed = false;
if ($name !== '' && preg_match('/^[a-f0-9]{32}$/', $token)) {
	$esc = mysqli_real_escape_string($db, $name);
	$res = mysqli_query($db, "SELECT name, newsletter, bulletin_token FROM users WHERE name = '$esc' LIMIT 1");
	$row = $res ? mysqli_fetch_assoc($res) : null;
	if (is_array($row) && hash_equals((string) ($row['bulletin_token'] ?? ''), $token)) {
		$valid = true;
		$name = (string) $row['name'];
		$subscribed = (int) ($row['newsletter'] ?? 0) === 1;
	}
}

$stopped = false;
if ($valid && !empty($form['stop'])) {
	$esc = mysqli_real_escape_string($db, $name);
	mysqli_query($db, "UPDATE users SET newsletter = 0 WHERE name = '$esc' LIMIT 1");
	$stopped = true;
	$subscribed = false;
}

$h = static function (string $s): string {
	return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
};
choosology_lite_header(array('title' => 'Lab bulletin'));
?>
<fieldset class="lite-panel">
	<legend>Lab bulletin</legend>
	<?php if (!$valid) { ?>
	<p>This link is incomplete or out of date. Sign in and change the Lab bulletin in <a href="<?php echo $h(choosology_lite_url('account.php')); ?>">My Account</a>.</p>
	<?php } elseif ($stopped) { ?>
	<p>Done. The Lab bulletin is stopped for <strong><?php echo $h($name); ?></strong>; nothing more will be sent.</p>
	<p class="lite-muted">You can turn it back on any time in <a href="<?php echo $h(choosology_lite_url('account.php')); ?>">My Account</a>.</p>
	<?php } elseif (!$subscribed) { ?>
	<p>The Lab bulletin is already off for <strong><?php echo $h($name); ?></strong>.</p>
	<?php } else { ?>
	<p>Stop sending the Lab bulletin to <strong><?php echo $h($name); ?></strong>?</p>
	<form class="lite-form" method="post" action="<?php echo $h(choosology_lite_url('bulletin.php')); ?>">
		<input type="hidden" name="u" value="<?php echo $h($name); ?>">
		<input type="hidden" name="t" value="<?php echo $h($token); ?>">
		<input type="hidden" name="stop" value="1">
		<p><button type="submit" class="lite-btn">Stop the bulletin</button></p>
	</form>
	<p class="lite-muted">To keep it but change what's in it or how often, use <a href="<?php echo $h(choosology_lite_url('account.php')); ?>">My Account</a>.</p>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
