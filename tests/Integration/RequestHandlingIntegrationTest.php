<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** lib/db-helpers.php against the test DB, and connect.php's cross-site check over HTTP. */
final class RequestHandlingIntegrationTest extends TestCase
{
	private string $base = 'http://127.0.0.1:8000';

	public function testPreparedHelpers(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test DB unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$db = ChoosologyTestDb::mysqli();
		mysqli_query($db, 'CREATE TEMPORARY TABLE helper_probe (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(80), n INT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');

		$tricky = "Robert'); DROP TABLE users;-- \\ \"q\" 🙂";
		$this->assertSame(1, choosology_db_exec($db, 'INSERT INTO helper_probe (label, n) VALUES (?, ?)', array($tricky, null)));
		$id = choosology_db_insert_id();
		$this->assertGreaterThan(0, $id);
		choosology_db_exec($db, 'INSERT INTO helper_probe (label, n) VALUES (?, ?), (?, ?)', array('b', 2, 'c', 3));

		$row = choosology_db_one($db, 'SELECT * FROM helper_probe WHERE id = ?', array($id));
		$this->assertSame($tricky, $row['label']);
		$this->assertNull($row['n']);
		$this->assertCount(2, choosology_db_all($db, 'SELECT id FROM helper_probe ORDER BY id LIMIT ?', array(2)));
		$this->assertSame(3, (int) choosology_db_value($db, 'SELECT COUNT(*) FROM helper_probe'));
		$this->assertSame(2, choosology_db_exec($db, 'UPDATE helper_probe SET n = n + ? WHERE n IS NOT NULL', array(1)));
		$this->assertNull(choosology_db_one($db, 'SELECT * FROM helper_probe WHERE label = ?', array('nope')));
		$this->assertSame(-1, choosology_db_exec($db, 'UPDATE no_such_table SET x = ?', array(1)));
		$this->assertNotNull(choosology_db_one($db, "SELECT name FROM users WHERE name = ?", array('testuser')), 'users survived');
	}

	/** @return int HTTP status */
	private function post(string $path, ?string $origin): int
	{
		$headers = "Content-Type: application/x-www-form-urlencoded\r\n" . ($origin !== null ? "Origin: $origin\r\n" : '');
		$ctx = stream_context_create(array('http' => array(
			'method' => 'POST', 'header' => $headers, 'content' => 'loginsubmit=1&logname=nobody&logpass=x',
			'ignore_errors' => true, 'timeout' => 5,
		)));
		@file_get_contents($this->base . $path, false, $ctx);
		if (!isset($http_response_header[0])) {
			$this->markTestSkipped('PHP server on :8000 not running');
		}
		preg_match('/\s(\d{3})\s/', $http_response_header[0], $m);
		return (int) $m[1];
	}

	public function testCrossSitePostsAreRefused(): void
	{
		$this->assertSame(403, $this->post('/ajax/authentajax.php', 'https://evil.example'));
		$this->assertSame(403, $this->post('/lite/login.php', 'null'));
		$this->assertSame(200, $this->post('/ajax/authentajax.php', 'http://127.0.0.1:8000'));
		$this->assertSame(200, $this->post('/ajax/authentajax.php', null));
	}
}
