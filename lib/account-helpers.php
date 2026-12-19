<?php
/**
 * Account / profile helpers.
 * The HTML and validation helpers are pure (safe without connect.php);
 * choosology_account_save() needs a database connection.
 */

require_once __DIR__ . '/choosology-core.php';
require_once __DIR__ . '/password-helpers.php';
require_once __DIR__ . '/bulletin-helpers.php';

function choosology_account_plain_len(string $html): int
{
	$plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
	if (function_exists('mb_strlen')) {
		return mb_strlen($plain, 'UTF-8');
	}
	return strlen($plain);
}

function choosology_account_sanitize_about(string $html): string
{
	$html = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html);
	$html = strip_tags((string) $html, '<p><br><strong><em><b><i><a><ul><ol><li><blockquote><span>');
	$html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
	$html = preg_replace('/href\s*=\s*([\'"])\s*javascript:[^\'"]*\1/i', 'href="#"', $html);
	$html = preg_replace_callback('/\sstyle\s*=\s*([\'"])(.*?)\1/is', static function (array $m): string {
		$safe = array();
		$decls = explode(';', (string) $m[2]);
		foreach ($decls as $decl) {
			$parts = explode(':', $decl, 2);
			if (count($parts) !== 2) {
				continue;
			}
			$prop = strtolower(trim($parts[0]));
			$value = trim($parts[1]);
			if (!in_array($prop, array('color', 'background-color'), true)) {
				continue;
			}
			if (preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[0-9.\s,%]+\)|[a-zA-Z]+)$/', $value)) {
				$safe[] = $prop . ': ' . $value;
			}
		}
		return count($safe) > 0 ? ' style="' . htmlspecialchars(implode('; ', $safe), ENT_QUOTES, 'UTF-8') . '"' : '';
	}, $html);
	return (string) $html;
}

/**
 * Validate and normalize an account-settings submission. No database access.
 *
 * A key missing from $data leaves that setting unchanged (null in the result), so the
 * full Classic form and the Lite form share one path. Password fields change the password
 * only when at least one of them is filled in.
 *
 * @param array<string,mixed> $data Submitted values (about, pic, view_restricted, date_format,
 *                                  guide_enabled, clipboard_auto, newsletter, bulletin_prefs, bulletin_freq,
 *                                  ui_mode, current_password, new_password, confirm_password)
 * @param string $storedPassHash users.pass of the signed-in account
 * @return array{ok:bool,error?:string,about:?string,pic:?string,view_restricted:?int,date_format:?string,guide_enabled:?int,clipboard_auto:?int,newsletter:?int,bulletin_prefs:?string,bulletin_freq:?string,ui_mode:?string,new_pass_hash:?string}
 */
