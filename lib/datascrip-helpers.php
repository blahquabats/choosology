<?php
/**
 * DataScrip — in-lab currency.
 * UI glyph: images/datascrip.png (U+20C3 has poor font support).
 */

require_once __DIR__ . '/choosology-core.php';

/** Plain-text / alt fallback for the DataScrip glyph (U+20C3). */
function choosology_datascrip_sign(): string
{
	return "\u{20C3}";
}

/** Site URL for the DataScrip glyph image. */
function choosology_datascrip_sign_url(): string
{
	if (function_exists('choosology_site_url')) {
		return choosology_site_url('images/datascrip.png');
	}
	return '/images/datascrip.png';
}

/**
 * Inline <img> for the DataScrip glyph.
 *
 * @param string $extraClass Optional extra CSS class(es).
 */
function choosology_datascrip_sign_html(string $extraClass = ''): string
{
	$class = trim('datascrip-sign ' . $extraClass);
	$url = htmlspecialchars(choosology_datascrip_sign_url(), ENT_QUOTES, 'UTF-8');
	$alt = htmlspecialchars(choosology_datascrip_sign(), ENT_QUOTES, 'UTF-8');
	$classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');
	return '<img class="' . $classAttr . '" src="' . $url . '" alt="' . $alt . '" width="14" height="12" decoding="async">';
}

function choosology_datascrip_format(int $amount, bool $withSign = true): string
{
	$n = number_format($amount, 0, '.', ',');
	if (!$withSign) {
		return $n;
	}
	return choosology_datascrip_sign() . ' ' . $n;
}

/** HTML amount with image glyph (for UI). */
function choosology_datascrip_format_html(int $amount, bool $withSign = true): string
{
	$n = htmlspecialchars(number_format($amount, 0, '.', ','), ENT_QUOTES, 'UTF-8');
	if (!$withSign) {
		return $n;
	}
	return '<span class="datascrip-amt">' . choosology_datascrip_sign_html() . '&nbsp;' . $n . '</span>';
}

/**
 * Reward amounts for achievements and recurring activities.
 *
 * @return array{achievements: array<string,int>, activities: array<string,int>}
 */
function choosology_datascrip_reward_catalog(): array
{
	return array(
		'achievements' => array(
			'lab_initiate' => 25,
			'screenwright' => 15,
			'field_release' => 40,
			'terminal_specimen' => 10,
			'clipboard_clerk' => 10,
			'scribbler' => 10,
			'taskmaster' => 10,
			'results_analyst' => 15,
			'orientation_complete' => 20,
		),
		'activities' => array(
			'daily_login' => 5,
			'daily_play' => 3,
			'ending_find' => 2,
		),
	);
}

function choosology_datascrip_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;

	try {
		mysqli_query(
			$db,
			'CREATE TABLE IF NOT EXISTS datascrip_balances (
				uname varchar(45) NOT NULL,
				balance int NOT NULL DEFAULT 0,
				updated_at datetime NOT NULL,
				PRIMARY KEY (uname)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
		);
		mysqli_query(
			$db,
			'CREATE TABLE IF NOT EXISTS datascrip_ledger (
				id int unsigned NOT NULL AUTO_INCREMENT,
				uname varchar(45) NOT NULL,
				amount int NOT NULL,
				balance_after int NOT NULL,
				reason_key varchar(64) NOT NULL,
				memo varchar(255) NOT NULL DEFAULT \'\',
				actor varchar(45) DEFAULT NULL,
				idempotency_key varchar(128) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY datascrip_ledger_user_idem (uname, idempotency_key),
				KEY datascrip_ledger_user_created (uname, created_at),
				KEY datascrip_ledger_created (created_at)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
		);
	} catch (Throwable $e) {
		$done = false;
	}
}

function choosology_datascrip_balance(mysqli $db, string $uname): int
{
	$uname = trim($uname);
	if ($uname === '') {
		return 0;
	}
	choosology_datascrip_ensure_schema($db);
	$esc = mysqli_real_escape_string($db, $uname);
	$r = mysqli_query($db, "SELECT balance FROM datascrip_balances WHERE uname = '$esc' LIMIT 1");
	if ($r && ($row = mysqli_fetch_assoc($r))) {
		return (int) ($row['balance'] ?? 0);
	}
	return 0;
}

