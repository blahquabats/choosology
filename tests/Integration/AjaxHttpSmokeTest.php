<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * HTTP smoke tests against the local PHP built-in server when available.
 */
final class AjaxHttpSmokeTest extends TestCase
{
	private string $base = 'http://127.0.0.1:8000';

	protected function setUp(): void
	{
		$fp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
		if (!$fp) {
			$this->markTestSkipped('PHP dev server not listening on :8000');
		}
		fclose($fp);
	}

	public function testIndexLoads(): void
	{
		[$code, $body] = $this->httpGet('/index.php');
		$this->assertSame(200, $code);
		$this->assertStringContainsString('Choosology', $body);
		$this->assertStringContainsString('Apply for lab access', $body);
		$this->assertStringContainsString('Forgot credentials?', $body);
		$this->assertStringContainsString('scripts/guide.js', $body);
		$this->assertStringContainsString('CHOOSOLOGY_GUIDE', $body);
	}

	/** About, Terms and Privacy render their documents in Classic and Lite (Classic Terms/Privacy once crashed on a missing t()). */
	public function testAboutAndLegalPagesRender(): void
	{
		$pages = array(
			'/about.php' => 'FAQ (Frequently Assumed Questions)',
			'/lite/about.php' => 'What does it cost?',
			'/terms.php' => 'Governing law.',
			'/lite/terms.php' => 'Copyright takedown.',
			'/privacy.php' => 'Non-Personal Data:',
			'/lite/privacy.php' => 'terms.php">Terms and Conditions</a>',
		);
		foreach ($pages as $path => $needle) {
			[$code, $body] = $this->httpGet($path);
			$this->assertSame(200, $code, $path);
			$this->assertStringContainsString($needle, $body, $path);
			$this->assertStringNotContainsString('{under13_policy}', $body, $path);
			$this->assertStringNotContainsString('{terms_url}', $body, $path);
		}
	}

	public function testSignupChallengeJson(): void
	{
		[$code, $body] = $this->httpGet('/ajax/signupchallenge.php');
		$this->assertSame(200, $code);
		$data = json_decode($body, true);
		$this->assertIsArray($data);
		$this->assertTrue(!empty($data['ok']));
		$this->assertNotSame('', $data['nonce'] ?? '');
		$this->assertNotSame('', $data['prompt'] ?? '');
	}

	public function testAuthRejectsBadLogin(): void
	{
		[$code, $body] = $this->httpPostForm('/ajax/authentajax.php', array(
			'loginsubmit' => '1',
			'logname' => 'nobody',
			'logpass' => 'wrong',
		));
		$this->assertSame(200, $code);
		/* 2 = wrong name or password; 3 = too many failures from this address (repeated
		   test runs against the dev server reach the 30-per-15-minutes limit). Both refuse. */
		$this->assertContains(trim($body), array('2', '3'));
	}

	public function testAdminToolsRefuseAnonymousVisitors(): void
	{
		[$code, $body] = $this->httpPostForm('/ajax/restricted.php', array('action' => 'save_news'));
		$this->assertSame(403, $code);
		$this->assertStringContainsString('Admin access required.', $body);

		[$code, $body] = $this->httpGet('/mystuff/restricted.php');
		$this->assertSame(403, $code);
		$this->assertStringNotContainsString('restricted_news_form', $body);

		[$code, $body] = $this->httpGet('/lite/restricted.php?news=news:0');
		$this->assertSame(403, $code);
		$this->assertStringNotContainsString('name="headline"', $body);
	}

	public function testNewsPageHasNoInlineAdminForAnonymousVisitors(): void
	{
		[$code, $body] = $this->httpGet('/news.php');
		$this->assertSame(200, $code);
		$this->assertStringNotContainsString('news-admin-desk-link', $body);
		$this->assertStringNotContainsString('news-add-form', $body);

		/* The old owner-only endpoints are gone; the News Desk replaced them.
		   Unknown paths redirect home (router.php / .htaccess), so expect 302 or 404. */
		$this->assertContains($this->httpGet('/ajax/addnews.php')[0], array(302, 404));
		$this->assertContains($this->httpGet('/ajax/managenews.php')[0], array(302, 404));
	}

	/**
	 * @return array{0:int,1:string}
	 */
	private function httpGet(string $path): array
	{
		$ctx = stream_context_create(array('http' => array(
			'method' => 'GET',
			'ignore_errors' => true,
			'timeout' => 5,
		)));
		$body = (string) file_get_contents($this->base . $path, false, $ctx);
		$code = 0;
		if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
			$code = (int) $m[1];
		}
		return array($code, $body);
	}

	/**
	 * @param array<string,string> $fields
	 * @return array{0:int,1:string}
	 */
	private function httpPostForm(string $path, array $fields): array
	{
		$ctx = stream_context_create(array('http' => array(
			'method' => 'POST',
			'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
			'content' => http_build_query($fields),
			'ignore_errors' => true,
			'timeout' => 5,
		)));
		$body = (string) file_get_contents($this->base . $path, false, $ctx);
		$code = 0;
		if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
			$code = (int) $m[1];
		}
		return array($code, $body);
	}
}
