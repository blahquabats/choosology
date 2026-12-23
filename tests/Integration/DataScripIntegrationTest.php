<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DataScripIntegrationTest extends TestCase
{
	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test DB unavailable');
		}
		require_once CHOOSOLOGY_ROOT . '/lib/datascrip-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';
		if (is_readable(CHOOSOLOGY_ROOT . '/messagesfunc.php')) {
			require_once CHOOSOLOGY_ROOT . '/messagesfunc.php';
		}
		$db = ChoosologyTestDb::mysqli();
		choosology_datascrip_ensure_schema($db);
		choosology_clipboard_ensure_schema($db);
		ChoosologyTestDb::resetFixtures();
	}

	public function testDailyLoginIsIdempotentPerDay(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$a = choosology_datascrip_try_daily_login($db, 'testuser');
		$this->assertTrue($a['ok']);
		$this->assertTrue($a['applied']);
		$this->assertSame(5, $a['amount']);
		$b = choosology_datascrip_try_daily_login($db, 'testuser');
		$this->assertTrue($b['ok']);
		$this->assertFalse($b['applied']);
		$this->assertSame(5, choosology_datascrip_balance($db, 'testuser'));
	}

	public function testLedgerPagesCoverEveryEntryOnceNewestFirst(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$empty = choosology_datascrip_ledger_page($db, 'testuser', 3);
		$this->assertSame(array(array(), 0, 1, 1, 0), array_values($empty));
		for ($i = 1; $i <= 60; $i++) {
			choosology_datascrip_apply($db, 'testuser', 1, 'daily_login', 'x', null, 'daily_login:t' . $i);
		}
		$seen = array();
		foreach (array(1, 2, 3) as $n) {
			$p = choosology_datascrip_ledger_page($db, 'testuser', $n);
			$this->assertSame(array(60, $n, 3, 60), array($p['total'], $p['page'], $p['pages'], $p['balance']));
			$seen = array_merge($seen, array_column($p['entries'], 'balance_after'));
		}
		$this->assertSame(range(60, 1), $seen);
		$this->assertSame(3, choosology_datascrip_ledger_page($db, 'testuser', 99)['page']);
		$this->assertSame(1, choosology_datascrip_ledger_page($db, 'testuser', -4)['page']);
	}

	public function testDatesReadTheMembersSettingOncePerRequest(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$queries = static function () use ($db): int {
			return (int) mysqli_fetch_row(mysqli_query($db, "SHOW SESSION STATUS LIKE 'Questions'"))[1];
		};
		choosology_date_format_ensure_schema($db);
		mysqli_query($db, "UPDATE users SET date_format = 'dmy' WHERE name = 'testuser'");
		choosology_date_format_forget();
		$_SESSION['user'] = 'testuser';
		try {
			$before = $queries();
			for ($i = 0; $i < 50; $i++) {
				$this->assertSame('31/12/2025', nicedatetime('2025-12-31 10:00:00', 'date'));
			}
			$this->assertLessThanOrEqual(2, $queries() - $before);
			/* A change in the same request shows at once. */
			@choosology_date_format_save($db, 'mdy');
			$this->assertSame('12/31/2025', nicedatetime('2025-12-31 10:00:00', 'date'));
		} finally {
			unset($_SESSION['user'], $_COOKIE[CHOOSOLOGY_DATE_FMT_COOKIE]);
			choosology_date_format_forget();
		}
	}

	public function testAchievementAwardsScripOnce(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertTrue(choosology_award_achievement($db, 'testuser', 'lab_initiate'));
		$this->assertSame(25, choosology_datascrip_balance($db, 'testuser'));
		$this->assertFalse(choosology_award_achievement($db, 'testuser', 'lab_initiate'));
		$this->assertSame(25, choosology_datascrip_balance($db, 'testuser'));
	}

	public function testAdminGrantToOneUser(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$res = choosology_datascrip_admin_grant($db, 'adminuser', 'testuser', 12, 'Test grant', false);
		$this->assertTrue($res['ok']);
		$this->assertSame(1, $res['granted']);
		$this->assertSame(12, choosology_datascrip_balance($db, 'testuser'));
		$entries = choosology_datascrip_ledger_entries($db, 'testuser', 5);
		$this->assertNotEmpty($entries);
		$this->assertSame('adminuser', $entries[0]['actor']);
	}
}
