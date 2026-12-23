<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** lib/errors.php: the wording and form of a failure. Run in a separate PHP, because loading the file installs its handlers. */
final class ErrorHandlerTest extends TestCase
{
	/** @return array{0:int,1:string,2:string} exit code, output, errors */
	private function php(string $code): array
	{
		/* A file, not "php -r": PHP doesn't call exception handlers for code given that way. */
		$file = (string) tempnam(sys_get_temp_dir(), 'err');
		file_put_contents($file, '<?php require ' . var_export(CHOOSOLOGY_ROOT . '/lib/errors.php', true) . ';' . $code);
		$p = proc_open(array(PHP_BINARY, '-d', 'log_errors=0', '-d', 'display_errors=0', $file), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, CHOOSOLOGY_ROOT);
		$out = (string) stream_get_contents($pipes[1]);
		$err = (string) stream_get_contents($pipes[2]);
		$exit = proc_close($p);
		unlink($file);
		return array($exit, $out, $err);
	}

	public function testBodiesAreEscapedAndHoldNoDetailInProduction(): void
	{
		[, $out] = $this->php('foreach (array("json", "fragment", "page") as $f) { echo choosology_error_body($f, "T<b>", "Sorry.", "Reference: ABC", $f === "page" ? "<i>why</i>" : "", "/"), "\n---\n"; }');
		[$json, $fragment, $page] = explode("\n---\n", $out);
		$this->assertSame(array('ok' => 0, 'error' => 'Sorry. Reference: ABC'), json_decode($json, true));
		$this->assertStringStartsWith('<div class="site-error" role="alert"><h2>T&lt;b&gt;</h2>', $fragment);
		$this->assertStringNotContainsString('site-error-detail', $fragment);
		$this->assertStringContainsString('&lt;i&gt;why&lt;/i&gt;', $page);
		$this->assertStringStartsWith('<!DOCTYPE html>', $page);
	}

	public function testTheFormFollowsTheRequest(): void
	{
		[, $out] = $this->php('echo choosology_error_format(array(), true), choosology_error_format(array("HTTP_X_REQUESTED_WITH" => "XMLHttpRequest"), false), choosology_error_format(array(), false);');
		$this->assertSame('jsonfragmentpage', $out);
	}

	public function testTheLogNamesPlacesNeverArguments(): void
	{
		[, $out] = $this->php('function signin($pass) { throw new RuntimeException("no such table"); } try { signin("hunter2"); } catch (Throwable $e) { echo choosology_error_log_line($e, "ABC234", "POST /lite/login.php"); }');
		$this->assertStringContainsString('error ABC234 on POST /lite/login.php: RuntimeException: no such table at', $out);
		$this->assertStringContainsString('signin()', $out);
		$this->assertStringNotContainsString('hunter2', $out);
	}

	public function testAFailedCommandSaysSoAndExitsWithAnError(): void
	{
		foreach (array('throw new RuntimeException("broken");', 'ini_set("memory_limit", "16M"); $x = str_repeat("x", 99999999);') as $code) {
			[$exit, $out, $err] = $this->php($code);
			$this->assertNotSame(0, $exit);
			$this->assertSame('', $out);
			$this->assertMatchesRegularExpression('/error [A-Z2-9]{6} on .*(broken|Allowed memory size)/', $err);
		}
	}

	public function testEveryPageLoadsTheHandlerFirst(): void
	{
		$this->assertMatchesRegularExpression('#^<\?php\s+require_once __DIR__ \. \'/lib/errors\.php\';#', (string) file_get_contents(CHOOSOLOGY_ROOT . '/connect.php'));
	}
}
