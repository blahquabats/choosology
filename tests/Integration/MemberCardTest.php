<?php
declare(strict_types=1);

require_once CHOOSOLOGY_ROOT . '/lib/member-card.php';

use PHPUnit\Framework\TestCase;

/** The card over a member's name, their profile, and visiting their office: members only, and by invitation. */
final class MemberCardTest extends TestCase
{
	private mysqli $db;
	/** @var array<string,string> */
	private array $cookie = array();

	protected function setUp(): void
	{
		ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		choosology_db_exec($this->db, 'DELETE FROM signin_failures');
		choosology_db_exec($this->db, "UPDATE users SET office_open = 0, about = '', color_theme = '' WHERE name IN ('testuser', 'adminuser')");
		$this->empty();
		$this->ask('/lite/login.php', 'testuser', 'logname=testuser&logpass=testpass');
	}

	protected function tearDown(): void
	{
		choosology_db_exec($this->db, "UPDATE users SET office_open = 0, about = '', color_theme = '' WHERE name IN ('testuser', 'adminuser')");
		$this->empty();
		ChoosologyTestDb::resetFixtures();
	}

	private function empty(): void
	{
		foreach (array('office_loadout', 'office_inventory', 'office_trinket_slots') as $table) {
			choosology_db_exec($this->db, "DELETE FROM $table WHERE uname = 'adminuser'");
		}
	}

