<?php
/**
 * The Lab bulletin: an occasional email a member opts into (users.newsletter, the
 * "Lab bulletin" checkbox at signup and in their account settings). Each member chooses
 * what it carries and how often, and each one is written from their own activity, so no
 * two are alike; when none of their chosen sections has anything to say, nothing is sent.
 *
 * Sections: activity on their experiments (the email digest), reminders about unfinished
 * experiments, lab notes and updates, and experiments they might like.
 * Sent by scripts/send_bulletins.php (run it from a scheduled job); every bulletin links
 * to the settings and to a one-step stop page (lite/bulletin.php).
 * Schema: sql/bulletin_setup.sql (also applied by choosology_bulletin_ensure_schema()).
 */

require_once __DIR__ . '/choosology-core.php';

/** @return array<string,string> section key => label, in bulletin order */
function choosology_bulletin_sections(): array
{
	return array(
		'activity' => t('account.bulletin.section_activity'),
		'drafts' => t('account.bulletin.section_drafts'),
		'notes' => t('account.bulletin.section_notes'),
		'picks' => t('account.bulletin.section_picks'),
	);
}

/** @return array<string,array{label:string,days:int}> */
function choosology_bulletin_frequencies(): array
{
	return array(
		'biweekly' => array('label' => t('account.bulletin.freq_biweekly'), 'days' => 14),
		'monthly' => array('label' => t('account.bulletin.freq_monthly'), 'days' => 30),
	);
}

/** Days an unfinished experiment sits untouched before the bulletin mentions it. */
const CHOOSOLOGY_BULLETIN_DRAFT_IDLE_DAYS = 7;

function choosology_bulletin_ensure_schema(mysqli $db): void
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	$have = array();
	$res = @mysqli_query($db, "SHOW COLUMNS FROM users WHERE Field IN ('newsletter', 'bulletin_prefs', 'bulletin_freq', 'bulletin_last_sent', 'bulletin_token')");
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$have[(string) $row['Field']] = true;
	}
	$adds = array();
	if (empty($have['newsletter'])) {
		$adds[] = 'ADD COLUMN newsletter TINYINT(1) NOT NULL DEFAULT 0';
	}
	if (empty($have['bulletin_prefs'])) {
		$adds[] = "ADD COLUMN bulletin_prefs VARCHAR(64) NOT NULL DEFAULT 'activity,drafts,notes,picks'";
	}
	if (empty($have['bulletin_freq'])) {
		$adds[] = "ADD COLUMN bulletin_freq VARCHAR(16) NOT NULL DEFAULT 'biweekly'";
	}
	if (empty($have['bulletin_last_sent'])) {
		$adds[] = 'ADD COLUMN bulletin_last_sent DATETIME NULL DEFAULT NULL';
	}
	if (empty($have['bulletin_token'])) {
		$adds[] = 'ADD COLUMN bulletin_token CHAR(32) NULL DEFAULT NULL';
	}
	if ($adds) {
		choosology_users_alter_with_relaxed_sql_mode($db, 'ALTER TABLE users ' . implode(', ', $adds));
	}
}

/**
 * The chosen sections, in bulletin order, from a stored comma list or a submitted list.
 *
 * @param string|array<int|string,mixed>|null $value
 * @return list<string>
 */
function choosology_bulletin_prefs_normalize($value): array
{
	if ($value === null) {
		return array_keys(choosology_bulletin_sections());
	}
	$given = is_array($value) ? $value : explode(',', (string) $value);
	$given = array_map(static function ($v): string {
		return strtolower(trim((string) $v));
	}, $given);
	$out = array();
	foreach (array_keys(choosology_bulletin_sections()) as $key) {
		if (in_array($key, $given, true)) {
			$out[] = $key;
		}
	}
	return $out;
}

function choosology_bulletin_freq_normalize(?string $value): string
{
	$value = strtolower(trim((string) $value));
	return isset(choosology_bulletin_frequencies()[$value]) ? $value : 'biweekly';
}

