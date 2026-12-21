<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The bulletin's stop page: opening the link only asks, the button stops it, a wrong code changes nothing.
 */
final class BulletinStopHttpTest extends TestCase
{
	private mysqli $db;
	private string $token;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		$fp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
		if (!$fp) {
			$this->markTestSkipped('PHP dev server not listening on :8000');
		}
		fclose($fp);
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		require_once dirname(__DIR__, 2) . '/lib/bulletin-helpers.php';
		choosology_bulletin_ensure_schema($this->db);
		mysqli_query($this->db, "UPDATE users SET newsletter = 1 WHERE name = 'testuser'");
		$this->token = choosology_bulletin_token($this->db, 'testuser');
	}

	protected function tearDown(): void
	{
		if (isset($this->db)) {
			ChoosologyTestDb::resetFixtures();
		}
	}

	private function newsletter(): int
	{
		$row = mysqli_fetch_assoc(mysqli_query($this->db, "SELECT newsletter FROM users WHERE name = 'testuser'"));
		return (int) $row['newsletter'];
	}

	private function request(string $method, string $query, array $form = array()): string
	{
		$opts = array('http' => array('method' => $method, 'ignore_errors' => true, 'timeout' => 10));
		if ($form) {
			$opts['http']['header'] = "Content-Type: application/x-www-form-urlencoded\r\n";
			$opts['http']['content'] = http_build_query($form);
		}
		return (string) @file_get_contents('http://127.0.0.1:8000/lite/bulletin.php' . $query, false, stream_context_create($opts));
	}

	public function testOpeningTheLinkOnlyAsks(): void
	{
		$body = $this->request('GET', '?u=testuser&t=' . $this->token);
		$this->assertStringContainsString('Stop sending the Lab bulletin to <strong>testuser</strong>?', $body);
		$this->assertStringContainsString('>Stop the bulletin</button>', $body);
		$this->assertSame(1, $this->newsletter());
	}

	public function testTheButtonStopsIt(): void
	{
		$body = $this->request('POST', '', array('u' => 'testuser', 't' => $this->token, 'stop' => '1'));
		$this->assertStringContainsString('Done. The Lab bulletin is stopped for <strong>testuser</strong>', $body);
		$this->assertSame(0, $this->newsletter());
		$again = $this->request('GET', '?u=testuser&t=' . $this->token);
		$this->assertStringContainsString('already off for <strong>testuser</strong>', $again);
	}

	public function testAWrongCodeChangesNothing(): void
	{
		$body = $this->request('POST', '', array('u' => 'testuser', 't' => str_repeat('0', 32), 'stop' => '1'));
		$this->assertStringContainsString('This link is incomplete or out of date.', $body);
		$this->assertStringContainsString('>My Account</a>', $body);
		$this->assertSame(1, $this->newsletter());
	}
}
