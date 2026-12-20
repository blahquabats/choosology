<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DataScripHelpersTest extends TestCase
{
	public function testSignAndFormat(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/datascrip-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/paths-config.php';
		$this->assertSame("\u{20C3}", choosology_datascrip_sign());
		$this->assertSame("\u{20C3} 1,234", choosology_datascrip_format(1234));
		$this->assertSame('42', choosology_datascrip_format(42, false));
		$this->assertStringContainsString('images/datascrip.png', choosology_datascrip_sign_url());
		$html = choosology_datascrip_format_html(1234);
		$this->assertStringContainsString('datascrip.png', $html);
		$this->assertStringContainsString('1,234', $html);
		$this->assertStringContainsString('<img', $html);
	}

	public function testRewardCatalogCoversAchievementsAndActivities(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/datascrip-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';
		$rewards = choosology_datascrip_reward_catalog();
		$this->assertArrayHasKey('daily_login', $rewards['activities']);
		$this->assertGreaterThan(0, $rewards['activities']['daily_login']);
		foreach (array_keys(choosology_achievement_catalog()) as $key) {
			$this->assertArrayHasKey($key, $rewards['achievements'], $key);
			$this->assertGreaterThan(0, $rewards['achievements'][$key]);
		}
	}

	public function testReasonLabels(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/datascrip-helpers.php';
		$this->assertSame('Daily lab check-in', choosology_datascrip_reason_label('daily_login'));
		$this->assertSame('Custom memo', choosology_datascrip_reason_label('daily_login', 'Custom memo'));
	}

	public function testMemoDayRespectsDateFormat(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/datascrip-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/lib/date-format-helpers.php';
		$_COOKIE = array();
		$_COOKIE[CHOOSOLOGY_DATE_FMT_COOKIE] = 'mdy';
		$this->assertSame('10/08/2026', choosology_datascrip_memo_day(null, '2026-10-08'));
		$_COOKIE[CHOOSOLOGY_DATE_FMT_COOKIE] = 'dmy';
		$this->assertSame('08/10/2026', choosology_datascrip_memo_day(null, '2026-10-08'));
	}

	/** Memos the system wrote in English are rebuilt from the entry, so they follow the reader's language. */
	public function testLedgerLabelsAreRebuiltFromTheEntry(): void
	{
		$day = choosology_datascrip_memo_day(null, '2020-06-03');
		$this->assertMatchesRegularExpression('#^(06/03|03/06)/2020$#', $day);
		$this->assertSame('Daily lab check-in (' . $day . ')', choosology_datascrip_entry_label('daily_login', 'Daily lab check-in (06/03/2020)', 'daily_login:2020-06-03'));
		$this->assertSame('Played an experiment (' . $day . ')', choosology_datascrip_entry_label('daily_play', 'x', 'daily_play:2020-06-03'));
		$this->assertSame('Catalogued end screen #12 in experiment #5', choosology_datascrip_entry_label('ending_find', '', 'ending_find:5:12'));
		$this->assertSame('Office shop: Corner Plant', choosology_datascrip_entry_label('office_shop', 'Office shop: Corner Plant', 'office_shop:ada:corner__plant'));
		$this->assertSame('Office shop: My Lamp', choosology_datascrip_entry_label('office_shop', 'Office shop: My Lamp', 'office_shop:ada:admin__lamp'));
		$this->assertSame('Award from Bo', choosology_datascrip_entry_label('admin_grant', 'Award from Bo', 'admin:Bo:1:ada', 'Bo'));
		/* What an admin typed stays as typed. */
		$this->assertSame('For the contest', choosology_datascrip_entry_label('admin_grant', 'For the contest', 'admin:Bo:1:ada', 'Bo'));
		$this->assertSame('Degree: Lab Initiate', choosology_datascrip_entry_label('achievement:lab_initiate', 'Degree: Lab Initiate', 'achievement:lab_initiate'));
	}
}
