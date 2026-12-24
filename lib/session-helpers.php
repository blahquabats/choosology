<?php
/**
 * How long a sign-in lasts while the member is away, and telling an open page when it has ended.
 *
 * PHP's own default forgets a session after 24 idle minutes: shorter than a writer's pause. On
 * the servers the sessions also get a folder of their own, because in the shared one another
 * site's shorter limit clears them. "Remember me" (authent.php) outlasts all of this.
 */

require_once __DIR__ . '/site-config.php';

const CHOOSOLOGY_SESSION_IDLE_HOURS = 24;

/**
 * Where this copy keeps its sessions: beside its server config file, outside the web root.
 * '' = wherever PHP keeps them (local copies, which have no such folder). Config key
 * session_dir overrides.
 */
function choosology_session_dir(): string
{
	$set = (string) (choosology_config()['session_dir'] ?? '');
	if ($set !== '') {
		return $set;
	}
	return choosology_env() === 'dev' ? '' : dirname(choosology_server_config_path()) . '/sessions-' . basename(choosology_app_dir());
}

/** Before session_start(). A folder that can't be made leaves PHP's own place in use. */
function choosology_session_prepare(): void
{
	ini_set('session.gc_maxlifetime', (string) (CHOOSOLOGY_SESSION_IDLE_HOURS * 3600));
	$dir = choosology_session_dir();
	if ($dir === '') {
		return;
	}
	if ((is_dir($dir) || @mkdir($dir, 0700, true) || is_dir($dir)) && is_writable($dir)) {
		ini_set('session.save_path', $dir);
		/* Nobody else tidies this folder. */
		ini_set('session.gc_probability', '1');
		ini_set('session.gc_divisor', '200');
	} else {
		error_log('[choosology] cannot use the session folder ' . $dir);
	}
}

/** Says on every page whether the server sees a member: scripts/index.js compares it with the page it is on. */
function choosology_session_send_state(): void
{
	if (!headers_sent()) {
		header('X-Choosology-Member: ' . (empty($_SESSION['user']) ? '0' : '1'));
	}
}
