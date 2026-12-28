<?php
/**
 * Lite My Account: account information, profile, every setting, password, and account removal.
 * Plain form post (no JavaScript needed except for the removal confirmation).
 * Saves through choosology_account_save(), the same path as Classic's ajax/saveaccount.php.
 */
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/account-helpers.php';
require_once dirname(__DIR__) . '/lib/datascrip-helpers.php';
require_once dirname(__DIR__) . '/lib/content-labels.php';
require_once dirname(__DIR__) . '/lib/resource-helpers.php';

global $db;

if (empty($_SESSION['user'])) {
	header('Location: ' . choosology_lite_url('login.php'));
	exit;
}
$user = (string) $_SESSION['user'];
$h = static function ($s): string {
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};

if (empty($_SESSION['lite_account_token'])) {
	$_SESSION['lite_account_token'] = bin2hex(random_bytes(16));
}
$token = (string) $_SESSION['lite_account_token'];

$error = '';
$submitted = null;
$pictureSaved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$form = array_filter($_POST, 'is_string');
	if (!$form && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > choosology_ini_bytes((string) ini_get('post_max_size'))) {
		/* More than the server takes arrives as nothing at all. */
		$error = t('account.picture.too_large', array('mb' => choosology_profile_picture_max_mb()));
	} elseif (!hash_equals($token, (string) ($form['token'] ?? ''))) {
		$error = t('account.error.form_expired');
	} else {
		$data = array();
		foreach (array('about', 'pic', 'view_restricted', 'date_format', 'color_theme', 'guide_enabled', 'clipboard_auto', 'newsletter', 'bulletin_freq', 'ui_mode', 'current_password', 'new_password', 'confirm_password') as $k) {
			if (array_key_exists($k, $form)) {
				$data[$k] = $form[$k];
			}
		}
		/* Bulletin sections arrive as one checkbox each (bulletin_activity, ...). */
		if (array_key_exists('bulletin_form', $form)) {
			$prefs = array();
			foreach (array_keys(choosology_bulletin_sections()) as $bKey) {
				if (!empty($form['bulletin_' . $bKey]) && (string) $form['bulletin_' . $bKey] !== '0') {
					$prefs[] = $bKey;
				}
			}
			$data['bulletin_prefs'] = $prefs;
		}
		/* The Interface choice is saved only when it was changed, so saving anything else never records a preference. */
		$uiChanged = isset($data['ui_mode']) && $data['ui_mode'] !== (string) ($form['ui_mode_initial'] ?? 'lite');
		if (!$uiChanged) {
			unset($data['ui_mode']);
		}
		/* A new picture, from its own button or along with everything else. It is chosen in the list
		   too, so it isn't lost if something else on the page can't be saved. */
		$pictureOnly = ($form['op'] ?? '') === 'picture';
		$picture = array('ok' => true);
		if ($pictureOnly || (int) ($_FILES['picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
			$picture = choosology_picture_store($db, $user, is_array($_FILES['picture'] ?? null) ? $_FILES['picture'] : array(), true);
			if ($picture['ok']) {
				$data['pic'] = (string) $picture['id'];
			}
		}
		$result = $picture['ok'] ? choosology_account_save($db, $user, $pictureOnly ? array('pic' => $data['pic']) : $data) : $picture;
		if (!empty($result['ok']) && $pictureOnly) {
			$pictureSaved = true;
			$submitted = $data;
		} elseif (!empty($result['ok'])) {
			if ($uiChanged && ($result['ui_mode'] ?? '') === 'classic') {
				header('Location: ' . choosology_lite_url('switch.php?to=classic&next=' . rawurlencode('index.php#/mystuff')));
				exit;
			}
			header('Location: ' . choosology_lite_url('account.php?saved=' . (!empty($result['passwordChanged']) ? 'pw' : '1')));
			exit;
		} else {
			$error = (string) ($result['error'] ?? t('account.save.failed'));
			$submitted = $data;
		}
	}
}

require_once dirname(__DIR__) . '/lib/visit-helpers.php';
$account = choosology_member_load($db, $user);
if (!is_array($account)) {
	choosology_lite_header(array('title' => t('account.page.title_lite'), 'active' => 'account'));
	echo '<p class="lite-error">' . th('account.error.load_failed') . '</p>';
	choosology_lite_footer();
	exit;
}

$about = (string) ($submitted['about'] ?? $account['about'] ?? '');
$pic = trim((string) ($submitted['pic'] ?? $account['pic'] ?? ''));
$viewRestricted = (int) ($submitted['view_restricted'] ?? $account['view_restricted'] ?? 0) === 1;
$dateFmt = choosology_date_format_normalize((string) ($submitted['date_format'] ?? $account['date_format'] ?? CHOOSOLOGY_DATE_FMT_MDY));
$colorTheme = choosology_color_theme_normalize($submitted['color_theme'] ?? $account['color_theme'] ?? '');
$guideOn = choosology_guide_flag_on($submitted['guide_enabled'] ?? $account['guide_enabled'] ?? 1);
$clipboardAutoOn = choosology_clipboard_auto_flag($submitted['clipboard_auto'] ?? $account['clipboard_auto'] ?? null);
$bulletinOn = (int) ($submitted['newsletter'] ?? $account['newsletter'] ?? 0) === 1;
$bulletinPrefs = choosology_bulletin_prefs_normalize($submitted['bulletin_prefs'] ?? $account['bulletin_prefs'] ?? null);
$bulletinFreq = choosology_bulletin_freq_normalize((string) ($submitted['bulletin_freq'] ?? $account['bulletin_freq'] ?? ''));
$uiMode = choosology_ui_normalize((string) ($submitted['ui_mode'] ?? 'lite'));

$joined = trim((string) ($account['joined'] ?? ''));
$joinedLabel = ($joined !== '' && strpos($joined, '0000') !== 0) ? choosology_format_user_date($joined, 'date', $dateFmt) : '';
$counts = array('all' => 0, 'public' => 0);
$row = choosology_db_one($db, "SELECT COUNT(*) AS c, SUM(avail = 'public') AS p FROM advs WHERE user = ?", array($user));
if ($row !== null) {
	$counts = array('all' => (int) $row['c'], 'public' => (int) $row['p']);
}
$scrip = null;
if (function_exists('choosology_datascrip_balance')) {
	$scrip = choosology_datascrip_balance($db, $user);
}
$pics = getUserPics($user);
$picUrl = ($pic !== '' && $pic !== '0' && ctype_digit($pic)) ? getPicUrl((int) $pic, true) : '';

choosology_lite_header(array('title' => t('account.page.title_lite'), 'active' => 'account'));
$saved = choosology_get('saved');
if ($pictureSaved) {
	echo '<p class="lite-ok" role="status">' . th('account.picture.saved') . '</p>';
}
if ($saved !== '' && $error === '' && !$pictureSaved) {
	echo '<p class="lite-ok" role="status">' . th($saved === 'pw' ? 'account.save.saved_password' : 'account.save.saved') . '</p>';
}
if ($error !== '') {
	echo '<p class="lite-error" role="alert">' . $h($error) . '</p>';
}
?>
<fieldset class="lite-panel">
	<legend><?php echo th('account.page.title_lite'); ?></legend>
	<p><?php echo th('auth.signout.signed_in_as', array('name' => $user)); ?></p>
	<ul class="lite-account-facts">
		<li><?php echo th('account.facts.email', array(), array('email' => $account['email'] !== '' ? $h($account['email']) : '<span class="lite-muted">' . th('account.facts.email_none') . '</span>')); ?></li>
		<?php if ($joinedLabel !== '') { ?><li><?php echo th('account.facts.member_since', array('date' => $joinedLabel)); ?></li><?php } ?>
		<li><?php echo th('account.facts.experiments', array('all' => (int) $counts['all'], 'public' => (int) $counts['public'])); ?></li>
		<?php if ($scrip !== null) { ?><li><?php echo th('account.facts.datascrip', array(), array(
			'amount' => choosology_datascrip_format_html((int) $scrip),
			'link_start' => '<a href="' . $h(choosology_lite_url('ledger.php')) . '">',
			'link_end' => '</a>',
		)); ?></li><?php } ?>
	</ul>
	<p class="lite-muted"><?php echo th('account.facts.change_email'); ?></p>
</fieldset>

<form class="lite-form" method="post" enctype="multipart/form-data" action="<?php echo $h(choosology_lite_url('account.php')); ?>">
<input type="hidden" name="token" value="<?php echo $h($token); ?>">
<?php /* What Enter presses: the form's first button, and the picture's comes before Save. */ ?>
<button type="submit" name="op" value="save" class="write-enter" tabindex="-1" aria-hidden="true"></button>

<fieldset class="lite-panel">
	<legend><?php echo th('account.profile.legend'); ?></legend>
	<p><?php echo th('account.profile.image'); ?></p>
	<?php if ($picUrl !== '') { ?><p><img src="<?php echo $h($picUrl); ?>" alt="<?php echo ta('account.profile.current_image_alt'); ?>" class="lite-account-pic" onerror="this.hidden=true"></p><?php } ?>
	<label for="acct_picture"><?php echo th('account.picture.upload_lite'); ?></label>
	<input type="file" id="acct_picture" name="picture" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="acct_picture_hint">
	<p class="lite-muted" id="acct_picture_hint"><?php echo th('account.picture.hint', array('mb' => choosology_profile_picture_max_mb())); ?></p>
	<p><button type="submit" name="op" value="picture" class="lite-btn"><?php echo th('account.picture.use'); ?></button></p>
	<label for="acct_pic"><?php echo th('account.picture.or_choose'); ?></label>
	<select id="acct_pic" name="pic">
		<option value="0"<?php echo ($pic === '' || $pic === '0') ? ' selected' : ''; ?>><?php echo th('account.id.no_image'); ?></option>
		<?php foreach ($pics as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid < 1) { continue; }
			$label = (string) ($p['imagename'] ?? '');
			if ($label === '') { $label = (string) ($p['filename'] ?? ('#' . $pid)); }
			if ((string) ($p['user'] ?? '') === '&everyone') { $label = t('account.profile.shared_suffix', array('label' => $label)); }
			echo '<option value="' . $pid . '"' . ((string) $pid === $pic ? ' selected' : '') . '>' . $h($label) . '</option>';
		} ?>
	</select>
	<p class="lite-muted"><?php echo th('account.picture.manage', array(), array('link_start' => '<a href="' . $h(choosology_classic_url('mystuff')) . '">', 'link_end' => '</a>')); ?></p>

	<label for="acct_about"><?php echo th('account.bio.heading'); ?></label>
	<textarea id="acct_about" name="about" rows="6"><?php echo $h($about); ?></textarea>
	<p class="lite-muted"><?php echo th('account.bio.hint_lite', array('tags' => '<b>, <i>, <a href="...">, <p>, <br>')); ?></p>
