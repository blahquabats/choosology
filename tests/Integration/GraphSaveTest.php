<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/graph-save.php';

/** What the graph editor sends is saved as sent, whole or not at all, and only for the owner. */
final class GraphSaveTest extends TestCase
{
	private mysqli $db;
	private int $adv;

	protected function setUp(): void
	{
		$this->db = ChoosologyTestDb::mysqli();
		choosology_db_exec($this->db, 'DELETE FROM advs');
		choosology_db_exec($this->db, 'DELETE FROM advscreens');
		$this->adv = $this->adv('testuser');
	}

	protected function tearDown(): void
	{
		choosology_db_exec($this->db, 'DELETE FROM advs');
		choosology_db_exec($this->db, 'DELETE FROM advscreens');
	}

	private function adv(string $user): int
	{
		choosology_db_exec($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount) VALUES (?, NOW(), 'T', '0', '2020-01-01', 'none', '', 0)", array($user));
		return choosology_db_insert_id();
	}

	private function screen(int $adv, string $user = 'testuser', string $text = 'one two'): int
	{
		choosology_db_exec($this->db, 'INSERT INTO advscreens (user, name, text, advused, xpos, ypos) VALUES (?, ?, ?, ?, 10, 20)', array($user, 's', $text, (string) $adv));
		return choosology_db_insert_id();
	}

	/** @return array<string,mixed> */
	private function row(int $id): array
	{
		return (array) choosology_db_one($this->db, 'SELECT * FROM advscreens WHERE id = ?', array($id));
	}

	private static function box(array $connections = array(), array $more = array()): array
	{
		return $more + array('connections' => $connections, 'title' => 's', 'x' => 10, 'y' => 20);
	}

	private function save(array $boxes, ?int $adv = null, string $user = 'testuser'): array
	{
		/* As it arrives from the browser. */
		return choosology_graph_save($this->db, $adv ?? $this->adv, $user, json_decode((string) json_encode($boxes), true));
	}

	public function testChoiceWordsKeepQuotesApostrophesAndBackslashes(): void
	{
		$a = $this->screen($this->adv);
		$b = $this->screen($this->adv);
		$say = "Say \"it's fine\" \\ leave";
		$this->assertSame(1, $this->save(array("box_$a" => self::box(array('1' => "$say|Q-D-|$b", '2' => "a < b & c|Q-D-|$b", '3' => "<b>Go</b><script>x()</script>|Q-D-|$b"))))['ok']);
		$row = $this->row($a);
		$this->assertSame("$say|Q-D-|$b", $row['choice1']);
		$this->assertSame("a &#60; b &amp; c|Q-D-|$b", $row['choice2']);
		$this->assertSame("<b>Go</b>|Q-D-|$b", $row['choice3']);
		$this->assertSame('', $row['choice4']);
	}

	public function testPositionsAreOnlyEverNumbers(): void
	{
		$a = $this->screen($this->adv);
		$this->assertSame(1, $this->save(array("box_$a" => self::box(array(), array('x' => "5', name = (select count(*) from users), ypos='1", 'y' => 33.6))))['ok']);
		$row = $this->row($a);
		$this->assertSame(array('s', 10, 34), array($row['name'], (int) $row['xpos'], (int) $row['ypos']), 'not a number: the card stays where it was');
	}

	public function testAGraphOfThreeHundredScreensIsSavedWhole(): void
	{
		$ids = array();
		for ($i = 0; $i < 300; $i++) {
			$ids[] = $this->screen($this->adv);
		}
		$boxes = array();
		foreach ($ids as $i => $id) {
			$boxes["box_$id"] = self::box(array('1' => 'on|Q-D-|' . $ids[($i + 1) % 300], '2' => 'back|Q-D-|' . $ids[0]), array('x' => $i, 'y' => 2 * $i));
		}
		$this->assertSame(300, $this->save($boxes)['saved']);
		$last = $this->row($ids[299]);
		$this->assertSame(array('on|Q-D-|' . $ids[0], 299, 598), array($last['choice1'], (int) $last['xpos'], (int) $last['ypos']));

		$boxes['box_' . $ids[7]]['x'] = 9999;
		$this->assertSame(1, $this->save($boxes)['saved'], 'moving one card writes one card');
		$this->assertSame(0, $this->save($boxes)['saved']);
	}

	public function testANewScreenGetsItsIdInTheChoiceThatLeadsToIt(): void
	{
		$a = $this->screen($this->adv);
		$b = $this->screen($this->adv);
		$r = $this->save(array(
			"box_$a" => self::box(array('1' => "take _box_$a home|Q-D-|$b", '2' => "Open the \"door\"|Q-D-|_box_$a")),
			"new1_box_$a" => self::box(array(), array('title' => 'Open the "door" ' . str_repeat('x', 80), 'x' => 50, 'y' => 60)),
		));
		$this->assertSame(array(1, 1), array($r['ok'], $r['added']));
		$row = $this->row($a);
		$this->assertSame("take _box_$a home|Q-D-|$b", $row['choice1'], 'only the target is replaced');
		$this->assertSame(1, preg_match('/^Open the "door"\|Q-D-\|(\d+)$/', $row['choice2'], $m));
		$new = $this->row((int) $m[1]);
		$this->assertSame(array('testuser', (string) $this->adv, 50, 60, 60), array($new['user'], (string) $new['advused'], (int) $new['xpos'], (int) $new['ypos'], mb_strlen($new['name'])));

		$this->save(array("new0_box_$b" => self::box(array(), array('title' => '  '))));
		$this->assertSame(choosology_i18n_message('editor.graph.new_screen_default', 'en'), choosology_db_value($this->db, 'SELECT name FROM advscreens ORDER BY id DESC LIMIT 1'));
	}

	public function testDeletingAndUndoingAScreen(): void
	{
		$a = $this->screen($this->adv);
		$this->save(array("box_$a" => self::box(array(), array('deleted' => 1))));
		$this->assertSame(1, (int) $this->row($a)['deleted']);
		$this->save(array("box_$a" => self::box()));
		$this->assertSame(0, (int) $this->row($a)['deleted']);
	}

	public function testOnlyTheOwnersScreensInThisExperimentCanChange(): void
	{
		$other = $this->adv('adminuser');
		$theirs = $this->screen($other, 'adminuser');
		$mine = $this->screen($this->adv);
		$elsewhere = $this->screen($this->adv('testuser'));
		$box = self::box(array('1' => "x|Q-D-|$theirs"), array('x' => 77));

		$r = $this->save(array("box_$theirs" => $box), $other);
		$this->assertSame(array(0, 403), array($r['ok'], $r['status']));
		$this->assertSame(1, $this->save(array("box_$theirs" => $box, "box_$elsewhere" => $box, "box_$mine" => $box))['saved']);
		$this->assertSame(array(10, 10, 77), array((int) $this->row($theirs)['xpos'], (int) $this->row($elsewhere)['xpos'], (int) $this->row($mine)['xpos']));
		$this->assertSame('', $this->row($mine)['choice1'], "a choice can't lead into someone else's experiment");
	}

	public function testSavingCountsWordsAndStampsTheExperiment(): void
	{
		$a = $this->screen($this->adv);
		$b = $this->screen($this->adv);
		$this->save(array("box_$a" => self::box(array('1' => "go on|Q-D-|$b"))));
		$adv = choosology_db_one($this->db, 'SELECT totalwordcount, edited FROM advs WHERE id = ?', array($this->adv));
		$this->assertSame(6, (int) $adv['totalwordcount']);
		$this->assertNotSame('2020', substr((string) $adv['edited'], 0, 4));
	}
}
