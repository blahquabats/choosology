<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Degrees in up to four levels: reached by counts, paid once each, shown by the trinket. */
final class DegreeLevelsIntegrationTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('MariaDB choosology_test not available');
		}
		require_once CHOOSOLOGY_ROOT . '/lib/restricted-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/lib/degree-admin-helpers.php';
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		$this->clean();
	}

	protected function tearDown(): void
	{
		if (isset($this->db)) {
			$this->clean();
		}
	}

	private function clean(): void
	{
		foreach (array('office_inventory', 'office_loadout', 'office_trinket_slots') as $t) {
			mysqli_query($this->db, "DELETE FROM `$t` WHERE uname = 'testuser'");
		}
		mysqli_query($this->db, 'DELETE FROM degree_catalog');
		mysqli_query($this->db, "DELETE FROM office_catalog WHERE item_key LIKE 'trinket\\_\\_test\\_%'");
		choosology_degree_rows($this->db, true);
	}

	private function todos(int $done): void
	{
		mysqli_query($this->db, "DELETE FROM clipboard_todos WHERE uname = 'testuser'");
		for ($i = 0; $i < $done; $i++) {
			mysqli_query($this->db, "INSERT INTO clipboard_todos (uname, body, done, created_at) VALUES ('testuser', 'x', 1, NOW())");
		}
	}

	public function testTheChecklistTipGoesOnceOrientationIsComplete(): void
	{
		choosology_db_exec($this->db, "DELETE FROM user_achievements WHERE uname = 'testuser'");
		$cookie = '';
		$get = static function (string $path, ?array $form = null) use (&$cookie): string {
			$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
				'method' => $form === null ? 'GET' : 'POST', 'content' => http_build_query($form ?? array()), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
				'header' => array('Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie),
			))));
			foreach ($http_response_header as $h) {
				if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $h, $m)) {
					$cookie = $m[1];
				}
			}
			return $body;
		};
		$get('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$this->assertStringContainsString(th('office.degrees.tip'), $get('/mystuff/degrees.php'));
		choosology_award_achievement($this->db, 'testuser', 'orientation_complete');
		$page = $get('/mystuff/degrees.php');
		$this->assertStringContainsString(th('office.degree.orientation_complete'), $page);
		$this->assertStringNotContainsString(th('office.degrees.tip'), $page);
		choosology_db_exec($this->db, "DELETE FROM user_achievements WHERE uname = 'testuser'");
	}

	private function item(array $state, string $key): array
	{
		return array_column($state['catalog'], null, 'item_key')[$key];
	}

	private function form(array $over = array()): array
	{
		return $over + array('label' => 'Test Critic', 'blurb' => 'Rated experiments.', 'group' => 'reading', 'metric' => 'todos_done',
			'levels' => array(1 => '2', 2 => '4', 3 => '', 4 => ''), 'reward' => 7, 'active' => 1);
	}

	private function png(int $size = 32): string
	{
		ob_start();
		imagepng(imagecreatetruecolor($size, $size));
		return (string) ob_get_clean();
	}

	public function testCountsRaiseAHeldDegreeAndEachLevelPaysOnce(): void
	{
		$this->todos(50);
		$this->assertSame(array(), choosology_degree_sync($this->db, 'testuser'), 'a built-in starts with its own event');
		$this->assertTrue(choosology_award_achievement($this->db, 'testuser', 'taskmaster'));
		$this->assertSame(array('taskmaster'), choosology_degree_sync($this->db, 'testuser'));
		$this->assertSame(3, choosology_degree_held($this->db, 'testuser')['taskmaster']);
		$this->assertSame(10 + 20 + 30, choosology_datascrip_balance($this->db, 'testuser'));
		$labels = array_map(static function (array $e): string {
			return choosology_datascrip_entry_label((string) $e['reason_key'], (string) $e['memo'], (string) $e['idempotency_key']);
		}, choosology_db_all($this->db, "SELECT * FROM datascrip_ledger WHERE uname = 'testuser' ORDER BY id"));
		$this->assertStringContainsString(t('office.level.bachelor'), $labels[1]);
		$this->assertStringContainsString(t('office.level.master'), $labels[2]);

		$this->todos(0);
		$this->assertSame(array(), choosology_degree_sync($this->db, 'testuser'));
		$this->assertFalse(choosology_award_achievement($this->db, 'testuser', 'taskmaster', 2));
		$this->assertSame(3, choosology_degree_held($this->db, 'testuser')['taskmaster'], 'a level never goes down');
		$this->assertSame(1, (int) choosology_db_value($this->db, "SELECT COUNT(*) FROM user_achievements WHERE uname = 'testuser'"));
	}

	public function testTheTrinketAndItsPedestalFollowTheLevel(): void
	{
		choosology_award_achievement($this->db, 'testuser', 'taskmaster');
		choosology_office_place_trinket($this->db, 'testuser', 0, 'trinket__taskmaster');
		$state = choosology_office_state($this->db, 'testuser');
		$this->assertSame(1, $state['pedestals'][0]['level']);
		$this->assertStringContainsString('trinket__taskmaster.png', $state['pedestals'][0]['asset_url']);
		$this->assertStringContainsString('10', $this->item($state, 'trinket__taskmaster')['next']);

		$this->todos(150);
		$state = choosology_office_state($this->db, 'testuser');
		$this->assertSame(4, $state['pedestals'][0]['level']);
		$this->assertStringContainsString('trinket__taskmaster__4.png', $state['pedestals'][0]['asset_url']);
		$item = $this->item($state, 'trinket__taskmaster');
		$this->assertSame(t('office.level.doctorate'), $item['level_label']);
		$this->assertStringContainsString('150', $item['raised']);
		$this->assertSame('', $item['next']);
	}

	public function testTheToastTellsAnUpgradeFromANewDegree(): void
	{
		choosology_award_achievement($this->db, 'testuser', 'taskmaster');
		choosology_db_exec($this->db, "UPDATE user_achievements SET earned_at = NOW() - INTERVAL 2 DAY, level_at = NULL WHERE uname = 'testuser'");
		choosology_db_exec($this->db, "UPDATE datascrip_ledger SET created_at = NOW() - INTERVAL 2 DAY WHERE uname = 'testuser'");
		choosology_db_exec($this->db, "UPDATE office_inventory SET acquired_at = NOW() - INTERVAL 2 DAY WHERE uname = 'testuser'");
		choosology_db_exec($this->db, "UPDATE users SET awards_seen_at = NOW() - INTERVAL 1 DAY WHERE name = 'testuser'");
		$this->todos(50);
		$awards = choosology_awards_collect($this->db, 'testuser');
		$this->assertCount(1, $awards);
		$this->assertTrue($awards[0]['raised']);
		$this->assertSame(3, $awards[0]['level']);
		$this->assertSame(20 + 30, $awards[0]['scrip'], 'both levels reached at once');
		$this->assertSame(t('office.awards.pedestal_silver', array('item' => t('office.item.trinket__taskmaster.label'))), $awards[0]['reason']);
		$this->assertStringContainsString(t('office.awards.raised_title'), choosology_awards_lite_html($awards));
		$this->assertSame(array(), choosology_awards_collect($this->db, 'testuser'));
	}

	public function testAnAdminAddsADegreeWithPicturesAndMembersReceiveIt(): void
	{
		$dir = sys_get_temp_dir();
		$bad = choosology_degree_admin_save($this->db, $this->form(), array(1 => $this->png(16)));
		$this->assertFalse($bad['ok']);
		$this->assertFalse(choosology_degree_admin_save($this->db, $this->form(), array(2 => $this->png()))['ok'], 'the first picture comes first');
		$this->assertFalse(choosology_degree_admin_save($this->db, $this->form(), array(1 => $this->png(), 3 => $this->png()))['ok'], 'no such level');
		$res = choosology_degree_admin_save($this->db, $this->form(), array(1 => $this->png(), 2 => $this->png()));
		$this->assertTrue($res['ok'], $res['error'] ?? '');
		$this->assertSame('test_critic', $res['key']);

		$this->todos(1);
		$this->assertSame(array(), choosology_degree_sync($this->db, 'testuser'));
		$this->todos(4);
		$state = choosology_office_state($this->db, 'testuser');
		$this->assertSame(2, choosology_degree_held($this->db, 'testuser')['test_critic']);
		$this->assertSame(7 + 14, choosology_datascrip_balance($this->db, 'testuser'));
		$item = $this->item($state, 'trinket__test_critic');
		$this->assertTrue($item['owned']);
		$this->assertStringContainsString('degree__test_critic__2.png', $item['asset_url']);
		$this->assertStringContainsString('Rated experiments.', $item['earned']);
		$this->assertFalse(choosology_office_state($this->db, 'adminuser')['catalog'] === array());
		$this->assertFalse($this->item(choosology_office_state($this->db, 'adminuser'), 'trinket__test_critic')['owned'], 'not a gift to everyone');

		/* Retired: kept by holders, gone for everyone else. */
		$this->assertTrue(choosology_degree_admin_save($this->db, $this->form(array('key' => 'test_critic', 'active' => 0)))['ok']);
		$this->assertContains('test_critic', array_column(choosology_user_achievements($this->db, 'testuser'), 'key'));
		$this->assertNotContains('test_critic', array_column(choosology_user_achievements($this->db, 'adminuser'), 'key'));
		foreach (array('trinket__test_critic.png', 'degree__test_critic__2.png') as $f) {
			@unlink(choosology_office_upload_dir() . '/' . $f);
		}
	}

	public function testEditingABuiltInKeepsItsFirstLevelAndItsCatalogWording(): void
	{
		$d = choosology_achievement_catalog($this->db)['taskmaster'];
		$save = choosology_degree_admin_save($this->db, array('key' => 'taskmaster', 'label' => $d['label'], 'blurb' => $d['blurb'], 'group' => $d['group'],
			'metric' => 'todos_done', 'levels' => array(1 => '9', 2 => '5', 3 => '', 4 => ''), 'reward' => 10,
			'trinket_label' => t('office.item.trinket__taskmaster.label'), 'trinket_blurb' => t('office.item.trinket__taskmaster.blurb')));
		$this->assertTrue($save['ok'], $save['error'] ?? '');
		$this->assertSame('', choosology_degree_rows($this->db)['taskmaster']['label']);
		$this->assertSame(array(1 => 1, 2 => 5), choosology_achievement_catalog($this->db)['taskmaster']['levels']);
		$this->assertFalse(choosology_office_catalog_map($this->db)['trinket__taskmaster']['admin_edited']);
	}

	private function endings(int $n): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/ending-helpers.php';
		mysqli_query($this->db, "DELETE FROM ending_finds WHERE uname = 'testuser'");
		for ($i = 1; $i <= $n; $i++) {
			mysqli_query($this->db, "INSERT INTO ending_finds (uname, adv, screen, found_at) VALUES ('testuser', 9999, $i, NOW())");
		}
	}

	public function testTheFirstEndingEarnsTheSpecimenAndMoreRaiseIt(): void
	{
		choosology_office_on_ending_find($this->db, 'testuser');
		$this->assertSame(1, choosology_degree_held($this->db, 'testuser')['terminal_specimen']);
		$this->assertContains('trinket__terminal_specimen', choosology_office_owned_keys($this->db, 'testuser'));
		$this->endings(50);
		$item = $this->item(choosology_office_state($this->db, 'testuser'), 'trinket__terminal_specimen');
		$this->assertSame(3, $item['level']);
		$this->assertStringContainsString('trinket__terminal_specimen__3.png', $item['asset_url']);
		$this->endings(0);
	}

	public function testMembersWhoFoundEndingsBeforeTheDegreeReceiveIt(): void
	{
		choosology_office_grant_item($this->db, 'testuser', 'trinket__terminal_specimen', 'ending_find');
		$this->assertSame(array(), choosology_degree_sync($this->db, 'testuser'));
		$this->endings(12);
		$this->assertSame(array('terminal_specimen'), choosology_degree_sync($this->db, 'testuser'));
		$this->assertSame(2, choosology_degree_held($this->db, 'testuser')['terminal_specimen']);
		$item = $this->item(choosology_office_state($this->db, 'testuser'), 'trinket__terminal_specimen');
		$this->assertStringContainsString(t('office.degree.terminal_specimen'), $item['earned']);
		$this->endings(0);
	}

	public function testAdminsGrantAndRaiseALevel(): void
	{
		$this->assertTrue(choosology_restricted_grant_degree($this->db, 'adminuser', 'testuser', 'field_release', 2)['ok']);
		$this->assertTrue(choosology_restricted_grant_degree($this->db, 'adminuser', 'testuser', 'field_release', 1)['already']);
		$record = array_column(choosology_restricted_degree_record($this->db, 'testuser')['degrees'], null, 'key');
		$this->assertSame(3, $record['field_release']['next_level']);
		$mine = array_column(choosology_user_achievements($this->db, 'testuser', true), null, 'key')['field_release'];
		$this->assertSame(t('office.level.raised', array('level' => t('office.level.bachelor'))), $mine['raised'], 'no count claimed for a grant');
		$this->assertSame(1, $record['scribbler']['next_level']);
		$this->assertFalse(choosology_restricted_grant_degree($this->db, 'adminuser', 'testuser', 'scribbler', 2)['ok'], 'only one level');
	}

	public function testEveryCountRuns(): void
	{
		$types = array_keys(choosology_office_requirement_types());
		$counts = choosology_office_requirement_metrics($this->db, 'testuser', $types);
		$this->assertSame($types, array_keys($counts));
		mysqli_query($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount) VALUES ('testuser', NOW(), 'A', '', NOW(), 'private', '', 0)");
		$id = mysqli_insert_id($this->db);
		foreach (array('Words', '', 'More') as $text) {
			mysqli_query($this->db, "INSERT INTO advscreens (user, title, name, text, created, advused, wordcount) VALUES ('testuser', '', 's', '$text', NOW(), '$id', 0)");
		}
		$counts = choosology_office_requirement_metrics($this->db, 'testuser', array('experiments', 'screens'));
		$this->assertSame(array('experiments' => 1, 'screens' => 2), $counts);
	}
}