/**
 * Credit (positive) or debit (negative) DataScrip. Idempotent on (uname, idempotency_key).
 *
 * @return array{ok:bool,applied:bool,balance:int,amount:int,id?:int,error?:string}
 */
function choosology_datascrip_apply(
	mysqli $db,
	string $uname,
	int $amount,
	string $reasonKey,
	string $memo = '',
	?string $actor = null,
	?string $idempotencyKey = null
): array {
	$uname = trim($uname);
	$reasonKey = trim($reasonKey);
	$memo = trim($memo);
	if ($uname === '' || $reasonKey === '' || $amount === 0) {
		return array('ok' => false, 'applied' => false, 'balance' => 0, 'amount' => 0, 'error' => t('office.scrip.error_grant'));
	}
	if (strlen($memo) > 255) {
		$memo = substr($memo, 0, 255);
	}
	if (strlen($reasonKey) > 64) {
		$reasonKey = substr($reasonKey, 0, 64);
	}
	choosology_datascrip_ensure_schema($db);

	if ($idempotencyKey === null || $idempotencyKey === '') {
		$idempotencyKey = $reasonKey . ':' . bin2hex(random_bytes(8));
	}
	if (strlen($idempotencyKey) > 128) {
		$idempotencyKey = substr($idempotencyKey, 0, 128);
	}

	$escU = mysqli_real_escape_string($db, $uname);
	$escReason = mysqli_real_escape_string($db, $reasonKey);
	$escMemo = mysqli_real_escape_string($db, $memo);
	$escIdem = mysqli_real_escape_string($db, $idempotencyKey);
	$escActor = $actor !== null && $actor !== ''
		? ("'" . mysqli_real_escape_string($db, $actor) . "'")
		: 'NULL';

	$dup = mysqli_query(
		$db,
		"SELECT id, balance_after FROM datascrip_ledger
		 WHERE uname = '$escU' AND idempotency_key = '$escIdem' LIMIT 1"
	);
	if ($dup && ($drow = mysqli_fetch_assoc($dup))) {
		return array(
			'ok' => true,
			'applied' => false,
			'balance' => (int) ($drow['balance_after'] ?? choosology_datascrip_balance($db, $uname)),
			'amount' => $amount,
			'id' => (int) ($drow['id'] ?? 0),
		);
	}

	mysqli_begin_transaction($db);
	try {
		$br = mysqli_query($db, "SELECT balance FROM datascrip_balances WHERE uname = '$escU' LIMIT 1 FOR UPDATE");
		$balance = 0;
		$hasRow = false;
		if ($br && ($brow = mysqli_fetch_assoc($br))) {
			$hasRow = true;
			$balance = (int) ($brow['balance'] ?? 0);
		}
		$newBal = $balance + $amount;
		if ($newBal < 0) {
			mysqli_rollback($db);
			return array(
				'ok' => false,
				'applied' => false,
				'balance' => $balance,
				'amount' => $amount,
				'error' => t('office.scrip.error_insufficient'),
			);
		}
		if ($hasRow) {
			mysqli_query($db, "UPDATE datascrip_balances SET balance = $newBal, updated_at = NOW() WHERE uname = '$escU'");
		} else {
			mysqli_query(
				$db,
				"INSERT INTO datascrip_balances (uname, balance, updated_at) VALUES ('$escU', $newBal, NOW())"
			);
		}
		$amt = (int) $amount;
		$okIns = mysqli_query(
			$db,
			"INSERT INTO datascrip_ledger
				(uname, amount, balance_after, reason_key, memo, actor, idempotency_key, created_at)
			 VALUES
				('$escU', $amt, $newBal, '$escReason', '$escMemo', $escActor, '$escIdem', NOW())"
		);
		if (!$okIns) {
			mysqli_rollback($db);
			/* Unique race: treat as already applied */
			$dup2 = mysqli_query(
				$db,
				"SELECT id, balance_after FROM datascrip_ledger
				 WHERE uname = '$escU' AND idempotency_key = '$escIdem' LIMIT 1"
			);
			if ($dup2 && ($d2 = mysqli_fetch_assoc($dup2))) {
				return array(
					'ok' => true,
					'applied' => false,
					'balance' => (int) ($d2['balance_after'] ?? 0),
					'amount' => $amount,
					'id' => (int) ($d2['id'] ?? 0),
				);
			}
			return array('ok' => false, 'applied' => false, 'balance' => $balance, 'amount' => $amount, 'error' => t('office.scrip.error_write'));
		}
		$id = (int) mysqli_insert_id($db);
		mysqli_commit($db);
		return array('ok' => true, 'applied' => true, 'balance' => $newBal, 'amount' => $amount, 'id' => $id);
	} catch (Throwable $e) {
		mysqli_rollback($db);
		return array('ok' => false, 'applied' => false, 'balance' => choosology_datascrip_balance($db, $uname), 'amount' => $amount, 'error' => t('office.scrip.error_transaction'));
	}
}

