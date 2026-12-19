<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** lib/charset-helpers.php: telling real latin1 text from double-encoded UTF-8. */
final class CharsetHelpersTest extends TestCase
{
	protected function setUp(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/charset-helpers.php';
	}

	public function testClassifiesStoredBytes(): void
	{
		$this->assertSame('ascii', choosology_charset_classify_bytes('plain text'));
		/* "Café" stored as real latin1: é is the single byte E9. */
		$this->assertSame('latin1', choosology_charset_classify_bytes("Caf\xE9 cr\xE8me"));
		/* "Naïve — 🙂" stored as its UTF-8 bytes. */
		$this->assertSame('utf8', choosology_charset_classify_bytes('Naïve — 🙂'));
		$this->assertSame('latin1', choosology_charset_classify_bytes("\xA0"));
	}

	public function testTextTypes(): void
	{
		foreach (array('varchar', 'TEXT', 'mediumtext', 'char', 'enum') as $t) {
			$this->assertTrue(choosology_charset_is_text_type($t), $t);
		}
		foreach (array('int', 'datetime', 'blob', 'varbinary') as $t) {
			$this->assertFalse(choosology_charset_is_text_type($t), $t);
		}
	}

	public function testAlterSqlUsesTheSharedCollationAndFixesOldRowFormats(): void
	{
		$base = array('table' => 'advs', 'engine' => 'InnoDB', 'row_format' => 'Dynamic');
		$this->assertSame('ALTER TABLE `advs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci', choosology_charset_alter_sql($base));
		$this->assertStringEndsWith(', ROW_FORMAT=DYNAMIC', choosology_charset_alter_sql(array('row_format' => 'Compact') + $base));
		$this->assertStringNotContainsString('ROW_FORMAT', choosology_charset_alter_sql(array('table' => 'paths', 'engine' => 'MyISAM', 'row_format' => 'Fixed')));
	}

	public function testAppTablesAllNameTheSharedCollation(): void
	{
		foreach (array_merge(glob(CHOOSOLOGY_ROOT . '/lib/*.php'), glob(CHOOSOLOGY_ROOT . '/sql/*.sql')) as $file) {
			$src = (string) file_get_contents($file);
			if (preg_match_all('/CHARSET=utf8mb4\b(?! COLLATE=utf8mb4_general_ci)/', $src) > 0) {
				$this->fail(basename($file) . ' creates a utf8mb4 table without COLLATE=' . CHOOSOLOGY_DB_COLLATION);
			}
		}
		$schema = (string) iconv('UTF-16LE', 'UTF-8', substr((string) file_get_contents(CHOOSOLOGY_ROOT . '/choosology-schema.sql'), 2));
		$this->assertStringNotContainsString('CHARSET=latin1', $schema);
		$this->assertStringNotContainsString('CHARSET=utf8mb3', $schema);
		$this->addToAssertionCount(1);
	}
}
