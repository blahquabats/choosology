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

	/** Where a doll sits on an uploaded computer is measured when it's saved, never when an office opens. */
	public function testAnUploadedComputersSeatIsKeptNotMeasuredAgain(): void
	{
		$region = choosology_office_slot_regions()['computer'];
		$im = imagecreatetruecolor($region[2], $region[3]);
		imagealphablending($im, false);
		imagesavealpha($im, true);
		imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
		imagefilledrectangle($im, 10, 7, 20, $region[3] - 1, imagecolorallocatealpha($im, 90, 90, 90, 0));
		ob_start();
		imagepng($im);
		$saved = choosology_office_admin_save($this->db, array('slot' => 'computer', 'label' => 'Seat Test', 'blurb' => '', 'price' => 1, 'active' => 1), (string) ob_get_clean());
		$this->assertTrue($saved['ok'], $saved['error'] ?? '');
		$key = $saved['item_key'];
		$seat = array($region[0] + 15 - CHOOSOLOGY_OFFICE_PERCH[0], $region[1] + 7 - CHOOSOLOGY_OFFICE_PERCH[1]);
		$row = choosology_db_one($this->db, 'SELECT asset_path FROM office_catalog WHERE item_key = ?', array($key));
		$file = choosology_office_asset_file((string) $row['asset_path']);
		$now = fn(): array => choosology_office_perch(choosology_office_catalog_map($this->db)[$key]);
		try {
			$this->assertSame($seat, $now());
			/* One from before the seat was kept is measured once, by the database upgrade. */
			choosology_db_exec($this->db, 'UPDATE office_catalog SET perch_x = NULL, perch_y = NULL WHERE item_key = ?', array($key));
			choosology_office_store_perches($this->db);
			$this->assertSame($seat, $now());
			/* A change of words keeps it; and with the picture gone, it can't have been looked at. */
			unlink($file);
			$this->assertTrue(choosology_office_admin_save($this->db, array('item_key' => $key, 'slot' => 'computer', 'label' => 'Renamed', 'blurb' => '', 'price' => 1, 'active' => 1), '')['ok']);
			$this->assertSame($seat, $now());
		} finally {
			choosology_db_exec($this->db, 'DELETE FROM office_catalog WHERE item_key = ?', array($key));
			array_map('unlink', glob(preg_replace('/\.png$/', '', $file) . '*') ?: array());
		}
	}

	public function testARepeatRequestWritesNothing(): void
	{
		$first = choosology_office_state($this->db, 'quiet');
		$this->assertSame('desk__beige', $first['layers']['desk']['item_key'] ?? null);
		$this->assertCount(3, $first['pedestals']);

		$before = $this->counters();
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