</fieldset>

<fieldset class="lite-panel">
	<legend><?php echo th('account.settings.legend'); ?></legend>
	<input type="hidden" name="view_restricted" value="0">
	<label class="lite-check"><input type="checkbox" name="view_restricted" value="1"<?php echo $viewRestricted ? ' checked' : ''; ?>> <?php echo th('account.display.show_restricted'); ?></label>
	<p><?php echo choosology_label_settings_link('lite'); ?></p>

	<p><?php echo th('account.display.date_format'); ?></p>
	<label class="lite-radio"><input type="radio" name="date_format" value="mdy"<?php echo $dateFmt === 'mdy' ? ' checked' : ''; ?>> <?php echo th('account.display.date_mdy'); ?></label>
	<label class="lite-radio"><input type="radio" name="date_format" value="dmy"<?php echo $dateFmt === 'dmy' ? ' checked' : ''; ?>> <?php echo th('account.display.date_dmy'); ?></label>

	<p><?php echo th('account.display.theme'); ?></p>
<?php foreach (choosology_color_theme_names() as $themeKey => $themeName) { ?>
	<label class="lite-radio"><input type="radio" name="color_theme" value="<?php echo $themeKey; ?>"<?php echo $colorTheme === $themeKey ? ' checked' : ''; ?>> <?php echo htmlspecialchars($themeName, ENT_QUOTES, 'UTF-8'); ?></label>
<?php } ?>

	<input type="hidden" name="guide_enabled" value="0">
	<label class="lite-check"><input type="checkbox" name="guide_enabled" value="1"<?php echo $guideOn ? ' checked' : ''; ?>> <?php echo th('account.help.guide'); ?></label>

	<input type="hidden" name="clipboard_auto" value="0">
	<label class="lite-check"><input type="checkbox" name="clipboard_auto" value="1"<?php echo $clipboardAutoOn ? ' checked' : ''; ?>> <?php echo th('account.help.clipboard_lite'); ?></label>

	<p><?php echo th('account.bulletin.heading'); ?></p>
	<input type="hidden" name="bulletin_form" value="1">
	<input type="hidden" name="newsletter" value="0">
	<label class="lite-check"><input type="checkbox" name="newsletter" value="1"<?php echo $bulletinOn ? ' checked' : ''; ?>> <?php echo th('account.bulletin.opt_in'); ?></label>
	<div class="lite-subopts">
		<p class="lite-muted"><?php echo th('account.bulletin.carries'); ?></p>
