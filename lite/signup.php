<?php
/**
 * Lite lab application. Same age rule as Classic: under 13 creates no account
 * and the entered age, name, email, and password are not stored.
 */
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/signup-helpers.php';
require_once dirname(__DIR__) . '/lib/password-helpers.php';
require_once dirname(__DIR__) . '/lib/try-draft-save.php';

global $db;

if (!empty($_SESSION['user'])) {
	header('Location: ' . choosology_lite_url('index.php'));
	exit;
}

$error = '';
$prompt = t('auth.signup.human');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$rawBody = file_get_contents('php://input');
	$form = choosology_raw_form_fields($rawBody === false ? '' : $rawBody);
	$ageBlock = choosology_signup_age_block_message($form['age'] ?? '');
	if ($ageBlock !== null) {
		$error = $ageBlock;
	} else {
		$honeypot = trim((string) ($form['lab_fax'] ?? ''));
		$challenge = $_SESSION['signup_challenge'] ?? null;
		$elapsed = is_array($challenge) ? time() - (int) ($challenge['opened'] ?? 0) : 0;
		$nonce = (string) ($form['nonce'] ?? '');
		$human = trim((string) ($form['human_check'] ?? ''));
		if ($honeypot !== '') {
			$error = t('auth.signup.rejected');
		} elseif (!is_array($challenge) || $elapsed < 2 || $elapsed > 7200
			|| $nonce === '' || !hash_equals((string) ($challenge['nonce'] ?? ''), $nonce)
		) {
			$error = t('auth.signup.error_expired_lite');
		} elseif ($human === '' || (int) $human !== (int) $challenge['answer']) {
			$error = t('auth.signup.error_human');
		} else {
			unset($_SESSION['signup_challenge']);
			$result = choosology_signup_create_account(
				$db,
				(string) ($form['name'] ?? ''),
				(string) ($form['email'] ?? ''),
				(string) ($form['pass1'] ?? ''),
				(string) ($form['pass2'] ?? ''),
				!empty($form['welcome_email']),
				!empty($form['newsletter'])
			);
			if (!empty($result['ok'])) {
				$keepDraft = !empty($form['keep_draft']) || empty($form['draft_offered']);
				$draftId = choosology_try_draft_keep_after_signup($db, (string) $result['name'], $keepDraft);
				$landing = $draftId > 0
					? choosology_lite_url('write.php?id=' . $draftId)
					: choosology_lite_url('index.php');
				header('Location: ' . $landing);
				exit;
			}
			$error = (string) ($result['error'] ?? t('auth.signup.rejected'));
		}
	}
}

$a = random_int(2, 9);
$b = random_int(1, 8);
$_SESSION['signup_challenge'] = array(
	'opened' => time(),
	'answer' => $a + $b,
	'nonce' => bin2hex(random_bytes(8)),
);
$prompt = t('auth.signup.challenge', array('a' => $a, 'b' => $b));
$nonce = (string) $_SESSION['signup_challenge']['nonce'];
$hasDraft = choosology_try_session_draft_with_work() !== null;

choosology_lite_header(array('title' => t('auth.signup.title'), 'active' => 'login'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('auth.signup.title'); ?></legend>
	<p><?php echo th('auth.signup.lede_lite'); ?></p>
	<?php if ($error !== '') { ?><p class="lite-error" id="signup-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php } ?>
	<form class="lite-form" method="post" action="<?php echo htmlspecialchars(choosology_lite_url('signup.php'), ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off">
		<label for="age"><?php echo th('auth.signup.age'); ?></label>
		<input type="number" id="age" name="age" min="0" max="100" inputmode="numeric" required autocomplete="off" aria-describedby="age-note">
		<p class="lite-muted" id="age-note"><?php echo th('auth.signup.age_note'); ?></p>
		<label for="name"><?php echo th('auth.signup.handle'); ?></label>
		<input type="text" id="name" name="name" maxlength="45" required autocomplete="off">
		<label for="email"><?php echo th('auth.signup.email'); ?></label>
		<input type="email" id="email" name="email" maxlength="45" required autocomplete="off" aria-describedby="email-policy">
		<fieldset class="lite-inset">
			<p id="email-policy"><?php echo th('auth.signup.email_policy'); ?></p>
			<label class="lite-check"><input type="checkbox" name="welcome_email" value="1" checked> <?php echo th('auth.signup.welcome_email'); ?></label>
			<label class="lite-check"><input type="checkbox" name="newsletter" value="1"> <?php echo th('auth.signup.bulletin_lite'); ?></label>
		</fieldset>
		<label for="pass1"><?php echo th('auth.signup.password'); ?></label>
		<input type="password" id="pass1" name="pass1" minlength="<?php echo CHOOSOLOGY_PASSWORD_MIN_BYTES; ?>" maxlength="<?php echo CHOOSOLOGY_PASSWORD_MAX_BYTES; ?>" required autocomplete="new-password">
		<label for="pass2"><?php echo th('auth.signup.confirm'); ?></label>
		<input type="password" id="pass2" name="pass2" minlength="<?php echo CHOOSOLOGY_PASSWORD_MIN_BYTES; ?>" maxlength="<?php echo CHOOSOLOGY_PASSWORD_MAX_BYTES; ?>" required autocomplete="new-password">
		<label for="human_check"><?php echo htmlspecialchars($prompt, ENT_QUOTES, 'UTF-8'); ?></label>
		<input type="text" id="human_check" name="human_check" inputmode="numeric" required autocomplete="off">
		<input type="hidden" name="nonce" value="<?php echo htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8'); ?>">
		<div aria-hidden="true" style="position:absolute;left:-9999px;height:0;overflow:hidden;">
			<label for="lab_fax">Lab fax</label>
			<input type="text" id="lab_fax" name="lab_fax" tabindex="-1" autocomplete="off">
		</div>
		<?php if ($hasDraft) { ?>
		<input type="hidden" name="draft_offered" value="1">
		<label><input type="checkbox" name="keep_draft" value="1" checked> <?php echo th('auth.signup.keep_draft'); ?></label>
		<?php } ?>
		<p><button type="submit" class="lite-btn"><?php echo th('auth.signup.submit'); ?></button></p>
	</form>
	<p class="lite-muted"><a href="<?php echo htmlspecialchars(choosology_lite_url('login.php'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('auth.signup.back_to_sign_in'); ?></a></p>
</fieldset>
<?php
choosology_lite_footer();
