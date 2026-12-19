<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/visit-helpers.php';

/**
 * Returning members: the previous visit decides when the Clipboard opens by itself
 * and what "Since your last visit" counts from (lib/visit-helpers.php).
 */
final class VisitHelpersTest extends TestCase
{
	public function testLegacyAndEmptyLoginTimesMeanNoPreviousVisit(): void
	{
		$this->assertNull(choosology_visit_time(null));
		$this->assertNull(choosology_visit_time(''));
		$this->assertNull(choosology_visit_time('0000-00-00 00:00:00'));
		$this->assertSame(strtotime('2026-12-01 10:00:00'), choosology_visit_time('2026-12-01 10:00:00'));
	}

	public function testDaysAway(): void
	{
		$now = strtotime('2026-12-15 12:00:00');
		$this->assertNull(choosology_visit_away_days(null, $now));
		$this->assertSame(3.5, choosology_visit_away_days('2026-12-12 00:00:00', $now));
		$this->assertSame(0.0, choosology_visit_away_days('2026-12-16 00:00:00', $now));
	}

	public function testClipboardOpensOnAFirstVisitOrAfterAFewDaysAway(): void
	{
		$this->assertTrue(choosology_clipboard_auto_open_due(null, true));
		$this->assertFalse(choosology_clipboard_auto_open_due(0.4, true));
		$this->assertFalse(choosology_clipboard_auto_open_due(CHOOSOLOGY_CLIPBOARD_AWAY_DAYS - 0.01, true));
		$this->assertTrue(choosology_clipboard_auto_open_due((float) CHOOSOLOGY_CLIPBOARD_AWAY_DAYS, true));
		$this->assertFalse(choosology_clipboard_auto_open_due(null, false));
		$this->assertFalse(choosology_clipboard_auto_open_due(30.0, false));
	}

	public function testSettingDefaultsToOn(): void
	{
		$this->assertTrue(choosology_clipboard_auto_flag(null));
		$this->assertTrue(choosology_clipboard_auto_flag(''));
		$this->assertTrue(choosology_clipboard_auto_flag('1'));
		$this->assertFalse(choosology_clipboard_auto_flag('0'));
		$this->assertFalse(choosology_clipboard_auto_flag(0));
	}

	public function testSinceYourLastVisitOnlyAfterAFewDaysAway(): void
	{
		$saved = $_SESSION ?? null;
		$_SESSION = array('visit_prev' => '2026-12-01 09:00:00', 'visit_away_days' => 14.2);
		$this->assertSame('2026-12-01 09:00:00', choosology_visit_since());
		$_SESSION['visit_away_days'] = 0.5;
		$this->assertNull(choosology_visit_since());
		$_SESSION = array('visit_prev' => '', 'visit_away_days' => null);
		$this->assertNull(choosology_visit_since());
		$_SESSION = $saved;
	}

	public function testEveryWayOfSigningInRecordsAVisit(): void
	{
		/* Every sign-in goes through choosology_signin_start_session(), which records the visit. */
		$this->assertStringContainsString('choosology_record_visit(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/signin-helpers.php'));
		foreach (array('ajax/authentajax.php', 'lite/login.php', 'authent.php', 'lib/signup-helpers.php') as $file) {
			$this->assertStringContainsString('choosology_signin_start_session(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $file), $file);
		}
	}
}
