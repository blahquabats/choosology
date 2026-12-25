<?php
/**
 * Lite: stop the Lab bulletin from the link at the bottom of every bulletin.
 * Opening the link only asks; the button stops it (so mail scanners that follow
 * links can't unsubscribe anyone). No sign-in needed: the link carries a per-member token.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
require_once dirname(__DIR__) . '/lib/bulletin-helpers.php';
choosology_lite_bootstrap();

global $db;

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
/* The button posts u and t; a POST to the link itself keeps them in the address. */
$name = trim(choosology_post('u') !== '' ? choosology_post('u') : choosology_get('u'));
$token = choosology_post('t') !== '' ? choosology_post('t') : choosology_get('t');

$valid = false;
$subscribed = false;
if ($name !== '' && preg_match('/^[a-f0-9]{32}$/', $token)) {
	$row = choosology_db_one($db, 'SELECT name, newsletter, bulletin_token FROM users WHERE name = ? LIMIT 1', array($name));
	if (is_array($row) && hash_equals((string) ($row['bulletin_token'] ?? ''), $token)) {
		$valid = true;
		$name = (string) $row['name'];
		$subscribed = (int) ($row['newsletter'] ?? 0) === 1;
	}
}

$stopped = false;
if ($valid && $isPost && choosology_post('stop') !== '') {
	choosology_db_exec($db, 'UPDATE users SET newsletter = 0 WHERE name = ? LIMIT 1', array($name));
	$stopped = true;
	$subscribed = false;
}

$h = static function (string $s): string {
	return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
};
$accountLink = array(
	'link_start' => '<a href="' . $h(choosology_lite_url('account.php')) . '">',
	'link_end' => '</a>',
);
choosology_lite_header(array('title' => t('bulletin.stop.title'), 'active' => !empty($_SESSION['user']) ? 'account' : ''));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('bulletin.stop.title'); ?></legend>
	<?php if (!$valid) { ?>
	<p><?php echo th('bulletin.stop.invalid', array(), $accountLink); ?></p>
	<?php } elseif ($stopped) { ?>
	<p><?php echo th('bulletin.stop.done', array('name' => $name)); ?></p>
	<p class="lite-muted"><?php echo th('bulletin.stop.turn_back_on', array(), $accountLink); ?></p>
	<?php } elseif (!$subscribed) { ?>
	<p><?php echo th('bulletin.stop.already_off', array('name' => $name)); ?></p>
	<?php } else { ?>
	<p><?php echo th('bulletin.stop.ask', array('name' => $name)); ?></p>
	<form class="lite-form" method="post" action="<?php echo $h(choosology_lite_url('bulletin.php')); ?>">
		<input type="hidden" name="u" value="<?php echo $h($name); ?>">
		<input type="hidden" name="t" value="<?php echo $h($token); ?>">
		<input type="hidden" name="stop" value="1">
		<p><button type="submit" class="lite-btn"><?php echo th('bulletin.stop.button'); ?></button></p>
	</form>
	<p class="lite-muted"><?php echo th('bulletin.stop.keep', array(), $accountLink); ?></p>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
