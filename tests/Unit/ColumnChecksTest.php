<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** The database's structure is changed in one place, and requests never look it up in slow ways (AGENTS.md, Database). */
final class ColumnChecksTest extends TestCase
{
	/** The upgrade step itself, and a CLI tool. */
	private const EXCEPTIONS = array('lib/schema-upgrade.php', 'lib/charset-helpers.php');

	public function testOnlyTheUpgradeStepChangesOrInspectsTheStructure(): void
	{
		$files = array_merge(
			glob(CHOOSOLOGY_ROOT . '/*.php'),
			glob(CHOOSOLOGY_ROOT . '/{lib,ajax,lite,mystuff,vised}/*.php', GLOB_BRACE)
		);
		$this->assertGreaterThan(100, count($files));
		$found = array();
		foreach ($files as $f) {
			$rel = str_replace('\\', '/', substr($f, strlen(CHOOSOLOGY_ROOT) + 1));
			if (!in_array($rel, self::EXCEPTIONS, true) && preg_match('/["\'\s]SHOW (FULL )?COLUMNS FROM|information_schema\.|CREATE TABLE|ALTER TABLE|_ensure_schema\(/i', (string) file_get_contents($f))) {
				$found[] = $rel;
			}
		}
		$this->assertSame(array(), $found);
		$connect = (string) file_get_contents(CHOOSOLOGY_ROOT . '/connect.php');
		$this->assertStringContainsString('choosology_schema_check($db);', $connect);
	}

	/** Code that is live while the upgrade runs inserts rows without the new columns. */
	public function testAddedColumnsHaveDefaults(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/schema-upgrade.php';
		$base = (string) file_get_contents(CHOOSOLOGY_ROOT . '/choosology-schema.sql');
		foreach (choosology_schema_tables() as $table => $definition) {
			$lines = choosology_schema_lines($definition);
			if (strpos($base, "CREATE TABLE `$table`") === false) {
				$this->assertArrayHasKey('PRIMARY', $lines['keys'], $table);
				continue;
			}
			foreach ($lines['columns'] as $name => $line) {
				$this->assertMatchesRegularExpression('/ (DEFAULT |NULL$)/', $line, "$table.$name");
			}
		}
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
