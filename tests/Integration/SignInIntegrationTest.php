<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** choosology_signin_attempt(): password upgrade and the failed-attempt limit. */
final class SignInIntegrationTest extends TestCase
{
	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test DB unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$db = ChoosologyTestDb::mysqli();
		choosology_signin_ensure_schema($db);
		mysqli_query($db, 'DELETE FROM signin_failures');
		$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
	}

	private function storedPass(string $name): string
	{
		$r = mysqli_query(ChoosologyTestDb::mysqli(), "SELECT pass FROM users WHERE name = '$name' LIMIT 1");
		return (string) (mysqli_fetch_assoc($r)['pass'] ?? '');
	}

	public function testLegacyPasswordSignsInAndIsUpgraded(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertTrue(choosology_password_is_legacy($this->storedPass('testuser')));

		$ok = choosology_signin_attempt($db, 'testuser', 'testpass');
		$this->assertSame('ok', $ok['status']);
		$this->assertSame('testuser', $ok['user']['name']);

		$after = $this->storedPass('testuser');
		$this->assertFalse(choosology_password_is_legacy($after));
		$this->assertTrue(choosology_password_verify('testpass', $after));
		$this->assertSame('ok', choosology_signin_attempt($db, 'test@example.com', 'testpass')['status']);
	}

	public function testWrongPasswordsAreLimitedPerAccount(): void
	{
		$db = ChoosologyTestDb::mysqli();
		for ($i = 0; $i < CHOOSOLOGY_SIGNIN_MAX_PER_ACCOUNT; $i++) {
			$this->assertSame('wrong', choosology_signin_attempt($db, 'testuser', 'nope' . $i)['status']);
		}
		/* Even the right password waits now. */
		$this->assertSame('throttled', choosology_signin_attempt($db, 'TestUser', 'testpass')['status']);
		/* Another account from another address is unaffected. */
		$_SERVER['REMOTE_ADDR'] = '192.0.2.99';
		$this->assertSame('ok', choosology_signin_attempt($db, 'adminuser', 'testpass')['status']);
	}

	public function testSuccessClearsEarlierFailures(): void
	{
		$db = ChoosologyTestDb::mysqli();
		for ($i = 0; $i < CHOOSOLOGY_SIGNIN_MAX_PER_ACCOUNT - 1; $i++) {
			choosology_signin_attempt($db, 'testuser', 'nope');
		}
		$this->assertSame('ok', choosology_signin_attempt($db, 'testuser', 'testpass')['status']);
		$this->assertSame(0, choosology_signin_failure_counts($db, 'testuser', '192.0.2.10')['account']);
	}

	public function testPasswordColumnIsWideEnough(): void
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_password_ensure_schema($db);
		$row = mysqli_fetch_assoc(mysqli_query($db, "SHOW COLUMNS FROM users LIKE 'pass'"));
		$this->assertMatchesRegularExpression('/varchar\(255\)/i', (string) $row['Type']);
	}

	public function testSignupStoresAModernHashAndSignsIn(): void
	{
		$db = ChoosologyTestDb::mysqli();
		require_once CHOOSOLOGY_ROOT . '/lib/signup-helpers.php';
		mysqli_query($db, "DELETE FROM users WHERE name = 'newbie'");
		$typed = "it's & <ok>";
		$r = choosology_signup_create_account($db, 'newbie', 'newbie@example.com', $typed, $typed, false, false);
		$this->assertSame(1, $r['ok'], (string) ($r['error'] ?? ''));
		$this->assertSame('newbie', $_SESSION['user'] ?? null);
		$this->assertFalse(choosology_password_is_legacy($this->storedPass('newbie')));
		$this->assertSame('ok', choosology_signin_attempt($db, 'newbie', $typed)['status']);
		$long = choosology_signup_create_account($db, 'newbie2', 'n2@example.com', str_repeat('x', 73), str_repeat('x', 73), false, false);
		$this->assertSame(0, $long['ok']);
		mysqli_query($db, "DELETE FROM users WHERE name = 'newbie'");
	}
}