/**
 * @return list<array{id:int,amount:int,balance_after:int,reason_key:string,memo:string,actor:?string,created_at:string,label:string}>
 */
function choosology_datascrip_ledger_entries(mysqli $db, string $uname, int $limit = 20, int $offset = 0): array
{
	$uname = trim($uname);
	if ($uname === '') {
		return array();
	}
	choosology_datascrip_ensure_schema($db);
	$limit = max(1, min(100, $limit));
	$offset = max(0, $offset);
	$esc = mysqli_real_escape_string($db, $uname);
	$r = mysqli_query(
		$db,
		"SELECT id, amount, balance_after, reason_key, memo, actor, idempotency_key, created_at
		 FROM datascrip_ledger
		 WHERE uname = '$esc'
		 ORDER BY created_at DESC, id DESC
		 LIMIT $limit OFFSET $offset"
	);
	$out = array();
	if (!$r) {
		return $out;
	}
	while ($row = mysqli_fetch_assoc($r)) {
		$out[] = array(
			'id' => (int) ($row['id'] ?? 0),
			'amount' => (int) ($row['amount'] ?? 0),
			'balance_after' => (int) ($row['balance_after'] ?? 0),
			'reason_key' => (string) ($row['reason_key'] ?? ''),
			'memo' => (string) ($row['memo'] ?? ''),
			'actor' => isset($row['actor']) && $row['actor'] !== null && $row['actor'] !== '' ? (string) $row['actor'] : null,
			'created_at' => (string) ($row['created_at'] ?? ''),
			'label' => choosology_datascrip_entry_label(
				(string) ($row['reason_key'] ?? ''),
				(string) ($row['memo'] ?? ''),
				(string) ($row['idempotency_key'] ?? ''),
				isset($row['actor']) ? (string) $row['actor'] : ''
			),
		);
	}
	return $out;
}

function choosology_datascrip_ledger_count(mysqli $db, string $uname): int
{
	$uname = trim($uname);
	if ($uname === '') {
		return 0;
	}
	choosology_datascrip_ensure_schema($db);
	$esc = mysqli_real_escape_string($db, $uname);
	$r = mysqli_query($db, "SELECT COUNT(*) AS c FROM datascrip_ledger WHERE uname = '$esc'");
	if ($r && ($row = mysqli_fetch_assoc($r))) {
		return (int) ($row['c'] ?? 0);
	}
	return 0;
}

/** Ledger entries on one page (Classic and Lite). */
const CHOOSOLOGY_LEDGER_PER_PAGE = 25;

/** Pure: the page to show (1 to the last one) and how many there are. @return array{0:int,1:int} */
function choosology_datascrip_page_bounds(int $page, int $total, int $perPage = CHOOSOLOGY_LEDGER_PER_PAGE): array
{
	$pages = max(1, (int) ceil($total / max(1, $perPage)));
	return array(max(1, min($page, $pages)), $pages);
}

/**
 * One page of a member's ledger, newest first, with what both ledger pages show around it.
 *
 * @return array{entries:list<array>,total:int,page:int,pages:int,balance:int}
 */
function choosology_datascrip_ledger_page(mysqli $db, string $uname, int $page): array
{
	$total = choosology_datascrip_ledger_count($db, $uname);
	list($page, $pages) = choosology_datascrip_page_bounds($page, $total);
	return array(
		'entries' => $total > 0 ? choosology_datascrip_ledger_entries($db, $uname, CHOOSOLOGY_LEDGER_PER_PAGE, ($page - 1) * CHOOSOLOGY_LEDGER_PER_PAGE) : array(),
		'total' => $total,
		'page' => $page,
		'pages' => $pages,
		'balance' => choosology_datascrip_balance($db, $uname),
	);
}

