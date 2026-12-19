<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * choosology-schema.sql stays plain UTF-8 (grep/diff can read it), and
 * advscreens columns have defaults so partial inserts work in strict mode.
 */
final class SchemaFileTest extends TestCase
{
	private function schema(): string
	{
		return (string) file_get_contents(CHOOSOLOGY_ROOT . '/choosology-schema.sql');
	}

	public function testSchemaIsPlainUtf8(): void
	{
		$s = $this->schema();
		$this->assertStringNotContainsString("\0", $s, 'UTF-16 (a PowerShell redirect writes it); use mysqldump --result-file');
		$this->assertStringStartsNotWith("\xEF\xBB\xBF", $s, 'no byte-order mark');
		$this->assertTrue(mb_check_encoding($s, 'UTF-8'));
		$this->assertStringContainsString('CREATE TABLE `advscreens`', $s);
	}

	public function testSetupScriptsImportWithoutIconv(): void
	{
		foreach (array('scripts/claude-session-start.sh', 'tests/bin/prepare-test-db.sh') as $f) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $f);
			$this->assertStringNotContainsString('UTF-16', $src, $f);
			$this->assertStringContainsString('choosology-schema.sql', $src, $f);
			$this->assertStringNotContainsString('unicode_ci', $src, $f);
		}
	}

	public function testAdvscreensColumnsHaveDefaults(): void
	{
		$s = $this->schema();
		$start = strpos($s, 'CREATE TABLE `advscreens`');
		$table = substr($s, (int) $start, (int) strpos($s, ';', (int) $start) - (int) $start);
		$setup = (string) file_get_contents(CHOOSOLOGY_ROOT . '/sql/screen_defaults_setup.sql');
		$ensure = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/screen-schema.php');
		foreach (choosology_screen_column_defaults() as $col => $default) {
			$this->assertMatchesRegularExpression('/`' . $col . '` [^,]*NOT NULL DEFAULT \'?' . preg_quote($default, '/') . '\'?,/', $table, "schema: $col");
			$this->assertStringContainsString("`$col`", $setup, "setup SQL: $col");
			$this->assertStringContainsString("`$col`", $ensure, "ensure: $col");
		}
		$this->assertMatchesRegularExpression('/`user` varchar\(45\) NOT NULL,/', $table, 'owner stays required');
		$this->assertMatchesRegularExpression('/`advused` varchar\(255\) NOT NULL,/', $table, 'story stays required');
	}

	public function testGraphEditorAddScreenFillsColumns(): void
	{
		$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/vised/saveadv.php');
		$this->assertStringContainsString('choosology_screen_defaults_ensure_schema($db)', $src);
		foreach (array('screenbgcolor', 'screenboxcolor', 'screenbordercolor', 'created', 'wordcount') as $col) {
			$this->assertStringContainsString('"' . $col . '"', $src, $col);
		}
		$this->assertDoesNotMatchRegularExpression('/echo\s+\$q/', $src, 'no SQL echoed back');
		$this->assertStringNotContainsString("count(\$v['connections'])", $src, 'a new card has no connections (PHP 8 fatal)');
	}

	public function testLeftoversStayGone(): void
	{
		foreach (array('scripts/choosology.js', 'scripts/view.js', 'scripts/routes.js', 'tests/Support/ChoosologyWorkflows.php') as $f) {
			$this->assertStringNotContainsString('project_lazarus', (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $f), $f);
		}
		$this->assertStringNotContainsString('$_POST = $_GET', (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/screenajax.php'));
		$this->assertStringNotContainsString('$_POST=$_GET', (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/screenajax.php'));
		$this->assertStringContainsString('/lite/mockups/ export-ignore', (string) file_get_contents(CHOOSOLOGY_ROOT . '/.gitattributes'));
	}
}
