#!/usr/bin/env php
<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command-line only.'); }
/**
 * CLI: the Lab bulletin (lib/bulletin-helpers.php). Run it daily from a scheduled job;
 * each member gets theirs only when their chosen interval has passed and it has
 * something to say.
 *
 * Usage: php scripts/send_bulletins.php                 list who is due and what theirs would carry
 *        php scripts/send_bulletins.php --send          send the due bulletins
 *        php scripts/send_bulletins.php --user=Name     print one member's bulletin (not sent, ignores the interval)
 *
 * Outside production, mail goes only to mail_redirect_to (choosology_send_mail()).
 * Set public_url in the site config so the links in the email are full addresses.
 */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/bulletin-helpers.php';

$send = in_array('--send', $argv, true);
$only = null;
foreach ($argv as $arg) {
	if (strpos($arg, '--user=') === 0) {
		$only = substr($arg, 7);
	}
}

if ($only !== null) {
	choosology_bulletin_ensure_schema($db);
	$esc = mysqli_real_escape_string($db, $only);
	$res = mysqli_query($db, "SELECT name, email, newsletter, view_restricted, bulletin_prefs, bulletin_freq, bulletin_last_sent FROM users WHERE name = '$esc' LIMIT 1");
	$row = $res ? mysqli_fetch_assoc($res) : null;
	if (!is_array($row)) {
		fwrite(STDERR, "No member named $only.\n");
		exit(1);
	}
	$mail = choosology_bulletin_compose($db, $row);
	fwrite(STDOUT, $mail === null ? "Nothing to say for $only right now.\n" : 'Subject: ' . $mail['subject'] . "\n\n" . $mail['body']);
	exit(0);
}

$report = choosology_bulletin_run($db, $send);
foreach ($report as $r) {
	fwrite(STDOUT, str_pad($r['name'], 24) . ' ' . str_pad($r['status'], 15) . ' ' . implode(', ', $r['sections']) . "\n");
}
fwrite(STDOUT, ($send ? 'Sent' : 'Due') . ': ' . count(array_filter($report, static function ($r) use ($send) {
	return $r['status'] === ($send ? 'sent' : 'due');
})) . ' of ' . count($report) . " checked\n");
exit(0);