/** A movement with its sign: +5 or −20 (HTML). */
function choosology_datascrip_movement_html(int $amount): string
{
	return ($amount >= 0 ? '+' : '−') . choosology_datascrip_format_html(abs($amount));
}

/** $level names the level a Degree's entry was for (2 and up). */
function choosology_datascrip_reason_label(string $reasonKey, string $memo = '', int $level = 1): string
{
	if ($memo !== '') {
		return $memo;
	}
	if (strpos($reasonKey, 'achievement:') === 0) {
		$key = substr($reasonKey, strlen('achievement:'));
		if (function_exists('choosology_achievement_catalog')) {
			$cat = choosology_achievement_catalog();
			if (isset($cat[$key]['label'])) {
				return t('office.reason.degree', array('label' => $level > 1 ? choosology_degree_title($cat[$key], $level) : $cat[$key]['label']));
			}
		}
		return t('office.reason.degree_award');
	}
	switch ($reasonKey) {
		case 'daily_login':
			return t('office.reason.daily_login');
		case 'daily_play':
			return t('office.reason.daily_play');
		case 'ending_find':
			return t('office.reason.ending_find');
		case 'admin_grant':
			return t('office.reason.admin_grant');
		case 'admin_grant_all':
			return t('office.reason.admin_grant_all');
		case 'office_shop':
			return t('office.reason.office_shop');
		default:
			return $reasonKey !== '' ? $reasonKey : t('office.reason.other');
	}
}

/**
 * A ledger entry's label in the reader's language. Memos the system wrote (stored in English
 * when the entry was made) are rebuilt from the entry's reason and idempotency key; memos an
 * admin typed are shown as written.
 */
function choosology_datascrip_entry_label(string $reasonKey, string $memo, string $idem, string $actor = ''): string
{
	$parts = explode(':', $idem);
	$day = static function (string $ymd): string {
		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd) ? choosology_datascrip_memo_day(null, $ymd) : $ymd;
	};
	switch ($reasonKey) {
		case 'daily_login':
			if (($parts[0] ?? '') === 'daily_login' && isset($parts[1])) {
				return t('office.reason.daily_login_on', array('date' => $day($parts[1])));
			}
			break;
		case 'daily_play':
			if (($parts[0] ?? '') === 'daily_play' && isset($parts[1])) {
				return t('office.reason.daily_play_on', array('date' => $day($parts[1])));
			}
			break;
		case 'ending_find':
			if (($parts[0] ?? '') === 'ending_find' && isset($parts[1], $parts[2])) {
				return t('office.reason.ending_find_in', array('experiment' => (int) $parts[1], 'screen' => (int) $parts[2]));
			}
			break;
		case 'office_shop':
			if (($parts[0] ?? '') === 'office_shop' && isset($parts[2])) {
				$item = implode(':', array_slice($parts, 2));
				$label = choosology_i18n_message('office.item.' . $item . '.label');
				if ($label === null) {
					$label = strpos($memo, 'Office shop: ') === 0 ? substr($memo, strlen('Office shop: ')) : $item;
				}
				return t('office.reason.office_shop_item', array('item' => $label));
			}
			break;
		case 'admin_grant':
			if ($actor !== '' && $memo === 'Award from ' . $actor) {
				return t('office.reason.admin_grant_from', array('admin' => $actor));
			}
			break;
		case 'admin_grant_all':
			if ($actor !== '' && $memo === 'Lab-wide award from ' . $actor) {
				return t('office.reason.admin_grant_all_from', array('admin' => $actor));
			}
			break;
		default:
			if (strpos($reasonKey, 'achievement:') === 0) {
				return choosology_datascrip_reason_label($reasonKey, '', (int) ($parts[2] ?? 1));
			}
	}
	return choosology_datascrip_reason_label($reasonKey, $memo);
}

/** Calendar day in DB session timezone (matches connect.php time_zone). */
function choosology_datascrip_db_day(mysqli $db): string
{
	$r = @mysqli_query($db, 'SELECT CURDATE() AS d');
	if ($r && ($row = mysqli_fetch_assoc($r)) && !empty($row['d'])) {
		return (string) $row['d'];
	}
	return date('Y-m-d');
}

