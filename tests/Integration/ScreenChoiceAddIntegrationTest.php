<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ScreenChoiceAddIntegrationTest extends TestCase
{
	private int $advid = 0;
	private int $sid = 0;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$db = ChoosologyTestDb::mysqli();
		mysqli_query($db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount) VALUES ('testuser', NOW(), 'Choice Fixture', '0', NOW(), 'none', '', 0)");
		$this->advid = (int) mysqli_insert_id($db);
		mysqli_query($db, "INSERT INTO advscreens (user, name, advused, xpos, ypos) VALUES ('testuser', 'Start', '{$this->advid}', 80, 80)");
		$this->sid = (int) mysqli_insert_id($db);
	}

	public function testAddsAScreenAndAChoiceToIt(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$r = choosology_add_choice_screen($db, 'testuser', $this->sid, 'Open the door', '', 400, 120);
		$this->assertTrue($r['ok']);
		$this->assertSame(1, $r['slot']);
		$new = choosology_db_one($db, 'SELECT * FROM advscreens WHERE id = ?', array($r['screen_id']));
		$this->assertSame('Open the door', $new['name']);
		$this->assertSame((string) $this->advid, (string) $new['advused']);
		$this->assertSame(array(400, 120), array((int) $new['xpos'], (int) $new['ypos']));
		$this->assertSame('1', (string) $new['use_defaults']);
		$parent = choosology_db_one($db, 'SELECT choice1, choice2 FROM advscreens WHERE id = ?', array($this->sid));
		$this->assertSame('Open the door|Q-D-|' . $r['screen_id'], $parent['choice1']);
		$second = choosology_add_choice_screen($db, 'testuser', $this->sid, 'Leave', 'Outside');
		$this->assertSame(2, $second['slot']);
	}

	public function testRefusesOtherAuthorsAndFullScreens(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertFalse(choosology_add_choice_screen($db, 'adminuser', $this->sid, 'Sneak', '')['ok']);
		for ($c = 1; $c <= 8; $c++) {
			mysqli_query($db, "UPDATE advscreens SET choice$c = 'x|Q-D-|1' WHERE id = {$this->sid}");
		}
		$before = (int) choosology_db_value($db, 'SELECT COUNT(*) FROM advscreens WHERE advused = ?', array((string) $this->advid));
		$full = choosology_add_choice_screen($db, 'testuser', $this->sid, 'Ninth', '');
		$this->assertFalse($full['ok']);
		$this->assertSame($before, (int) choosology_db_value($db, 'SELECT COUNT(*) FROM advscreens WHERE advused = ?', array((string) $this->advid)), 'no orphan screen left behind');
	}
}
