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
		$this->assertStringContainsString('choosology_browse_title_where(', $src);
		$aux = (string) file_get_contents(CHOOSOLOGY_ROOT . '/auxfuncs.php');
		$this->assertStringNotContainsString('stripslashes(html_entity_decode($where))', $aux);
		$this->assertStringNotContainsString('No results $countquery', $aux);
	}
}
