<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/bulletin-helpers.php';

/**
 * The Lab bulletin: each member chooses its sections and how often, and gets nothing
 * when there is nothing to say (lib/bulletin-helpers.php).
 */
final class BulletinHelpersTest extends TestCase
{
	public function testSectionsKeepBulletinOrderAndDropUnknownOnes(): void
	{
		$this->assertSame(array('activity', 'drafts', 'notes', 'picks'), choosology_bulletin_prefs_normalize(null));
		$this->assertSame(array('activity', 'picks'), choosology_bulletin_prefs_normalize('picks, ACTIVITY ,spam'));
		$this->assertSame(array('drafts'), choosology_bulletin_prefs_normalize(array('drafts')));
		$this->assertSame(array(), choosology_bulletin_prefs_normalize(''));
	}

	public function testFrequencyDefaultsToEveryTwoWeeks(): void
	{
		$this->assertSame('monthly', choosology_bulletin_freq_normalize('Monthly'));
		$this->assertSame('biweekly', choosology_bulletin_freq_normalize('hourly'));
		$this->assertSame('biweekly', choosology_bulletin_freq_normalize(null));
	}

	public function testDueOnlyWhenOptedInWithAnAddressASectionAndTheIntervalPassed(): void
	{
		$now = strtotime('2026-12-31 12:00:00');
		$row = array('newsletter' => 1, 'email' => 'ada@example.com', 'bulletin_prefs' => 'activity', 'bulletin_freq' => 'biweekly', 'bulletin_last_sent' => null);
		$this->assertTrue(choosology_bulletin_is_due($row, $now));
		$this->assertFalse(choosology_bulletin_is_due(array('newsletter' => 0) + $row, $now));
		$this->assertFalse(choosology_bulletin_is_due(array('email' => 'not-an-address') + $row, $now));
		$this->assertFalse(choosology_bulletin_is_due(array('bulletin_prefs' => '') + $row, $now));
		$this->assertFalse(choosology_bulletin_is_due(array('bulletin_last_sent' => '2026-12-25 12:00:00') + $row, $now));
		$this->assertTrue(choosology_bulletin_is_due(array('bulletin_last_sent' => '2026-12-17 12:00:00') + $row, $now));
		$this->assertFalse(choosology_bulletin_is_due(array('bulletin_freq' => 'monthly', 'bulletin_last_sent' => '2026-12-17 12:00:00') + $row, $now));
	}

	public function testPeriodStartsAtTheLastBulletinOrOneIntervalBack(): void
	{
		$now = strtotime('2026-12-31 12:00:00');
		$this->assertSame(strtotime('2026-12-20 08:00:00'), choosology_bulletin_since(array('bulletin_last_sent' => '2026-12-20 08:00:00'), $now));
		$this->assertSame($now - 30 * 86400, choosology_bulletin_since(array('bulletin_freq' => 'monthly'), $now));
	}

	public function testEmailCarriesOnlyItsSectionsAndAlwaysTheSettingsAndStopLinks(): void
	{
		$mail = choosology_bulletin_render(
			'Ada',
			array('drafts' => array('* The Tower (last edited Dec 1, 2026)')),
			strtotime('2026-12-01'),
			strtotime('2026-12-15'),
			'https://choosology.com/index.php#/mystuff/account',
			'https://choosology.com/lite/bulletin.php?u=Ada&t=abc'
		);
		$this->assertSame(t('bulletin.email.subject', array('date' => 'Dec 15, 2026')), $mail['subject']);
		$this->assertStringContainsString("Hello Ada,", $mail['body']);
		$this->assertStringContainsString("Unfinished experiments\n----------------------\n* The Tower", $mail['body']);
		$this->assertStringNotContainsString('You might like', $mail['body']);
		$this->assertStringContainsString(t('bulletin.email.settings', array('url' => 'https://choosology.com/index.php#/mystuff/account')), $mail['body']);
		$this->assertStringContainsString(t('bulletin.email.stop', array('url' => 'https://choosology.com/lite/bulletin.php?u=Ada&t=abc')), $mail['body']);
		$this->assertStringContainsString("\n" . t('bulletin.email.signoff') . "\n\nYou get this because you asked for the Lab bulletin.\n", $mail['body']);
		$this->assertStringContainsString(t('bulletin.email.intro', array('from' => 'Dec 1', 'to' => 'Dec 15, 2026')), $mail['body']);
	}

	public function testActivityLinesReadAsOneSentence(): void
	{
		$counts = implode(t('bulletin.list_separator'), array(
			t('bulletin.activity.comments', array('n' => 2)),
			t('bulletin.activity.endings', array('n' => 1)),
		));
		$this->assertSame('The Lantern: 2 new comments, 1 ending found', t('bulletin.activity.line', array('title' => 'The Lantern', 'counts' => $counts)));
		$this->assertSame('1 new rating', t('bulletin.activity.ratings', array('n' => 1)));
		$this->assertSame('Untitled', choosology_bulletin_title('  '));
		$this->assertSame('Activity on your experiments', choosology_bulletin_heading('activity'));
	}

	public function testAccountSettingsShapeTheBulletin(): void
	{
		$stored = choosology_legacy_password_hash('secret');
		$v = choosology_account_validate_input(array('newsletter' => '1', 'bulletin_prefs' => array('picks', 'notes'), 'bulletin_freq' => 'monthly'), $stored);
		$this->assertSame(1, $v['newsletter']);
		$this->assertSame('notes,picks', $v['bulletin_prefs']);
		$this->assertSame('monthly', $v['bulletin_freq']);
		$this->assertNull(choosology_account_validate_input(array('about' => 'Hi'), $stored)['bulletin_prefs']);
	}

	public function testStopPageOnlyStopsOnTheButtonNotOnOpeningTheLink(): void
	{
		$page = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lite/bulletin.php');
		$this->assertStringContainsString("if (\$valid && \$isPost && choosology_post('stop') !== '')", $page);
		$this->assertStringContainsString('hash_equals(', $page);
		$this->assertStringContainsString("th('bulletin.stop.ask', array('name' => \$name))", $page);
	}

	public function testSignupPutsTheEmailChoicesInAnInsetUnderTheAddress(): void
	{
		$index = (string) file_get_contents(CHOOSOLOGY_ROOT . '/index.php');
		$email = strpos($index, 'id="signup-email"');
		$this->assertStringContainsString('<label class="signup-label" for="signup-email"><?php echo th(\'auth.signup.email\'); ?></label>', $index);
		foreach (array('class="signup-email-inset"', 'id="signup-email-policy"', 'id="signup-welcome"', 'id="signup-newsletter"') as $part) {
			$this->assertGreaterThan($email, strpos($index, $part), $part);
			$this->assertLessThan(strpos($index, 'id="signup-pass1"'), strpos($index, $part), $part);
		}
		$lite = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lite/signup.php');
		$this->assertStringContainsString('<label for="email"><?php echo th(\'auth.signup.email\'); ?></label>', $lite);
		$this->assertSame('Email address', t('auth.signup.email'));
		$this->assertStringContainsString('name="newsletter" value="1"', $lite);
	}
}
