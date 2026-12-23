<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * My Office requests must only read when nothing has changed, and no request may make
 * MariaDB build a temporary table on disk (what made equipping stall for seconds).
 */
final class OfficeQuietRequestsTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('MariaDB choosology_test not available');
		}
		require_once CHOOSOLOGY_ROOT . '/lib/office-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/lib/office-admin-helpers.php';
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		choosology_office_ensure_schema($this->db);
		foreach (array('office_inventory', 'office_loadout', 'office_trinket_slots') as $t) {
			mysqli_query($this->db, "DELETE FROM `$t` WHERE uname = 'quiet'");
		}
	}

	/** @return array<string,int> */
	private function counters(): array
	{
		$out = array();
		$r = mysqli_query($this->db, "SHOW SESSION STATUS WHERE Variable_name IN ('Com_insert', 'Com_update', 'Com_delete', 'Com_alter_table', 'Created_tmp_disk_tables')");
		while ($row = mysqli_fetch_row($r)) {
			$out[(string) $row[0]] = (int) $row[1];
		}
		return $out;
	}

	public function testColumnHelperAgreesWithShowColumns(): void
	{
		foreach (array('users', 'advs', 'advscreens', 'ratings', 'office_catalog', 'clipboard_todos') as $t) {
			$want = array();
			$r = mysqli_query($this->db, "SHOW COLUMNS FROM `$t`");
			while ($row = mysqli_fetch_assoc($r)) {
				$want[] = (string) $row['Field'];
			}
			$this->assertSame($want, array_keys(choosology_db_columns($this->db, $t)), $t);
		}
		$this->assertNull(choosology_db_columns($this->db, 'no_such_table'));
		$this->assertNull(choosology_db_columns($this->db, 'users` WHERE 1; --'));
	}

	public function testARepeatRequestWritesNothing(): void
	{
		$first = choosology_office_state($this->db, 'quiet');
		$this->assertSame('desk__beige', $first['layers']['desk']['item_key'] ?? null);
		$this->assertCount(3, $first['pedestals']);

		$before = $this->counters();
		choosology_office_ensure_catalog_columns($this->db);
		choosology_office_seed_catalog($this->db);
		$again = choosology_office_state($this->db, 'quiet');
		$this->assertSame($before, $this->counters());
		$this->assertSame($first, $again);
	}

	public function testTheSeedStillRepairsBuiltInItemsButNotAdminOnes(): void
	{
		mysqli_query($this->db, "UPDATE office_catalog SET price = 999 WHERE item_key = 'desk__oak'");
		mysqli_query($this->db, "UPDATE office_catalog SET price = 998, admin_edited = 1 WHERE item_key = 'desk__metal'");
		mysqli_query($this->db, "DELETE FROM office_catalog WHERE item_key = 'corner__plant'");
		choosology_office_seed_catalog($this->db);
		$map = choosology_office_catalog_map($this->db);
		mysqli_query($this->db, "UPDATE office_catalog SET admin_edited = 0 WHERE item_key = 'desk__metal'");
		choosology_office_seed_catalog($this->db);
		$this->assertSame(70, $map['desk__oak']['price']);
		$this->assertSame(998, $map['desk__metal']['price']);
		$this->assertSame(20, $map['corner__plant']['price']);
		$this->assertSame(45, choosology_office_catalog_map($this->db)['desk__metal']['price']);
	}
}