	/** @return array{0:int,1:string,2:string} status, page, where it sent them */
	private function ask(string $path, string $who = '', ?string $form = null, string $type = 'application/x-www-form-urlencoded'): array
	{
		$ctx = stream_context_create(array('http' => array(
			'method' => $form === null ? 'GET' : 'POST', 'content' => (string) $form, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
			'header' => array('Content-Type: ' . $type, 'Cookie: ' . ($this->cookie[$who] ?? 'none=1')),
		)));
		$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, $ctx);
		$to = '';
		foreach ($http_response_header as $h) {
			if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]*)/i', $h, $m) && $who !== '') {
				$this->cookie[$who] = $m[1];
			}
			$to = preg_match('/^Location: (.*)/i', $h, $m) ? $m[1] : $to;
		}
		preg_match('/ (\d{3})/', $http_response_header[0], $m);
		return array((int) $m[1], $body, $to);
	}

	public function testSignedOutVisitorsGetNoLinkAndNoWayIn(): void
	{
		choosology_db_exec($this->db, "UPDATE users SET office_open = 1, about = 'Secret garden' WHERE name = 'adminuser'");
		$this->assertSame('{"ok":0}', $this->ask('/ajax/membercard.php?user=adminuser')[1]);
		foreach (array('/author.php', '/visit.php') as $page) {
			$html = $this->ask($page . '?user=adminuser')[1];
			$this->assertStringContainsString(th('common.not_signed_in'), $html, $page);
			$this->assertStringNotContainsString('adminuser', $html, $page);
			$this->assertStringNotContainsString('Secret', $html, $page);
		}
		foreach (array('author', 'visit') as $page) {
			[$code, , $to] = $this->ask("/lite/$page.php?user=adminuser");
			$this->assertSame(302, $code);
			$this->assertStringContainsString('login.php?next=' . $page . '.php', $to);
		}
	}

	public function testTheCardSaysWhoTheyAre(): void
	{
		choosology_db_exec($this->db, "UPDATE users SET about = ? WHERE name = 'adminuser'", array('<p>I like <b>maps</b> &amp; ' . str_repeat('long walks ', 20) . '</p>'));
		$card = choosology_member_card_html($this->db, 'testuser', 'AdminUser');
		foreach (array('data-follow-user="adminuser"', 'data-message-to="adminuser"', 'href="#/author/adminuser"', th('browse.badge.staff'), 'I like maps &amp; long') as $part) {
			$this->assertStringContainsString($part, (string) $card);
		}
		$this->assertStringContainsString('…</p>', (string) $card);
		$this->assertStringNotContainsString('<b>', (string) $card);
		$this->assertNull(choosology_member_card_html($this->db, 'testuser', 'testuser'), 'yourself');
		$this->assertNull(choosology_member_card_html($this->db, 'testuser', 'nobody at all'));
		$this->assertNull(choosology_member_card_html($this->db, '', 'adminuser'), 'signed out');
	}

	public function testAnOfficeIsClosedUntilItsOwnerOpensIt(): void
	{
		$this->assertNull(choosology_office_visit($this->db, 'adminuser', 'testuser'));
		$this->assertStringNotContainsString('#/office/', $this->ask('/author.php?user=adminuser', 'testuser')[1]);
		$closed = $this->ask('/visit.php?user=adminuser', 'testuser')[1];
		$this->assertStringContainsString(th('office.visit.shut'), $closed);
		$this->assertSame($closed, $this->ask('/visit.php?user=nobody', 'testuser')[1], 'does not say which names exist');
		$this->assertSame(404, $this->ask('/lite/visit.php?user=adminuser', 'testuser')[0]);

		$set = fn(int $open): array => (array) json_decode($this->ask('/ajax/office.php', 'testuser', json_encode(array('action' => 'set_open', 'open' => $open)), 'application/json')[1], true);
		$this->assertSame(array('ok' => 1, 'open' => true), $set(1));
		$this->assertIsArray(choosology_office_visit($this->db, 'testuser', 'adminuser'));
		$this->assertFalse(choosology_office_is_open($this->db, 'adminuser'), 'only your own');
		$this->assertSame(array('ok' => 1, 'open' => false), $set(0));
		$this->assertNull(choosology_office_visit($this->db, 'testuser', 'adminuser'));
	}

	public function testVisitingShowsTheRoomWithNothingToOpenAndGivesNothing(): void
	{
		choosology_db_exec($this->db, "UPDATE users SET office_open = 1 WHERE name = 'adminuser'");
		choosology_db_exec($this->db, "INSERT INTO office_trinket_slots (uname, pedestal_index, item_key) VALUES ('adminuser', 1, 'trinket__terminal_specimen')");
		$count = fn(): array => array_map(fn(string $t): int => (int) choosology_db_value($this->db, "SELECT COUNT(*) FROM $t WHERE uname = 'adminuser'"), array('office_loadout', 'office_inventory', 'office_trinket_slots'));
		$before = $count();
		$page = $this->ask('/visit.php?user=adminuser', 'testuser')[1];
		$lite = $this->ask('/lite/visit.php?user=adminuser', 'testuser')[1];
		$this->assertSame($before, $count());
		foreach (array($page, $lite) as $html) {
			$this->assertSame(12, substr_count($html, 'class="ms-room-layer '));
			$this->assertStringNotContainsString('src=""', $html, 'a room nobody has set up yet has its starters');
			$this->assertStringContainsString('Terminal Specimen', $html);
		}
		$this->assertSame(1, substr_count($page, '<a '), 'only the way back to the profile');
		foreach (array('<button', 'data-hotspot', 'data-office-panel', 'ms-room-balance', '#/mystuff') as $never) {
			$this->assertStringNotContainsString($never, $page);
		}
		$this->assertStringContainsString('href="#/office/adminuser"', $this->ask('/author.php?user=adminuser', 'testuser')[1]);
		$this->assertStringContainsString('visit.php?user=adminuser', $this->ask('/lite/author.php?user=adminuser', 'testuser')[1]);
	}

	public function testTheSwitchInThreePointOneNeedsItsToken(): void
	{
		$page = $this->ask('/lite/office.php', 'testuser')[1];
		$this->assertSame(1, preg_match('/lite-office-open.*?name="token" value="([^"]+)"/s', $page, $m));
		$this->ask('/lite/office.php', 'testuser', 'office_open_form=1&office_open=1&token=wrong');
		$this->assertFalse(choosology_office_is_open($this->db, 'testuser'));
		$this->ask('/lite/office.php', 'testuser', 'office_open_form=1&office_open=1&token=' . $m[1]);
		$this->assertTrue(choosology_office_is_open($this->db, 'testuser'));
		$this->ask('/lite/office.php', 'testuser', 'office_open_form=1&token=' . $m[1]);
		$this->assertFalse(choosology_office_is_open($this->db, 'testuser'));
	}

	/** Chosen in either version, kept on the account, and seen in both; saving something else leaves it alone. */
	public function testAColorThemeGoesWithTheMember(): void
	{
		$save = fn(string $json): array => json_decode($this->ask('/ajax/saveaccount.php', 'testuser', $json, 'application/json')[1], true);
		$this->assertStringNotContainsString('data-theme', $this->ask('/index.php?stay=1', 'testuser')[1]);
		$this->assertSame(1, $save('{"color_theme":"violet"}')['ok']);
		$this->assertSame(1, $save('{"date_format":"mdy"}')['ok']);
		foreach (array('/index.php?stay=1', '/lite/index.php') as $page) {
			$this->assertMatchesRegularExpression('/<body[^>]* data-theme="violet">/', $this->ask($page, 'testuser')[1], $page);
			$this->assertStringNotContainsString('data-theme', $this->ask($page)[1], "$page, a visitor");
		}
		$page = $this->ask('/lite/account.php', 'testuser')[1];
		$this->assertStringContainsString('name="color_theme" value="violet" checked', $page);
		$this->assertSame(1, preg_match('/name="token" value="([^"]+)"/', $page, $m));
		$this->ask('/lite/account.php', 'testuser', 'op=save&color_theme=&token=' . $m[1]);
		$this->assertSame('', choosology_db_value($this->db, "SELECT color_theme FROM users WHERE name = 'testuser'"));
	}
}