<?php foreach (choosology_bulletin_sections() as $bKey => $bLabel) { ?>
		<input type="hidden" name="bulletin_<?php echo htmlspecialchars($bKey, ENT_QUOTES, 'UTF-8'); ?>" value="0">
		<label class="lite-check"><input type="checkbox" name="bulletin_<?php echo htmlspecialchars($bKey, ENT_QUOTES, 'UTF-8'); ?>" value="1"<?php echo in_array($bKey, $bulletinPrefs, true) ? ' checked' : ''; ?>> <?php echo htmlspecialchars($bLabel, ENT_QUOTES, 'UTF-8'); ?></label>
<?php } ?>
		<p class="lite-muted"><?php echo th('account.bulletin.how_often'); ?></p>
<?php foreach (choosology_bulletin_frequencies() as $fKey => $fDef) { ?>
		<label class="lite-radio"><input type="radio" name="bulletin_freq" value="<?php echo htmlspecialchars($fKey, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $bulletinFreq === $fKey ? ' checked' : ''; ?>> <?php echo htmlspecialchars($fDef['label'], ENT_QUOTES, 'UTF-8'); ?></label>
<?php } ?>
	</div>

	<p><?php echo th('account.display.interface'); ?></p>
	<input type="hidden" name="ui_mode_initial" value="lite">
	<label class="lite-radio"><input type="radio" name="ui_mode" value="lite"<?php echo $uiMode === 'lite' ? ' checked' : ''; ?>> <?php echo th('account.display.ui_lite_this'); ?></label>
	<label class="lite-radio"><input type="radio" name="ui_mode" value="classic"<?php echo $uiMode === 'classic' ? ' checked' : ''; ?>> <?php echo th('account.display.ui_classic'); ?></label>
	<p class="lite-muted"><?php echo th('account.display.ui_hint_lite'); ?></p>
