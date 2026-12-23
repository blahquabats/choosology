<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * HTTP smoke tests against the local PHP built-in server when available.
 */
final class AjaxHttpSmokeTest extends TestCase
{
	private string $base;

	protected function setUp(): void
	{
		$this->base = ChoosologyTestServer::base();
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

	/** Every script and stylesheet a page names is there, and no page shows its own code. */
	public function testPagesNameFilesThatExist(): void
	{
		ChoosologyTestDb::resetFixtures();
		$db = ChoosologyTestDb::mysqli();
		choosology_db_exec($db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount, review_status) VALUES ('testuser', NOW(), 'T', '0', NOW(), 'public', '', 0, 'cleared')");
		$adv = choosology_db_insert_id();
		choosology_db_exec($db, "INSERT INTO advscreens (user, name, text, advused) VALUES ('testuser', 's', 'x', ?)", array((string) $adv));
		choosology_db_exec($db, 'UPDATE advs SET `begin` = ? WHERE id = ?', array(choosology_db_insert_id(), $adv));
		$seen = array();
		foreach (array('/index.php', '/home.php', '/browse.php', '/news.php', "/view.php?id=$adv", '/vised.php?try=1', '/resetpass.php', '/lite/index.php', "/lite/view.php?id=$adv") as $page) {
			[$code, $body] = $this->httpGet($page);
			$this->assertSame(200, $code, $page);
			$this->assertStringNotContainsString('<?php', $body, $page);
			preg_match_all('#<(?:script|link)\b[^>]*?(?:src|href)=["\']([^"\']+\.(?:js|css)[^"\']*)["\']#', $body, $m);
			foreach ($m[1] as $url) {
				$seen[ltrim(html_entity_decode($url), '/')] = $page;
			}
		}
		$this->assertArrayHasKey(choosology_asset('scripts/view.js'), $seen);
		foreach ($seen as $url => $page) {
			$this->assertFileExists(CHOOSOLOGY_ROOT . '/' . strtok($url, '?'), "$page names $url");
		}
		ChoosologyTestDb::resetFixtures();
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
