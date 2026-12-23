<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/shelf-helpers.php';

final class ShelfTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		$this->db = ChoosologyTestDb::mysqli();
		choosology_shelf_ensure_schema($this->db);
		choosology_db_exec($this->db, 'DELETE FROM advs');
		choosology_db_exec($this->db, 'DELETE FROM advscreens');
	}

	protected function tearDown(): void
	{
		choosology_db_exec($this->db, 'DELETE FROM advs');
		choosology_db_exec($this->db, 'DELETE FROM advscreens');
		choosology_db_exec($this->db, "UPDATE users SET shelf_sort = 'edited'");
	}

	private function adv(string $user, string $title, string $text, int $daysAgo = 0): int
	{
		$this->assertSame(1, choosology_db_exec($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount) VALUES (?, NOW(), ?, '0', DATE_SUB(NOW(), INTERVAL ? DAY), 'none', '', 7)", array($user, $title, $daysAgo)));
		$id = choosology_db_insert_id();
		choosology_db_exec($this->db, 'INSERT INTO advscreens (user, name, text, advused) VALUES (?, ?, ?, ?)', array($user, 's', $text, (string) $id));
		return $id;
	}

	/** @return array<string,mixed> */
	private function binder(int $id): array
	{
		foreach (choosology_shelf_for($this->db, 'testuser')['binders'] as $b) {
			if ($b['id'] === $id) {
				return $b;
			}
		}
		$this->fail('no binder');
	}

	public function testWordCountIsSavedWithTheExperimentAndOnlyReadByTheShelf(): void
	{
		$id = $this->adv('testuser', 'A', '<p>one two three</p>');
		$this->assertSame(3, $this->binder($id)['words'], 'an old count is replaced once');
		choosology_db_exec($this->db, "UPDATE advscreens SET text = 'one two three four five', choice1 = 'go on|Q-D-|1' WHERE advused = ?", array((string) $id));
		$this->assertSame(3, $this->binder($id)['words'], 'opening the shelf does not count again');
		choosology_adv_touch_edited($this->db, $id, 'testuser');
		$this->assertSame(7, $this->binder($id)['words'], 'saving does');
	}

	public function testABinderColourCanBePickedAndTakenBack(): void
	{
		$id = $this->adv('testuser', 'A', 'x');
		$other = $this->adv('adminuser2', 'Other', 'x');
		$own = $this->binder($id)['spine'];
		$this->assertSame('#aa3300', choosology_shelf_save_color($this->db, 'testuser', $id, '#AA3300')['spine']);
		$this->assertSame('#aa3300', $this->binder($id)['spine']);
		$this->assertNull(choosology_shelf_save_color($this->db, 'testuser', $id, 'red;}'));
		$this->assertNull(choosology_shelf_save_color($this->db, 'testuser', $other, '#aa3300'));
		$this->assertNull(choosology_db_value($this->db, 'SELECT shelf_color FROM advs WHERE id = ?', array($other)));
		$this->assertSame($own, choosology_shelf_save_color($this->db, 'testuser', $id, '')['spine']);
		$this->assertSame('', $this->binder($id)['picked']);
	}

	public function testArrangementIsKeptAndOnlyTouchesTheMembersOwn(): void
	{
		$a = $this->adv('testuser', 'Alpha', 'x', 2);
		$b = $this->adv('testuser', 'Beta', 'x', 1);
		$other = $this->adv('adminuser2', 'Other', 'x');
		$ids = function (): array { return array_column(choosology_shelf_for($this->db, 'testuser')['binders'], 'id'); };
		$this->assertSame(array($b, $a), $ids(), 'last edited first');
		$this->assertTrue(choosology_shelf_save($this->db, 'testuser', 'hand', array($a, $other, $b, 'x')));
		$this->assertSame(array($a, $b), $ids());
		$this->assertNull(choosology_db_value($this->db, 'SELECT shelf_pos FROM advs WHERE id = ?', array($other)));
		$new = $this->adv('testuser', 'New', 'x', 9);
		$this->assertSame(array($new, $a, $b), $ids(), 'a new binder is put in front');
		$this->assertTrue(choosology_shelf_save($this->db, 'testuser', 'title'));
		$this->assertSame(array($a, $b, $new), $ids());
		$this->assertTrue(choosology_shelf_for($this->db, 'testuser')['by_hand'], 'the hand-made order is kept');
		$this->assertFalse(choosology_shelf_save($this->db, 'testuser', 'shelf_pos'));
	}
}