/**
 * Format a Y-m-d (or datetime) day for a new ledger memo using the earner's date preference.
 * Idempotency keys should keep raw Y-m-d; only human memos use this.
 */
function choosology_datascrip_memo_day(?mysqli $db, string $dayYmd, string $uname = ''): string
{
	if (!function_exists('choosology_format_user_date')) {
		require_once __DIR__ . '/date-format-helpers.php';
	}
	$raw = trim($dayYmd);
	if ($raw === '') {
		return '';
	}
	$fmt = ($db instanceof mysqli && $uname !== '')
		? choosology_date_format_for_user($db, $uname)
		: choosology_date_format_preferred($db instanceof mysqli ? $db : null);
	$stamp = (strpos($raw, ' ') !== false) ? $raw : ($raw . ' 12:00:00');
	$label = choosology_format_user_date($stamp, 'date', $fmt);
	return $label !== '' ? $label : $raw;
}

/**
 * Daily login grant (once per calendar day, DB timezone).
 *
 * @return array{ok:bool,applied:bool,balance:int,amount:int}
 */
function choosology_datascrip_try_daily_login(mysqli $db, string $uname): array
{
	$catalog = choosology_datascrip_reward_catalog();
	$amount = (int) ($catalog['activities']['daily_login'] ?? 5);
	$day = choosology_datascrip_db_day($db);
	$dayLabel = choosology_datascrip_memo_day($db, $day, $uname);
	return choosology_datascrip_apply(
		$db,
		$uname,
		$amount,
		'daily_login',
		'Daily lab check-in (' . $dayLabel . ')',
		null,
		'daily_login:' . $day
	);
}

/**
 * Award a Degree level's DataScrip: the Degree's amount, twice that for the second level,
 * three times for the third and four for the fourth.
 *
 * @return array{ok:bool,applied:bool,balance:int,amount:int}
 */
function choosology_datascrip_on_achievement(mysqli $db, string $uname, string $achievementKey, int $level = 1): array
{
	if (!function_exists('choosology_achievement_catalog')) {
		require_once __DIR__ . '/clipboard-helpers.php';
	}
	$degree = choosology_achievement_catalog($db)[$achievementKey] ?? null;
	$amount = $degree === null ? 0 : (int) $degree['reward'] * max(1, $level);
	if ($amount < 1) {
		return array('ok' => true, 'applied' => false, 'balance' => choosology_datascrip_balance($db, $uname), 'amount' => 0);
	}
	return choosology_datascrip_apply(
		$db,
		$uname,
		$amount,
		'achievement:' . $achievementKey,
		'Degree: ' . ($level > 1 ? choosology_degree_title($degree, $level) : $degree['label']),
		null,
		'achievement:' . $achievementKey . ($level > 1 ? ':' . $level : '')
	);
}

function choosology_datascrip_try_daily_play(mysqli $db, string $uname): array
{
	$uname = trim($uname);
	if ($uname === '') {
		return array('ok' => true, 'applied' => false, 'balance' => 0, 'amount' => 0);
	}
	$catalog = choosology_datascrip_reward_catalog();
	$amount = (int) ($catalog['activities']['daily_play'] ?? 3);
	$day = choosology_datascrip_db_day($db);
	$dayLabel = choosology_datascrip_memo_day($db, $day, $uname);
	return choosology_datascrip_apply(
		$db,
		$uname,
		$amount,
		'daily_play',
		'Played an experiment (' . $dayLabel . ')',
		null,
		'daily_play:' . $day
	);
}

function choosology_datascrip_try_ending_find(mysqli $db, string $uname, int $advid, int $screenid): array
{
	$uname = trim($uname);
	if ($uname === '' || $advid < 1 || $screenid < 1) {
		return array('ok' => true, 'applied' => false, 'balance' => 0, 'amount' => 0);
	}
	$catalog = choosology_datascrip_reward_catalog();
	$amount = (int) ($catalog['activities']['ending_find'] ?? 2);
	return choosology_datascrip_apply(
		$db,
		$uname,
		$amount,
		'ending_find',
		'Catalogued end screen #' . $screenid . ' in experiment #' . $advid,
		null,
		'ending_find:' . $advid . ':' . $screenid
	);
}