function choosology_account_validate_input(array $data, string $storedPassHash): array
{
	$out = array(
		'ok' => false,
		'about' => null,
		'pic' => null,
		'view_restricted' => null,
		'date_format' => null,
		'guide_enabled' => null,
		'clipboard_auto' => null,
		'newsletter' => null,
		'bulletin_prefs' => null,
		'bulletin_freq' => null,
		'ui_mode' => null,
		'new_pass_hash' => null,
	);
	$fail = static function (string $msg) use (&$out): array {
		$out['error'] = $msg;
		return $out;
	};

	if (array_key_exists('about', $data)) {
		$aboutRaw = (string) $data['about'];
		if (choosology_account_plain_len($aboutRaw) > 400) {
			return $fail('Bio must be 400 characters or fewer, not counting formatting.');
		}
		$out['about'] = choosology_account_sanitize_about($aboutRaw);
	}

	if (array_key_exists('pic', $data)) {
		$picRaw = trim((string) $data['pic']);
		if ($picRaw === '' || $picRaw === '0') {
			$out['pic'] = '0';
		} elseif (ctype_digit($picRaw)) {
			$out['pic'] = (string) (int) $picRaw;
		} else {
			return $fail('Invalid profile image.');
		}
	}

	if (array_key_exists('view_restricted', $data)) {
		$out['view_restricted'] = !empty($data['view_restricted']) && (string) $data['view_restricted'] !== '0' ? 1 : 0;
	}
	if (array_key_exists('date_format', $data)) {
		$out['date_format'] = choosology_date_format_normalize((string) $data['date_format']);
	}
	if (array_key_exists('guide_enabled', $data)) {
		$out['guide_enabled'] = choosology_guide_flag_on($data['guide_enabled']) ? 1 : 0;
	}
	if (array_key_exists('clipboard_auto', $data)) {
		$out['clipboard_auto'] = !empty($data['clipboard_auto']) && (string) $data['clipboard_auto'] !== '0' ? 1 : 0;
	}
	if (array_key_exists('newsletter', $data)) {
		$out['newsletter'] = !empty($data['newsletter']) && (string) $data['newsletter'] !== '0' ? 1 : 0;
	}
	if (array_key_exists('bulletin_prefs', $data)) {
		$out['bulletin_prefs'] = implode(',', choosology_bulletin_prefs_normalize(is_array($data['bulletin_prefs']) ? $data['bulletin_prefs'] : (string) $data['bulletin_prefs']));
	}
	if (array_key_exists('bulletin_freq', $data)) {
		$out['bulletin_freq'] = choosology_bulletin_freq_normalize((string) $data['bulletin_freq']);
	}
	if (array_key_exists('ui_mode', $data)) {
		$out['ui_mode'] = strtolower(trim((string) $data['ui_mode'])) === 'lite' ? 'lite' : 'classic';
	}

	$current = (string) ($data['current_password'] ?? '');
	$new = (string) ($data['new_password'] ?? '');
	$confirm = (string) ($data['confirm_password'] ?? '');
	if ($current !== '' || $new !== '' || $confirm !== '') {
		if ($current === '' || $new === '' || $confirm === '') {
			return $fail('Fill out all password fields to change your password.');
		}
		if ($new !== $confirm) {
			return $fail('New password confirmation does not match.');
		}
		if (strlen($new) < 5) {
			return $fail('New password must be at least 5 characters.');
		}
		if (strlen($new) > CHOOSOLOGY_PASSWORD_MAX_BYTES) {
			return $fail('New password is too long (' . CHOOSOLOGY_PASSWORD_MAX_BYTES . ' characters max).');
		}
		if (!choosology_password_verify($current, $storedPassHash)) {
			return $fail('Current password is incorrect.');
		}
		$out['new_pass_hash'] = choosology_password_hash($new);
	}

	$out['ok'] = true;
	return $out;
}

/**
 * Save the signed-in user's account settings (Classic ajax/saveaccount.php and Lite lite/account.php).
 *
 * @param array<string,mixed> $data See choosology_account_validate_input()
 * @return array{ok:int,error?:string,passwordChanged?:bool,date_format?:string,guide_enabled?:int,clipboard_auto?:int,ui_mode?:string}
 */
