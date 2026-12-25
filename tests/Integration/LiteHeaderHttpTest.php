<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** The top of every Lite page: the account at the top right, places in the menu. */
final class LiteHeaderHttpTest extends TestCase
{
	private string $cookie = '';

	protected function setUp(): void
	{
		ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		choosology_db_exec(ChoosologyTestDb::mysqli(), 'DELETE FROM signin_failures');
	}

	protected function tearDown(): void
	{
		ChoosologyTestDb::resetFixtures();
	}

	private function page(string $path, ?array $fields = null): string
	{
		$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
			'method' => $fields === null ? 'GET' : 'POST',
			'header' => array('Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $this->cookie),
			'content' => http_build_query($fields ?? array()), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
		))));
		foreach ($http_response_header as $h) {
			if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $h, $m)) {
				$this->cookie = $m[1];
			}
		}
		return $body;
	}

	private function part(string $html, string $pattern): string
	{
		$this->assertSame(1, preg_match($pattern, $html, $m), $pattern);
		return $m[0];
	}

	public function testVisitorsSignInAtTheTopAndFindAboutBesideTheDescription(): void
	{
		$home = $this->page('/lite/index.php');
		$this->assertStringContainsString('>Sign in</a>', $this->part($home, '/<p class="lite-userbox">.*?<\/p>/s'));
		$this->assertStringNotContainsString('login.php', $this->part($home, '/<nav class="lite-menubar".*?<\/nav>/s'));
		$this->assertStringContainsString('about.php', $this->part($home, '/<div class="lite-home-hello">.*?<\/div>/s'));
		$this->assertSame(1, substr_count($home, 'about.php'));
		$this->assertSame(1, substr_count($home, 'login.php'));
	}

	public function testMembersSeeTheirAccountAndTheWayOutThere(): void
	{
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		foreach (array('index.php', 'browse.php') as $path) {
			$html = $this->page('/lite/' . $path);
			$box = $this->part($html, '/<p class="lite-userbox">.*?<\/p>/s');
			foreach (array('<strong>testuser</strong>', 'account.php', '>Sign out</a>') as $part) {
				$this->assertStringContainsString($part, $box);
			}
			$this->assertLessThan(strpos($html, 'lite-menubar'), strpos($html, 'lite-userbox'), 'above the menu');
			$this->assertStringNotContainsString('login.php', $this->part($html, '/<nav class="lite-menubar".*?<\/nav>/s'));
		}
	}

	public function testMyAccountIsMarkedOnItsOwnPages(): void
	{
		$current = '/<a [^>]*aria-current="page"[^>]*>([^<]*)</';
		$this->assertDoesNotMatchRegularExpression($current, $this->page('/lite/labels.php'), 'a visitor has no account to mark');
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		foreach (array('account.php', 'labels.php', 'bulletin.php') as $path) {
			preg_match_all($current, $this->page('/lite/' . $path), $m);
			$this->assertSame(array('My Account'), $m[1], $path);
		}
		preg_match_all($current, $this->page('/lite/browse.php'), $m);
		$this->assertSame(array('Browse'), $m[1]);
	}
}