</fieldset>

<fieldset class="lite-panel">
	<legend><?php echo th('account.password.heading_lite'); ?></legend>
	<p class="lite-muted"><?php echo th('account.password.keep_hint_lite'); ?></p>
	<label for="acct_current_password"><?php echo th('account.password.current'); ?></label>
	<input type="password" id="acct_current_password" name="current_password" autocomplete="current-password">
	<label for="acct_new_password"><?php echo th('account.password.new'); ?></label>
	<input type="password" id="acct_new_password" name="new_password" autocomplete="new-password">
	<label for="acct_confirm_password"><?php echo th('account.password.confirm'); ?></label>
	<input type="password" id="acct_confirm_password" name="confirm_password" autocomplete="new-password">
</fieldset>

<p><button type="submit" name="op" value="save" class="lite-btn"><?php echo th('account.save.button_lite'); ?></button></p>
</form>
<fieldset class="lite-panel lite-account-remove">
	<legend><?php echo th('account.remove.legend'); ?></legend>
	<p class="lite-account-remove-warn"><?php echo th('account.remove.warn'); ?></p>
	<form id="lite-remove-form" method="post" action="<?php echo htmlspecialchars(choosology_lite_url('account.php'), ENT_QUOTES, 'UTF-8'); ?>">
		<label for="lite_remove_password"><?php echo th('account.remove.password'); ?></label>
		<input type="password" id="lite_remove_password" autocomplete="current-password">
		<label class="lite-radio"><input type="checkbox" id="lite_remove_confirm"> <?php echo th('account.remove.understand'); ?></label>
		<p><button type="button" class="lite-btn" id="lite_remove"><?php echo th('account.remove.submit'); ?></button></p>
		<p id="lite_remove_status" role="status"></p>
	</form>
</fieldset>
<script>
(function () {
	var msg = <?php echo json_encode(array(
		'checkBox' => t('account.remove.check_box'),
		'typePassword' => t('account.remove.type_password'),
		'confirm' => t('account.remove.confirm'),
		'nothingRemoved' => t('account.remove.nothing_removed'),
	), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
	var btn = document.getElementById("lite_remove");
	if (!btn) return;
	btn.addEventListener("click", function () {
		var password = (document.getElementById("lite_remove_password") || {}).value || "";
		var status = document.getElementById("lite_remove_status");
		var checked = document.getElementById("lite_remove_confirm") && document.getElementById("lite_remove_confirm").checked;
		status.textContent = "";
		if (!checked) {
			status.textContent = msg.checkBox;
			return;
		}
		if (!password) {
			status.textContent = msg.typePassword;
			return;
		}
		if (!window.confirm(msg.confirm)) {
			return;
		}
		btn.disabled = true;
		fetch(<?php echo json_encode(choosology_site_url('ajax/removeaccount.php')); ?>, {
			method: "POST",
			credentials: "same-origin",
			headers: { "Content-Type": "application/json" },
			body: JSON.stringify({ password: password, confirm: 1 })
		}).then(function (res) { return res.json(); }).then(function (data) {
			if (data && data.ok) {
				window.location.href = <?php echo json_encode(choosology_lite_url('index.php')); ?>;
				return;
			}
			status.textContent = (data && data.error) ? data.error : msg.nothingRemoved;
			btn.disabled = false;
		}).catch(function () {
			status.textContent = msg.nothingRemoved;
			btn.disabled = false;
		});
	});
})();
</script>
<?php
choosology_lite_footer();