function choosology_account_save(mysqli $db, string $user, array $data): array
{
	require_once __DIR__ . '/date-format-helpers.php';
	require_once __DIR__ . '/guide-helpers.php';
	require_once __DIR__ . '/lite-helpers.php';
	require_once __DIR__ . '/visit-helpers.php';
	require_once __DIR__ . '/bulletin-helpers.php';

	$escUser = mysqli_real_escape_string($db, $user);
	$res = mysqli_query($db, "SELECT name, pass FROM users WHERE name = '$escUser' LIMIT 1");
	$account = $res ? mysqli_fetch_assoc($res) : null;
	if (!is_array($account)) {
		return array('ok' => 0, 'error' => 'Account not found.');
	}

	$v = choosology_account_validate_input($data, (string) ($account['pass'] ?? ''));
	if (!$v['ok']) {
		return array('ok' => 0, 'error' => (string) $v['error']);
	}

	if ($v['pic'] !== null && $v['pic'] !== '0') {
		$picId = (int) $v['pic'];
		$pr = mysqli_query($db, "SELECT id, user FROM pics WHERE id = '$picId' LIMIT 1");
		$picRow = $pr ? mysqli_fetch_assoc($pr) : null;
		if (!is_array($picRow)) {
			return array('ok' => 0, 'error' => 'Profile image not found.');
		}
		$owner = (string) ($picRow['user'] ?? '');
		if ($owner !== $user && $owner !== '&everyone') {
			return array('ok' => 0, 'error' => 'You may not use that profile image.');
		}
	}

	choosology_date_format_ensure_schema($db);
	choosology_guide_ensure_schema($db);
	choosology_ui_mode_ensure_schema($db);
	choosology_visit_ensure_schema($db);
	choosology_bulletin_ensure_schema($db);

	$sets = array();
	if ($v['about'] !== null) {
		$sets[] = "about = '" . mysqli_real_escape_string($db, $v['about']) . "'";
	}
	if ($v['pic'] !== null) {
		$sets[] = "pic = '" . (int) $v['pic'] . "'";
	}
	if ($v['view_restricted'] !== null) {
		$sets[] = "view_restricted = '" . (int) $v['view_restricted'] . "'";
	}
	if ($v['date_format'] !== null) {
		$sets[] = "date_format = '" . mysqli_real_escape_string($db, $v['date_format']) . "'";
	}
	if ($v['guide_enabled'] !== null) {
		$sets[] = "guide_enabled = '" . (int) $v['guide_enabled'] . "'";
	}
	if ($v['clipboard_auto'] !== null) {
		$sets[] = "clipboard_auto = '" . (int) $v['clipboard_auto'] . "'";
	}
	if ($v['newsletter'] !== null) {
		$sets[] = "newsletter = '" . (int) $v['newsletter'] . "'";
	}
	if ($v['bulletin_prefs'] !== null) {
		$sets[] = "bulletin_prefs = '" . mysqli_real_escape_string($db, $v['bulletin_prefs']) . "'";
	}
	if ($v['bulletin_freq'] !== null) {
		$sets[] = "bulletin_freq = '" . mysqli_real_escape_string($db, $v['bulletin_freq']) . "'";
	}
	if ($v['new_pass_hash'] !== null) {
		choosology_password_ensure_schema($db);
		$sets[] = "pass = '" . mysqli_real_escape_string($db, $v['new_pass_hash']) . "'";
	}
	if ($sets && !mysqli_query($db, 'UPDATE users SET ' . implode(', ', $sets) . " WHERE name = '$escUser' LIMIT 1")) {
		return array('ok' => 0, 'error' => 'Could not save account settings.');
	}

	if ($v['view_restricted'] !== null) {
		$_SESSION['view_restricted'] = $v['view_restricted'];
	}
	if ($v['date_format'] !== null) {
		choosology_date_format_cookie_set($v['date_format']);
	}
	if ($v['guide_enabled'] !== null) {
		choosology_guide_cookie_set($v['guide_enabled'] === 1);
	}
	if ($v['ui_mode'] !== null) {
		choosology_ui_save_preference($db, $v['ui_mode']);
	}
	if ($v['clipboard_auto'] === 0) {
		$_SESSION['clipboard_auto_pending'] = 0;
	}

	return array(
		'ok' => 1,
		'passwordChanged' => $v['new_pass_hash'] !== null,
		'date_format' => $v['date_format'] ?? choosology_date_format_preferred($db),
		'guide_enabled' => $v['guide_enabled'] ?? (choosology_guide_enabled($db) ? 1 : 0),
		'clipboard_auto' => $v['clipboard_auto'],
		'ui_mode' => $v['ui_mode'] ?? choosology_ui_preferred_mode($db),
	);
}
