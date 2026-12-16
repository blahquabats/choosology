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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	/* connect.php escapes $_POST; read what was actually typed. */
	$rawBody = file_get_contents('php://input');
	$form = choosology_raw_form_fields($rawBody === false ? '' : $rawBody);
	if (!hash_equals($token, (string) ($form['token'] ?? ''))) {
		$error = 'This form expired. Nothing was saved; please try again.';
	} else {
		$data = array();
		foreach (array('about', 'pic', 'view_restricted', 'date_format', 'guide_enabled', 'clipboard_auto', 'newsletter', 'bulletin_freq', 'ui_mode', 'current_password', 'new_password', 'confirm_password') as $k) {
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
		$result = choosology_account_save($db, $user, $data);
		if (!empty($result['ok'])) {
			if ($uiChanged && ($result['ui_mode'] ?? '') === 'classic') {
				header('Location: ' . choosology_lite_url('switch.php?to=classic&next=' . rawurlencode('index.php#/mystuff')));
				exit;
			}
			header('Location: ' . choosology_lite_url('account.php?saved=' . (!empty($result['passwordChanged']) ? 'pw' : '1')));
			exit;
		}
		$error = (string) ($result['error'] ?? 'Could not save.');
		$submitted = $data;
	}
}

$escUser = mysqli_real_escape_string($db, $user);
require_once dirname(__DIR__) . '/lib/visit-helpers.php';
choosology_visit_ensure_schema($db);
choosology_bulletin_ensure_schema($db);
$res = mysqli_query($db, "SELECT name, email, joined, about, pic, view_restricted, date_format, guide_enabled, clipboard_auto, newsletter, bulletin_prefs, bulletin_freq, ui_mode FROM users WHERE name = '$escUser' LIMIT 1");
$account = $res ? mysqli_fetch_assoc($res) : null;
if (!is_array($account)) {
	choosology_lite_header(array('title' => 'My Account', 'active' => 'account'));
	echo '<p class="lite-error">Could not load your account.</p>';
	choosology_lite_footer();
	exit;
}

$about = (string) ($submitted['about'] ?? $account['about'] ?? '');
$pic = trim((string) ($submitted['pic'] ?? $account['pic'] ?? ''));
$viewRestricted = (int) ($submitted['view_restricted'] ?? $account['view_restricted'] ?? 0) === 1;
$dateFmt = choosology_date_format_normalize((string) ($submitted['date_format'] ?? $account['date_format'] ?? CHOOSOLOGY_DATE_FMT_MDY));
$guideOn = choosology_guide_flag_on($submitted['guide_enabled'] ?? $account['guide_enabled'] ?? 1);
$clipboardAutoOn = choosology_clipboard_auto_flag($submitted['clipboard_auto'] ?? $account['clipboard_auto'] ?? null);
$bulletinOn = (int) ($submitted['newsletter'] ?? $account['newsletter'] ?? 0) === 1;
$bulletinPrefs = choosology_bulletin_prefs_normalize($submitted['bulletin_prefs'] ?? $account['bulletin_prefs'] ?? null);
$bulletinFreq = choosology_bulletin_freq_normalize((string) ($submitted['bulletin_freq'] ?? $account['bulletin_freq'] ?? ''));
$uiMode = choosology_ui_normalize((string) ($submitted['ui_mode'] ?? 'lite'));

$joined = trim((string) ($account['joined'] ?? ''));
$joinedLabel = ($joined !== '' && strpos($joined, '0000') !== 0) ? choosology_format_user_date($joined, 'date', $dateFmt) : '';
$counts = array('all' => 0, 'public' => 0);
$cr = mysqli_query($db, "SELECT COUNT(*) AS c, SUM(avail = 'public') AS p FROM advs WHERE user = '$escUser'");
if ($cr && ($row = mysqli_fetch_assoc($cr))) {
	$counts = array('all' => (int) $row['c'], 'public' => (int) $row['p']);
}
$scrip = null;
if (function_exists('choosology_datascrip_balance')) {
	$scrip = choosology_datascrip_balance($db, $user);
}
$pics = getUserPics($user);
$picUrl = ($pic !== '' && $pic !== '0' && ctype_digit($pic)) ? getPicUrl((int) $pic, true) : '';