/**
 * Admin award to one user or every user.
 *
 * @return array{ok:bool,error?:string,granted:int,amount:int,targets:int}
 */
function choosology_datascrip_admin_grant(
	mysqli $db,
	string $adminUname,
	string $target,
	int $amount,
	string $memo = '',
	bool $allUsers = false
): array {
	$adminUname = trim($adminUname);
	$target = trim($target);
	$memo = trim($memo);
	if ($adminUname === '' || $amount < 1) {
		return array('ok' => false, 'error' => 'Admin and a positive amount are required.', 'granted' => 0, 'amount' => 0, 'targets' => 0);
	}
	if ($amount > 100000) {
		return array('ok' => false, 'error' => 'Amount too large (max 100000).', 'granted' => 0, 'amount' => 0, 'targets' => 0);
	}
	choosology_datascrip_ensure_schema($db);

	$names = array();
	if ($allUsers) {
		$r = mysqli_query($db, 'SELECT name FROM users ORDER BY id ASC');
		if ($r) {
			while ($row = mysqli_fetch_assoc($r)) {
				$n = trim((string) ($row['name'] ?? ''));
				if ($n !== '') {
					$names[] = $n;
				}
			}
		}
	} else {
		if ($target === '') {
			return array('ok' => false, 'error' => 'Recipient username required.', 'granted' => 0, 'amount' => 0, 'targets' => 0);
		}
		$escT = mysqli_real_escape_string($db, $target);
		$chk = mysqli_query($db, "SELECT name FROM users WHERE name = '$escT' LIMIT 1");
		if (!$chk || mysqli_num_rows($chk) < 1) {
			return array('ok' => false, 'error' => 'Unknown recipient.', 'granted' => 0, 'amount' => 0, 'targets' => 0);
		}
		$row = mysqli_fetch_assoc($chk);
		$names[] = (string) $row['name'];
	}

	if (!$names) {
		return array('ok' => false, 'error' => 'No recipients found.', 'granted' => 0, 'amount' => 0, 'targets' => 0);
	}

	$reason = $allUsers ? 'admin_grant_all' : 'admin_grant';
	if ($memo === '') {
		$memo = $allUsers
			? ('Lab-wide award from ' . $adminUname)
			: ('Award from ' . $adminUname);
	}
	$batch = date('YmdHis');
	$granted = 0;
	foreach ($names as $name) {
		$idem = $allUsers
			? ('admin_all:' . $adminUname . ':' . $batch . ':' . $name)
			: ('admin:' . $adminUname . ':' . $batch . ':' . $name);
		$res = choosology_datascrip_apply($db, $name, $amount, $reason, $memo, $adminUname, $idem);
		if (!empty($res['ok']) && !empty($res['applied'])) {
			$granted++;
			if (function_exists('choosology_send_message')) {
				$body = th('office.scrip.award_body', array(), array('amount' => choosology_datascrip_format_html($amount)));
				if ($memo !== '') {
					$body .= '<br>' . htmlspecialchars($memo, ENT_QUOTES, 'UTF-8');
				}
				$body .= '<br><span class="lite-muted">' . th('office.scrip.award_by', array('admin' => $adminUname)) . '</span>';
				choosology_send_message($name, 'Choosology', t('office.scrip.award_subject'), $body, 'system');
			}
		}
	}

	return array(
		'ok' => $granted > 0,
		'granted' => $granted,
		'amount' => $amount,
		'targets' => count($names),
		'error' => $granted > 0 ? null : 'No grants applied.',
	);
}

/**
 * Compact payload for header / clipboard.
 *
 * @return array{balance:int,formatted:string,sign:string,recent:list}
 */
function choosology_datascrip_summary_for_user(mysqli $db, string $uname, int $recentLimit = 5): array
{
	$balance = choosology_datascrip_balance($db, $uname);
	return array(
		'balance' => $balance,
		'formatted' => choosology_datascrip_format($balance),
		'formatted_html' => choosology_datascrip_format_html($balance),
		'sign' => choosology_datascrip_sign(),
		'sign_url' => choosology_datascrip_sign_url(),
		'recent' => choosology_datascrip_ledger_entries($db, $uname, $recentLimit, 0),
	);
}
