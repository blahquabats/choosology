<?php
/* Reads the request as sent (AGENTS.md "Request input"). */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();

global $db;

$error = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = choosology_post('action', 'login');
	if ($action === 'logout') {
		if (!empty($_SESSION['user']) && function_exists('eatCookies')) {
			eatCookies((string) $_SESSION['user']);
		}
		$_SESSION['user'] = false;
		$_SESSION['usertype'] = false;
		@session_destroy();
		@session_start();
		$dest = choosology_lite_url('index.php');
		header('Location: ' . $dest);
		exit;
	}

	require_once dirname(__DIR__) . '/lib/signin-helpers.php';
	$attempt = choosology_signin_attempt(
		$db,
		choosology_post('logname'),
		choosology_post('logpass')
	);
	if ($attempt['status'] === 'ok') {
		choosology_signin_start_session($db, $attempt['user'], array('remember' => !empty($_POST['rememberlogin'])));
		$next = choosology_safe_redirect_path(choosology_post('next'));
		if ($next === '') {
			$next = choosology_lite_url('index.php');
		}
		header('Location: ' . $next);
		exit;
	}
	$error = $attempt['message'];
}


$loggedIn = !empty($_SESSION['user']);
choosology_lite_header(array(
	'title' => t($loggedIn ? 'auth.signout.title' : 'auth.signin.title'),
	'active' => 'login',
));
?>
<fieldset class="lite-panel">
	<legend><?php echo th($loggedIn ? 'auth.signout.title' : 'auth.signin.title'); ?></legend>
	<?php if ($loggedIn) { ?>
		<p><?php echo th('auth.signout.signed_in_as', array('name' => (string) $_SESSION['user']), array('link_start' => '<a href="' . htmlspecialchars(choosology_lite_url('account.php'), ENT_QUOTES, 'UTF-8') . '">', 'link_end' => '</a>')); ?></p>
		<form method="post" action="<?php echo htmlspecialchars(choosology_lite_url('login.php'), ENT_QUOTES, 'UTF-8'); ?>">
			<input type="hidden" name="action" value="logout">
			<button type="submit" class="lite-btn"><?php echo th('auth.signout.submit'); ?></button>
		</form>
	<?php } else { ?>
		<?php if ($error !== '') { ?><p class="lite-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php } ?>
		<form class="lite-form" method="post" action="<?php echo htmlspecialchars(choosology_lite_url('login.php'), ENT_QUOTES, 'UTF-8'); ?>">
			<input type="hidden" name="action" value="login">
			<input type="hidden" name="next" value="<?php echo htmlspecialchars(choosology_lite_url(choosology_safe_lite_page(choosology_post('next') !== '' ? choosology_post('next') : choosology_get('next'))), ENT_QUOTES, 'UTF-8'); ?>">
			<label for="logname"><?php echo th('auth.signin.user_or_email'); ?></label>
			<input type="text" id="logname" name="logname" autocomplete="username" required maxlength="100"
				value="<?php echo htmlspecialchars(choosology_post('logname'), ENT_QUOTES, 'UTF-8'); ?>">
			<label for="logpass"><?php echo th('auth.signin.password'); ?></label>
			<input type="password" id="logpass" name="logpass" autocomplete="current-password" required>
			<label class="lite-check"><input type="checkbox" name="rememberlogin" value="1"> <?php echo th('auth.signin.remember'); ?></label>
			<p><button type="submit" class="lite-btn"><?php echo th('auth.signin.submit'); ?></button></p>
		</form>
		<p class="lite-muted"><?php echo th('auth.signin.need_account', array(), array(
			'link_start' => '<a href="' . htmlspecialchars(choosology_lite_url('signup.php'), ENT_QUOTES, 'UTF-8') . '">',
			'link_end' => '</a>',
			'hint' => choosology_hint('lab_access'),
		)); ?></p>
		<p class="lite-muted"><a href="<?php echo htmlspecialchars(choosology_lite_url('forgot.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('auth.signin.forgot'); ?></a></p>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