choosology_lite_header(array('title' => 'My Account', 'active' => 'account'));
$saved = (string) ($_GET['saved'] ?? '');
if ($saved !== '' && $error === '') {
	echo '<p class="lite-ok" role="status">' . ($saved === 'pw' ? 'Saved. Password updated.' : 'Saved.') . '</p>';
}
if ($error !== '') {
	echo '<p class="lite-error" role="alert">' . $h($error) . '</p>';
}
?>
<fieldset class="lite-panel">
	<legend>My Account</legend>
	<p>Signed in as <strong><?php echo $h($user); ?></strong>.</p>
	<ul class="lite-account-facts">
		<li>Email: <?php echo $account['email'] !== '' ? $h($account['email']) : '<span class="lite-muted">none on file</span>'; ?></li>
		<?php if ($joinedLabel !== '') { ?><li>Lab member since <?php echo $h($joinedLabel); ?></li><?php } ?>
		<li>Experiments: <?php echo (int) $counts['all']; ?> (<?php echo (int) $counts['public']; ?> public)</li>
		<?php if ($scrip !== null) { ?><li>DataScrip: <?php echo choosology_datascrip_format_html((int) $scrip); ?> · <a href="<?php echo $h(choosology_lite_url('ledger.php')); ?>">Ledger</a></li><?php } ?>
	</ul>
	<p class="lite-muted">To change your email address, write to admin@choosology.com.</p>
</fieldset>

<form class="lite-form" method="post" action="<?php echo $h(choosology_lite_url('account.php')); ?>">
<input type="hidden" name="token" value="<?php echo $h($token); ?>">

<fieldset class="lite-panel">
	<legend>Profile</legend>
	<label for="acct_pic">Profile image</label>
	<?php if ($picUrl !== '') { ?><p><img src="<?php echo $h($picUrl); ?>" alt="Current profile image" class="lite-account-pic" onerror="this.hidden=true"></p><?php } ?>
	<select id="acct_pic" name="pic">
		<option value="0"<?php echo ($pic === '' || $pic === '0') ? ' selected' : ''; ?>>No image</option>
		<?php foreach ($pics as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid < 1) { continue; }
			$label = (string) ($p['imagename'] ?? '');
			if ($label === '') { $label = (string) ($p['filename'] ?? ('#' . $pid)); }
			if ((string) ($p['user'] ?? '') === '&everyone') { $label .= ' (shared)'; }
			echo '<option value="' . $pid . '"' . ((string) $pid === $pic ? ' selected' : '') . '>' . $h($label) . '</option>';
		} ?>
	</select>
	<p class="lite-muted">Upload new images from My Office &rarr; Resources in <a href="<?php echo $h(choosology_classic_url('mystuff')); ?>">Classic</a>.</p>

	<label for="acct_about">Bio blurb</label>
	<textarea id="acct_about" name="about" rows="6"><?php echo $h($about); ?></textarea>
	<p class="lite-muted">Up to 400 characters, not counting formatting. Basic HTML works: &lt;b&gt;, &lt;i&gt;, &lt;a href="..."&gt;, &lt;p&gt;, &lt;br&gt;.</p>
</fieldset>

<fieldset class="lite-panel">
	<legend>Settings</legend>
	<input type="hidden" name="view_restricted" value="0">
	<label class="lite-check"><input type="checkbox" name="view_restricted" value="1"<?php echo $viewRestricted ? ' checked' : ''; ?>> Show restricted adventures when browsing</label>

	<p>Date format</p>
	<label class="lite-radio"><input type="radio" name="date_format" value="mdy"<?php echo $dateFmt === 'mdy' ? ' checked' : ''; ?>> mm/dd/yyyy</label>
	<label class="lite-radio"><input type="radio" name="date_format" value="dmy"<?php echo $dateFmt === 'dmy' ? ' checked' : ''; ?>> dd/mm/yyyy</label>

	<input type="hidden" name="guide_enabled" value="0">
	<label class="lite-check"><input type="checkbox" name="guide_enabled" value="1"<?php echo $guideOn ? ' checked' : ''; ?>> Lab guide offers help the first time I open a tool</label>

	<input type="hidden" name="clipboard_auto" value="0">
	<label class="lite-check"><input type="checkbox" name="clipboard_auto" value="1"<?php echo $clipboardAutoOn ? ' checked' : ''; ?>> Open my clipboard (in Classic) by itself when I come back after a few days away</label>

	<p>Lab bulletin (email)</p>
	<input type="hidden" name="bulletin_form" value="1">
	<input type="hidden" name="newsletter" value="0">
	<label class="lite-check"><input type="checkbox" name="newsletter" value="1"<?php echo $bulletinOn ? ' checked' : ''; ?>> Send me the Lab bulletin: an occasional email written from my own activity</label>
	<div class="lite-subopts">
		<p class="lite-muted">What it carries (a section with nothing new is left out):</p>
