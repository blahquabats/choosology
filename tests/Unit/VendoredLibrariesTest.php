<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * jQuery, jQuery Migrate, jQuery Cycle, Sammy, jquery-dateFormat, Konva, MiniColors and TinyMCE are served from
 * scripts/vendor/, never from a CDN, and every vendored path a page references exists.
 */
final class VendoredLibrariesTest extends TestCase
{
	private const PAGES = array('index.php', 'view.php');

	public function testPagesDoNotLoadTheseLibrariesFromACdn(): void
	{
		foreach (self::PAGES as $page) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page);
			foreach (array('jquery', 'jquery-migrate', 'jquery.cycle', 'sammy', 'konva', 'minicolors') as $lib) {
				$this->assertSame(0, preg_match('#https?://[^"\'\s]*' . preg_quote($lib, '#') . '#i', $src), "$page loads $lib from a CDN");
			}
		}
	}

	public function testReferencedVendorFilesExist(): void
	{
		$seen = array();
		foreach (self::PAGES as $page) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page);
			preg_match_all('#["\'](scripts/vendor/[^"\'?]+\.(?:js|css))#', $src, $m);
			foreach ($m[1] as $path) {
				$seen[$path] = true;
				$this->assertFileExists(CHOOSOLOGY_ROOT . '/' . $path);
			}
		}
		$this->assertSame(8, count($seen));
	}

	public function testJqueryLoadsOnceAndBeforeItsPlugins(): void
	{
		$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/index.php');
		$this->assertSame(1, substr_count($src, 'jquery.min.js"'), 'index.php loads jQuery exactly once');
		$order = array('jquery-3.8.0/jquery.min.js', 'jquery-migrate-3.6.0/jquery-migrate.min.js', 'sammy-0.7.5/sammy.min.js');
		$last = -1;
		foreach ($order as $path) {
			$pos = strpos($src, $path);
			$this->assertNotFalse($pos, $path);
			$this->assertGreaterThan($last, $pos, "$path loads in order");
			$last = $pos;
		}
		foreach (array('scripts/jquery.js', 'scripts/sammy.js', 'scripts/jquery-dateFormat.js') as $old) {
			$this->assertFileDoesNotExist(CHOOSOLOGY_ROOT . '/' . $old);
		}
	}

	/** jQuery UI was retired: windows move with scripts/effects.js, and jQuery's own hide/show/slide/fade do the rest. */
	public function testJqueryUiStaysGone(): void
	{
		$this->assertSame(array(), glob(CHOOSOLOGY_ROOT . '/scripts/vendor/jquery-ui*'));
		foreach (array_merge(glob(CHOOSOLOGY_ROOT . '/{*,mystuff/*,vised/*,lite/*}.php', GLOB_BRACE), glob(CHOOSOLOGY_ROOT . '/{scripts,vised,lite}/*.js', GLOB_BRACE)) as $f) {
			$src = (string) file_get_contents($f);
			$this->assertDoesNotMatchRegularExpression('/\.(tabs|effect|dialog|sortable|draggable|resizable|datepicker|autocomplete)\(|\.(hide|show|toggle)\(\s*(\{|["\'](blind|slide|fade|clip|drop)["\'])|jquery-ui|\bui-(tabs|state|widget)/', $src, basename($f));
		}
	}

	private const TINYMCE = '/scripts/vendor/tinymce-7.6.1';
	private const TINYMCE_USERS = array('index.php', 'vised/vised.js', 'vised/screeneditor.php', 'scripts/screen-editor.js', 'mystuff/account.php');

	public function testTinyMceIsNotLoadedFromACdn(): void
	{
		foreach (self::TINYMCE_USERS as $file) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $file);
			$this->assertSame(0, preg_match('#https?://[^"\'\s]*tinymce#i', $src), "$file loads TinyMCE from a CDN");
		}
		$this->assertStringContainsString("choosologyUrl('scripts/vendor/tinymce-7.6.1')", (string) file_get_contents(CHOOSOLOGY_ROOT . '/index.php'));
	}

	public function testSlimTinyMceHasTheCoreFilesItLoads(): void
	{
		foreach (array(
			'tinymce.min.js', 'themes/silver/theme.min.js', 'models/dom/model.min.js', 'icons/default/icons.min.js',
			'skins/ui/oxide/skin.min.css', 'skins/ui/oxide/content.min.css', 'skins/ui/oxide/content.inline.min.css',
			'skins/content/default/content.min.css', 'license.md',
		) as $rel) {
			$this->assertFileExists(CHOOSOLOGY_ROOT . self::TINYMCE . '/' . $rel);
		}
	}

	public function testEveryConfiguredTinyMcePluginIsVendored(): void
	{
		$plugins = array();
		foreach (array('scripts/screen-editor.js', 'mystuff/account.php') as $file) {
			preg_match_all('#plugins:\s*"([^"]+)"#', (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $file), $m);
			foreach ($m[1] as $list) {
				foreach (preg_split('/[\s,]+/', trim($list)) as $name) {
					$plugins[$name] = true;
				}
			}
		}
		$this->assertSame(array('autoresize', 'code', 'image', 'link', 'lists', 'table', 'wordcount'), (function (array $a) { ksort($a); return array_keys($a); })($plugins));
		foreach (array_keys($plugins) as $name) {
			$this->assertFileExists(CHOOSOLOGY_ROOT . self::TINYMCE . '/plugins/' . $name . '/plugin.min.js', "TinyMCE plugin '$name' is configured but not vendored");
		}
	}
}