/** Whether a member's bulletin is due: opted in, has an address and a section, and the interval has passed. */
function choosology_bulletin_is_due(array $row, ?int $now = null): bool
{
	$now = $now ?? time();
	if ((int) ($row['newsletter'] ?? 0) !== 1) {
		return false;
	}
	if (!filter_var((string) ($row['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
		return false;
	}
	if (!choosology_bulletin_prefs_normalize($row['bulletin_prefs'] ?? null)) {
		return false;
	}
	$days = choosology_bulletin_frequencies()[choosology_bulletin_freq_normalize($row['bulletin_freq'] ?? null)]['days'];
	$last = choosology_bulletin_time($row['bulletin_last_sent'] ?? null);
	return $last === null || ($now - $last) >= ($days * 86400 - 3600);
}

/** The start of the period a bulletin covers: the last one sent, or one interval back. */
function choosology_bulletin_since(array $row, ?int $now = null): int
{
	$now = $now ?? time();
	$last = choosology_bulletin_time($row['bulletin_last_sent'] ?? null);
	if ($last !== null) {
		return $last;
	}
	$days = choosology_bulletin_frequencies()[choosology_bulletin_freq_normalize($row['bulletin_freq'] ?? null)]['days'];
	return $now - $days * 86400;
}

function choosology_bulletin_time($stored): ?int
{
	$stored = trim((string) $stored);
	if ($stored === '' || strpos($stored, '0000-00-00') === 0) {
		return null;
	}
	$ts = strtotime($stored);
	return ($ts !== false && $ts > 86400) ? $ts : null;
}

/** Plain text of a stored title (titles are stored as HTML). */
function choosology_bulletin_title(string $stored): string
{
	$t = trim(html_entity_decode(strip_tags(decode($stored, 1)), ENT_QUOTES, 'UTF-8'));
	return $t === '' ? t('bulletin.untitled') : $t;
}

/** A member's stop-link token, created on first use. */
function choosology_bulletin_token(mysqli $db, string $name): string
{
	choosology_bulletin_ensure_schema($db);
	$esc = mysqli_real_escape_string($db, $name);
	$res = mysqli_query($db, "SELECT bulletin_token FROM users WHERE name = '$esc' LIMIT 1");
	$row = $res ? mysqli_fetch_assoc($res) : null;
	$token = (string) ($row['bulletin_token'] ?? '');
	if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
		$token = bin2hex(random_bytes(16));
		mysqli_query($db, "UPDATE users SET bulletin_token = '$token' WHERE name = '$esc' LIMIT 1");
	}
	return $token;
}

function choosology_bulletin_stop_url(string $name, string $token): string
{
	if (!function_exists('choosology_public_url')) {
		require_once __DIR__ . '/share-helpers.php';
	}
	return choosology_public_url('lite/bulletin.php?u=' . rawurlencode($name) . '&t=' . $token);
}

/**
 * The lines for each chosen section, from the member's own activity since $since.
 *
 * @return array<string,list<string>> section key => lines (sections with nothing to say are left out)
 */
function choosology_bulletin_section_lines(mysqli $db, array $row, int $since, ?int $now = null): array
{
	if (!function_exists('choosology_public_url')) {
		require_once __DIR__ . '/share-helpers.php';
	}
	$now = $now ?? time();
	$name = (string) ($row['name'] ?? '');
	$escU = mysqli_real_escape_string($db, $name);
	$escS = mysqli_real_escape_string($db, date('Y-m-d H:i:s', $since));
	$out = array();
	foreach (choosology_bulletin_prefs_normalize($row['bulletin_prefs'] ?? null) as $key) {
		$lines = array();
		if ($key === 'activity') {
			if (!function_exists('choosology_rating_ensure_schema')) {
				require_once __DIR__ . '/rating-helpers.php';
			}
			choosology_rating_ensure_schema($db);
			$res = mysqli_query(
				$db,
				"SELECT a.id, a.title,
				  (SELECT COUNT(*) FROM comments c WHERE c.whichboard = CONCAT('adv', a.id) AND c.author <> a.user AND c.`date` > '$escS') AS comments,
				  (SELECT COUNT(*) FROM ratings r WHERE r.adv = a.id AND r.who <> a.user AND r.rated_at > '$escS') AS ratings,
				  (SELECT COUNT(*) FROM ending_finds e WHERE e.adv = a.id AND e.uname <> a.user AND e.found_at > '$escS') AS endings
				 FROM advs a WHERE a.user = '$escU' AND a.avail IN ('public', 'restricted')
				 ORDER BY a.edited DESC LIMIT 50"
			);
			while ($res && ($r = mysqli_fetch_assoc($res))) {
				$bits = array();
				if ((int) $r['comments'] > 0) {
					$bits[] = t('bulletin.activity.comments', array('n' => (int) $r['comments']));
				}
				if ((int) $r['ratings'] > 0) {
					$bits[] = t('bulletin.activity.ratings', array('n' => (int) $r['ratings']));
				}
				if ((int) $r['endings'] > 0) {
					$bits[] = t('bulletin.activity.endings', array('n' => (int) $r['endings']));
				}
				if ($bits) {
					$lines[] = '* ' . t('bulletin.activity.line', array(
						'title' => choosology_bulletin_title((string) $r['title']),
						'counts' => implode(t('bulletin.list_separator'), $bits),
					)) . "\n  " . choosology_public_url('lite/view.php?id=' . (int) $r['id']);
				}
				if (count($lines) >= 8) {
					break;
				}
			}
		} elseif ($key === 'drafts') {
			$idle = mysqli_real_escape_string($db, date('Y-m-d H:i:s', $now - CHOOSOLOGY_BULLETIN_DRAFT_IDLE_DAYS * 86400));
			$res = mysqli_query(
				$db,
				"SELECT id, title, edited FROM advs
				 WHERE user = '$escU' AND avail NOT IN ('public', 'restricted', 'removed') AND edited < '$idle'
				 ORDER BY edited DESC LIMIT 3"
			);
			while ($res && ($r = mysqli_fetch_assoc($res))) {
				$lines[] = '* ' . t('bulletin.drafts.line', array(
					'title' => choosology_bulletin_title((string) $r['title']),
					'date' => date('M j, Y', (int) strtotime((string) $r['edited'])),
				)) . "\n  " . t('bulletin.drafts.resume', array('url' => choosology_public_url('index.php#/edit/' . (int) $r['id'])));
			}
		} elseif ($key === 'notes') {
			$res = mysqli_query($db, "SELECT id, headline FROM news WHERE whenposted > '$escS' ORDER BY whenposted DESC LIMIT 3");
			while ($res && ($r = mysqli_fetch_assoc($res))) {
				$lines[] = '* ' . trim(html_entity_decode(strip_tags((string) $r['headline']), ENT_QUOTES, 'UTF-8')) . "\n  " . choosology_public_url('lite/news.php?id=' . (int) $r['id']);
			}
			$res = mysqli_query($db, "SELECT `text` FROM updates WHERE whenposted > '$escS' ORDER BY whenposted DESC LIMIT 3");
			while ($res && ($r = mysqli_fetch_assoc($res))) {
				$lines[] = '* ' . trim(html_entity_decode(strip_tags((string) $r['text']), ENT_QUOTES, 'UTF-8'));
			}
		} elseif ($key === 'picks') {
			if (!function_exists('choosology_adventure_discovery_sql')) {
				require_once __DIR__ . '/adventure-review-helpers.php';
			}
			$listed = choosology_adventure_discovery_sql('a', (int) ($row['view_restricted'] ?? 0) === 1);
			/* Stories they haven't finished, by authors they've read first, then the best rated. */
			$res = mysqli_query(
				$db,
				"SELECT a.id, a.title, a.user FROM advs a
				 WHERE $listed AND a.user <> '$escU'
				   AND NOT EXISTS (SELECT 1 FROM ending_finds f WHERE f.adv = a.id AND f.uname = '$escU')
				 ORDER BY EXISTS (SELECT 1 FROM ending_finds g INNER JOIN advs b ON b.id = g.adv WHERE g.uname = '$escU' AND b.user = a.user) DESC,
				   CAST(IF(a.rating REGEXP '^[0-9.]+$', a.rating, '0') AS DECIMAL(4,2)) DESC,
				   COALESCE(a.published, a.created) DESC
				 LIMIT 3"
			);
			while ($res && ($r = mysqli_fetch_assoc($res))) {
				$lines[] = '* ' . t('bulletin.picks.line', array('title' => choosology_bulletin_title((string) $r['title']), 'author' => (string) $r['user']))
					. "\n  " . choosology_public_url('lite/view.php?id=' . (int) $r['id']);
			}
		}
		if ($lines) {
			$out[$key] = $lines;
		}
	}
	return $out;
}

/** Section headings as they appear in the email. */
function choosology_bulletin_heading(string $key): string
{
	switch ($key) {
		case 'activity':
			return t('bulletin.heading.activity');
		case 'drafts':
			return t('bulletin.heading.drafts');
		case 'notes':
			return t('bulletin.heading.notes');
		case 'picks':
			return t('bulletin.heading.picks');
	}
	return ucfirst($key);
}

/**
 * Assemble the email from section lines (pure: no database).
 *
 * @param array<string,list<string>> $sections
 * @return array{subject:string,body:string}
 */
function choosology_bulletin_render(string $name, array $sections, int $since, int $now, string $settingsUrl, string $stopUrl): array
{
	$body = t('bulletin.email.greeting', array('name' => $name)) . "\n\n"
		. t('bulletin.email.intro', array('from' => date('M j', $since), 'to' => date('M j, Y', $now))) . "\n";
	foreach ($sections as $key => $lines) {
		$heading = choosology_bulletin_heading((string) $key);
		$rule = str_repeat('-', function_exists('mb_strlen') ? mb_strlen($heading, 'UTF-8') : strlen($heading));
		$body .= "\n" . $heading . "\n" . $rule . "\n" . implode("\n", $lines) . "\n";
	}
	$body .= "\n" . t('bulletin.email.signoff') . "\n\n"
		. t('bulletin.email.why') . "\n"
		. t('bulletin.email.settings', array('url' => $settingsUrl)) . "\n"
		. t('bulletin.email.stop', array('url' => $stopUrl)) . "\n";
	return array('subject' => t('bulletin.email.subject', array('date' => date('M j, Y', $now))), 'body' => $body);
}

/**
 * The member's bulletin, or null when none of their chosen sections has anything to say.
 *
 * @return array{subject:string,body:string,sections:list<string>,stop_url:string}|null
 */
function choosology_bulletin_compose(mysqli $db, array $row, ?int $now = null): ?array
{
	if (!function_exists('choosology_public_url')) {
		require_once __DIR__ . '/share-helpers.php';
	}
	$now = $now ?? time();
	$since = choosology_bulletin_since($row, $now);
	$sections = choosology_bulletin_section_lines($db, $row, $since, $now);
	if (!$sections) {
		return null;
	}
	$name = (string) $row['name'];
	$stopUrl = choosology_bulletin_stop_url($name, choosology_bulletin_token($db, $name));
	$mail = choosology_bulletin_render($name, $sections, $since, $now, choosology_public_url('index.php#/mystuff/account'), $stopUrl);
	return $mail + array('sections' => array_keys($sections), 'stop_url' => $stopUrl);
}

/**
 * Go through members who opted in: report who is due and what their bulletin carries,
 * and (when $send) email it and stamp bulletin_last_sent.
 *
 * @return list<array{name:string,status:string,sections:list<string>}>
 */
function choosology_bulletin_run(mysqli $db, bool $send, ?string $onlyName = null, ?int $now = null): array
{
	choosology_bulletin_ensure_schema($db);
	$now = $now ?? time();
	$where = 'newsletter = 1';
	if ($onlyName !== null && $onlyName !== '') {
		$where .= " AND name = '" . mysqli_real_escape_string($db, $onlyName) . "'";
	}
	$res = mysqli_query($db, "SELECT name, email, newsletter, view_restricted, bulletin_prefs, bulletin_freq, bulletin_last_sent FROM users WHERE $where ORDER BY name");
	$report = array();
	while ($res && ($row = mysqli_fetch_assoc($res))) {
		$name = (string) $row['name'];
		if ($onlyName === null && !choosology_bulletin_is_due($row, $now)) {
			continue;
		}
		$mail = choosology_bulletin_compose($db, $row, $now);
		if ($mail === null) {
			$report[] = array('name' => $name, 'status' => 'nothing to say', 'sections' => array());
			continue;
		}
		$status = 'due';
		if ($send) {
			$from = 'Choosology Lab <noreply@choosology.com>';
			$headers = 'MIME-Version: 1.0' . "\r\n"
				. 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
				. 'From: ' . $from . "\r\n"
				. 'List-Unsubscribe: <' . $mail['stop_url'] . '>' . "\r\n"
				. 'X-Mailer: Choosology';
			if (choosology_send_mail((string) $row['email'], $mail['subject'], $mail['body'], $headers)) {
				$esc = mysqli_real_escape_string($db, $name);
				mysqli_query($db, "UPDATE users SET bulletin_last_sent = NOW() WHERE name = '$esc' LIMIT 1");
				$status = 'sent';
			} else {
				$status = 'not sent';
			}
		}
		$report[] = array('name' => $name, 'status' => $status, 'sections' => $mail['sections']);
	}
	return $report;
}
