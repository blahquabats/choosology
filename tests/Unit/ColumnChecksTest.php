<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** "Is this column there yet?" checks go through choosology_db_columns(), not SHOW COLUMNS (AGENTS.md, Database). */
final class ColumnChecksTest extends TestCase
{
	/** These need a column's type or default, and run only on a password change or when adding a screen; charset is a CLI tool. */
	private const EXCEPTIONS = array('lib/password-helpers.php', 'lib/screen-schema.php', 'lib/charset-helpers.php');

	public function testNoShowColumnsInRequestCode(): void
	{
		$files = array_merge(
			glob(CHOOSOLOGY_ROOT . '/*.php'),
			glob(CHOOSOLOGY_ROOT . '/{lib,ajax,lite,mystuff,vised}/*.php', GLOB_BRACE)
		);
		$this->assertGreaterThan(100, count($files));
		$found = array();
		foreach ($files as $f) {
			$rel = str_replace('\\', '/', substr($f, strlen(CHOOSOLOGY_ROOT) + 1));
			if (!in_array($rel, self::EXCEPTIONS, true) && preg_match('/["\'\s]SHOW (FULL )?COLUMNS FROM|information_schema\./i', (string) file_get_contents($f))) {
				$found[] = $rel;
			}
		}
		$this->assertSame(array(), $found);
	}

	public function testSeedRowsAreWrittenOnlyWhenTheyDiffer(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/office-helpers.php';
		foreach (choosology_office_catalog_defs() as $def) {
			$stored = array_map('strval', $def) + array('admin_edited' => '0');
			$this->assertTrue(choosology_office_seed_row_current($def, $stored), $def['item_key']);
			$this->assertFalse(choosology_office_seed_row_current($def, array('price' => '12345') + $stored));
			$this->assertTrue(choosology_office_seed_row_current($def, array('price' => '12345', 'admin_edited' => '1') + $stored));
		}
		$this->assertFalse(choosology_office_seed_row_current($def, null));
	}
}
