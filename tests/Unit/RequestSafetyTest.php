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
		$aux = (string) file_get_contents(CHOOSOLOGY_ROOT . '/auxfuncs.php');
		$this->assertStringNotContainsString('stripslashes(html_entity_decode($where))', $aux);
		$this->assertStringNotContainsString('No results $countquery', $aux);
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
		$prefs = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lite/prefs.php');
		$this->assertStringContainsString('choosology_safe_lite_page(', $prefs);
		$this->assertStringNotContainsString('strpos($next', $prefs);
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
		$saved = $GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'];
		$GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'] = array(
			'get' => array('id' => '42', 'bad' => '4x', 'q' => "it's <b>"),
			'post' => array('name' => "O'Hara & co\nline", 'list' => array('a'), 'n' => '-7'),
		);
		try {
			$this->assertSame(42, choosology_get_int('id'));
			$this->assertSame(5, choosology_get_int('bad', 5));
			$this->assertSame("it's <b>", choosology_get('q'));
			$this->assertSame("O'Hara & co\nline", choosology_post('name'), 'newlines and quotes survive');
			$this->assertSame('dflt', choosology_post('list', 'dflt'), 'arrays are not strings');
			$this->assertSame(-7, choosology_post_int('n'));
			$this->assertSame('', choosology_post('missing'));
		} finally {
			$GLOBALS['CHOOSOLOGY_RAW_REQUEST_DATA'] = $saved;
		}
	}

	public function testDbParamTypes(): void
	{
		$this->assertSame('isdsi', choosology_db_param_types(array(1, 'a', 1.5, null, true)));
		$this->assertSame('', choosology_db_param_types(array()));
	}

	public function testRawRequestPagesHandleTheirOwnInput(): void
	{
		$raw = array();
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CHOOSOLOGY_ROOT, FilesystemIterator::SKIP_DOTS));
		foreach ($it as $f) {
			$rel = str_replace('\\', '/', substr($f->getPathname(), strlen(CHOOSOLOGY_ROOT) + 1));
			if ($f->getExtension() !== 'php' || preg_match('#^(oldstuff|vendor|tests|node_modules)/#', $rel)) {
				continue;
			}
			$src = (string) file_get_contents($f->getPathname());
			$def = strpos($src, "define('CHOOSOLOGY_RAW_REQUEST', true)");
			if ($def === false) {
				continue;
			}
			$raw[] = $rel;
			/* Declared before the page loads connect.php (directly or through auxfuncs/_bootstrap). */
			if (preg_match('#require(_once)?\s*\(?\s*(__DIR__\s*\.\s*)?["\'][^"\']*(connect|auxfuncs|_bootstrap)\.php#', $src, $m, PREG_OFFSET_CAPTURE)) {
				$this->assertLessThan($m[0][1], $def, "$rel defines CHOOSOLOGY_RAW_REQUEST after loading connect.php");
			}
			$this->assertStringNotContainsString('stripslashes(', $src, "$rel reads raw values already: nothing to undo");
			$this->assertSame(0, preg_match('/(SELECT|INSERT|UPDATE|DELETE)[^;]*\{?\$_(GET|POST)\[/i', $src), "$rel puts request values into SQL");
		}
		/* No page writes to the database with a hand-built query (lib/ has its own rows to move). */
		foreach (array_merge(glob(CHOOSOLOGY_ROOT . '/*.php'), glob(CHOOSOLOGY_ROOT . '/{ajax,lite,mystuff,vised}/*.php', GLOB_BRACE)) as $f) {
			$this->assertDoesNotMatchRegularExpression('/(mysqli_query|runquery\w*)\([^;]*?["\'\s](INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM)\b/i', (string) file_get_contents($f), basename($f));
		}
		sort($raw);
		/* Pages moved so far; the list only grows. */
		foreach (array('ajax/authentajax.php', 'ajax/screenajax.php', 'lite/guide.php', 'lite/login.php', 'lite/prefs.php', 'lite/switch.php', 'searchadv.php', 'vised/advsettings.php', 'vised/screeneditor.php', 'ajax/addchoicescreen.php', 'lite/bulletin.php', 'mystuff/ledger.php', 'mystuff/experiments.php', 'ajax/shelf.php', 'vised/saveadv.php', 'ajax/fetchcomments.php', 'ratjax.php',
			'ajax/deleteadventure.php', 'ajax/deleteresource.php', 'ajax/messages.php', 'ajax/newadventure.php', 'ajax/passwordreset.php', 'ajax/saveadvmeta.php', 'ajax/saveresource.php', 'ajax/uploadresource.php', 'vised/saveadvscreen.php', 'lite/write.php', 'lite/screen.php', 'lite/story-settings.php', 'lite/story-todos.php', 'lite/try.php') as $page) {
			$this->assertContains($page, $raw);
		}
	}
}
