<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Redirect targets, the remember-me cookie format and browse search input. */
final class RequestSafetyTest extends TestCase
{
	public function testSafeRedirectKeepsLocalPaths(): void
	{
		$this->assertSame('/lite/view.php?id=3', choosology_safe_redirect_path('/lite/view.php?id=3'));
		$this->assertSame('/index.php?stay=1#/view/3', choosology_safe_redirect_path(' /index.php?stay=1#/view/3 '));
		$this->assertSame('view.php?id=3', choosology_safe_redirect_path('view.php?id=3'));
	}

	public function testSafeRedirectRefusesOtherSites(): void
	{
		foreach (array('', '//evil.example', '/\\evil.example', '\\\\evil.example', 'https://evil.example',
			'http:evil.example', 'javascript:alert(1)', "/x\r\nSet-Cookie: a=b", "/x\0") as $bad) {
			$this->assertSame('', choosology_safe_redirect_path($bad), var_export($bad, true));
		}
	}

	public function testRememberCookieCodesMustBeLongRandomHex(): void
	{
		$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/authent.php');
		$this->assertStringContainsString('random_bytes(20)', $src);
		$this->assertStringNotContainsString('mt_rand', $src);
		/* The cookie values never reach SQL unchecked. */
		$this->assertStringContainsString('choosology_remember_code_ok($cuser[1])', $src);
		$this->assertStringContainsString('choosology_remember_code_ok($cuser[2])', $src);
		/* The legacy form registration (which kept the password in users.hint) is gone. */
		$this->assertStringNotContainsString('registerCheck', $src);
		$this->assertStringNotContainsString('hint)', $src);
	}

	public function testBrowseSearchOnlyBuildsKnownWhereClauses(): void
	{
		$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/searchadv.php');
		$this->assertStringNotContainsString('$pars[0]', $src);
		$this->assertStringNotContainsString("\$_POST['params']['title']", $src);
		$this->assertStringContainsString('choosology_title_search_sql(', $src);
		$this->assertStringNotContainsString('a.title LIKE', $src . file_get_contents(CHOOSOLOGY_ROOT . '/lite/browse.php'), 'stored titles carry markup');
	}

	public function testSafeLitePageKeepsPlainLitePagesOnly(): void
	{
		$this->assertSame('view.php?id=3', choosology_safe_lite_page('view.php?id=3'));
		$this->assertSame('view.php?id=3#end', choosology_safe_lite_page('/lite/view.php?id=3#end'));
		$this->assertSame('ledger.php', choosology_safe_lite_page('lite/ledger.php'));
		foreach (array('', '//evil.example/x.php', 'https://evil.example/', '../connect.php', 'lib/db-helpers.php',
			'/\\evil.example', 'javascript:alert(1)', 'view.php?x="><script>') as $bad) {
			$this->assertSame('index.php', choosology_safe_lite_page($bad), var_export($bad, true));
		}
		$this->assertSame('browse.php', choosology_safe_lite_page('nope/../x', 'browse.php'));
	}

	public function testOnlyOneReturnPathCheckRemains(): void
	{
		$this->assertFalse(function_exists('choosology_guide_safe_return'));
		$follow = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lite/follow.php');
		$this->assertStringContainsString('choosology_safe_lite_page(', $follow);
		$this->assertStringNotContainsString('strpos($next', $follow);
	}

	public function testOriginCheck(): void
	{
		$hosts = array('127.0.0.1:8000', 'choosology.com');
		$this->assertTrue(choosology_origin_allowed(null, $hosts), 'no Origin header: not a browser page');
		$this->assertTrue(choosology_origin_allowed('', $hosts));
		$this->assertTrue(choosology_origin_allowed('http://127.0.0.1:8000', $hosts));
		$this->assertTrue(choosology_origin_allowed('https://choosology.com', $hosts));
		$this->assertTrue(choosology_origin_allowed('https://CHOOSOLOGY.com:443', $hosts));
		foreach (array('null', 'https://evil.example', 'http://127.0.0.1:8001', 'https://choosology.com.evil.example',
			'https://evil.example/choosology.com', 'choosology.com', 'file://') as $bad) {
			$this->assertFalse(choosology_origin_allowed($bad, $hosts), $bad);
		}
		$this->assertFalse(choosology_origin_allowed('https://choosology.com', array()));
	}

	public function testRawRequestValues(): void
	{
		$saved = array($_GET, $_POST);
		$_GET = array('id' => '42', 'bad' => '4x', 'q' => "it's <b>");
		$_POST = array('name' => "O'Hara & co\nline", 'list' => array('a'), 'n' => '-7');
		try {
			$this->assertSame(42, choosology_get_int('id'));
			$this->assertSame(5, choosology_get_int('bad', 5));
			$this->assertSame("it's <b>", choosology_get('q'));
			$this->assertSame("O'Hara & co\nline", choosology_post('name'), 'newlines and quotes survive');
			$this->assertSame('dflt', choosology_post('list', 'dflt'), 'arrays are not strings');
			$this->assertSame(-7, choosology_post_int('n'));
			$this->assertSame('', choosology_post('missing'));
		} finally {
			list($_GET, $_POST) = $saved;
		}
	}

	public function testDbParamTypes(): void
	{
		$this->assertSame('isdsi', choosology_db_param_types(array(1, 'a', 1.5, null, true)));
		$this->assertSame('', choosology_db_param_types(array()));
	}

	/** Values arrive as sent, so every page escapes at its queries and its output. */
	public function testNothingRewritesTheRequestAndNoPageBuildsSqlFromIt(): void
	{
		$connect = (string) file_get_contents(CHOOSOLOGY_ROOT . '/connect.php');
		$this->assertStringNotContainsString('$_GET', $connect);
		$this->assertStringNotContainsString('$_POST', $connect);
		foreach (array_merge(glob(CHOOSOLOGY_ROOT . '/*.php'), glob(CHOOSOLOGY_ROOT . '/{ajax,lite,mystuff,vised,lib}/*.php', GLOB_BRACE)) as $f) {
			$src = (string) file_get_contents($f);
			$this->assertStringNotContainsString('CHOOSOLOGY_RAW_REQUEST', $src, basename($f) . ': there is only one way now');
			$this->assertSame(0, preg_match('/(SELECT|INSERT|UPDATE|DELETE)[^;]*\{?\$_(GET|POST)\[/i', $src), basename($f) . ' puts request values into SQL');
			if (strpos($f, '/lib/') === false) {
				$this->assertDoesNotMatchRegularExpression('/mysqli_query\([^;]*?["\'\s](INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM)\b/i', $src, basename($f));
			}
		}
	}
}
