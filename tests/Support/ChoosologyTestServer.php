<?php
declare(strict_types=1);

/**
 * The site itself, on the tests' own database, for tests that make real requests.
 * Started on a free port the first time a test asks, stopped when PHPUnit ends. It never
 * touches the everyday copy on :8000 or its database.
 */
final class ChoosologyTestServer
{
	private static ?string $base = null;
	/** @var resource|null */
	private static $process = null;

	/** Where the site answers, e.g. "http://127.0.0.1:41234". Skips the test when there is no test database. */
	public static function base(): string
	{
		if (self::$base !== null) {
			return self::$base;
		}
		if (!ChoosologyTestDb::available()) {
			PHPUnit\Framework\Assert::markTestSkipped('choosology_test database unavailable');
		}
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		$port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);

		$cmd = array(PHP_BINARY);
		if (php_ini_loaded_file()) {
			array_push($cmd, '-c', (string) php_ini_loaded_file());
		}
		/* Xdebug (on GitHub's machines) crashes the server when a request is over post_max_size. */
		array_push($cmd, '-d', 'xdebug.mode=off', '-d', 'upload_max_filesize=12M', '-d', 'post_max_size=13M', '-S', "127.0.0.1:$port", '-t', CHOOSOLOGY_ROOT, CHOOSOLOGY_ROOT . '/router.php');
		$log = array('file', sys_get_temp_dir() . '/choosology-test-server.log', 'w');
		self::$process = proc_open($cmd, array(array('pipe', 'r'), $log, $log), $pipes, CHOOSOLOGY_ROOT, array('CHOOSOLOGY_DB_DATABASE' => 'choosology_test') + getenv());
		register_shutdown_function(static function (): void {
			if (is_resource(self::$process)) {
				proc_terminate(self::$process);
			}
		});
		for ($i = 0; $i < 100; $i++) {
			$fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
			if ($fp) {
				fclose($fp);
				return self::$base = "http://127.0.0.1:$port";
			}
			usleep(50000);
		}
		PHPUnit\Framework\Assert::fail('The test copy of the site did not start; see ' . $log[1]);
	}
}