<?php foreach (choosology_bulletin_sections() as $bKey => $bLabel) { ?>
		<input type="hidden" name="bulletin_<?php echo htmlspecialchars($bKey, ENT_QUOTES, 'UTF-8'); ?>" value="0">
		<label class="lite-check"><input type="checkbox" name="bulletin_<?php echo htmlspecialchars($bKey, ENT_QUOTES, 'UTF-8'); ?>" value="1"<?php echo in_array($bKey, $bulletinPrefs, true) ? ' checked' : ''; ?>> <?php echo htmlspecialchars($bLabel, ENT_QUOTES, 'UTF-8'); ?></label>
<?php } ?>
		<p class="lite-muted">How often:</p>
<?php foreach (choosology_bulletin_frequencies() as $fKey => $fDef) { ?>
		<label class="lite-radio"><input type="radio" name="bulletin_freq" value="<?php echo htmlspecialchars($fKey, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $bulletinFreq === $fKey ? ' checked' : ''; ?>> <?php echo htmlspecialchars($fDef['label'], ENT_QUOTES, 'UTF-8'); ?></label>
<?php } ?>
	</div>

	<p>Interface</p>
	<input type="hidden" name="ui_mode_initial" value="lite">
	<label class="lite-radio"><input type="radio" name="ui_mode" value="lite"<?php echo $uiMode === 'lite' ? ' checked' : ''; ?>> Lite (this layout)</label>
	<label class="lite-radio"><input type="radio" name="ui_mode" value="classic"<?php echo $uiMode === 'classic' ? ' checked' : ''; ?>> Classic</label>
	<p class="lite-muted">Choosing Classic saves your preference and opens Classic after you save.</p>
</fieldset>

<fieldset class="lite-panel">
	<legend>Change password</legend>
	<p class="lite-muted">Leave these empty to keep your current password.</p>
	<label for="acct_current_password">Current password</label>
	<input type="password" id="acct_current_password" name="current_password" autocomplete="current-password">
	<label for="acct_new_password">New password</label>
	<input type="password" id="acct_new_password" name="new_password" autocomplete="new-password">
	<label for="acct_confirm_password">Confirm new password</label>
	<input type="password" id="acct_confirm_password" name="confirm_password" autocomplete="new-password">
</fieldset>

<p><button type="submit" class="lite-btn">Save my account</button></p>
</form>
<fieldset class="lite-panel lite-account-remove">
	<legend>Remove profile and submitted content</legend>
	<p class="lite-account-remove-warn">This cannot be undone. Your account, login, uploaded images, ratings, and experiments will be removed from browse, search, and play. A placeholder stays so other people&rsquo;s activity still has a target. Your comments stay visible as &ldquo;[deleted]&rdquo; by &ldquo;[deleted user]&rdquo;.</p>
	<form id="lite-remove-form" method="post" action="<?php echo htmlspecialchars(choosology_lite_url('account.php'), ENT_QUOTES, 'UTF-8'); ?>">
		<label for="lite_remove_password">Type your current password</label>
		<input type="password" id="lite_remove_password" autocomplete="current-password">
		<label class="lite-radio"><input type="checkbox" id="lite_remove_confirm"> I understand this cannot be undone.</label>
		<p><button type="button" class="lite-btn" id="lite_remove">Remove my profile and content</button></p>
		<p id="lite_remove_status" role="status"></p>
	</form>
</fieldset>
<script>
(function () {
	var btn = document.getElementById("lite_remove");
	if (!btn) return;
	btn.addEventListener("click", function () {
		var password = (document.getElementById("lite_remove_password") || {}).value || "";
		var status = document.getElementById("lite_remove_status");
		var checked = document.getElementById("lite_remove_confirm") && document.getElementById("lite_remove_confirm").checked;
		status.textContent = "";
		if (!checked) {
			status.textContent = "Check the box. This cannot be undone.";
			return;
		}
		if (!password) {
			status.textContent = "Type your current password.";
			return;
		}
		if (!window.confirm("Remove your profile and submitted content? This cannot be undone.")) {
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
			status.textContent = (data && data.error) ? data.error : "Nothing was removed.";
			btn.disabled = false;
		}).catch(function () {
			status.textContent = "Nothing was removed.";
			btn.disabled = false;
		});
	});
})();
</script>
<?php
choosology_lite_footer();
