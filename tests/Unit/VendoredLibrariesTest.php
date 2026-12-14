<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * jQuery UI, jQuery Cycle, Konva, MiniColors and TinyMCE are served from
 * scripts/vendor/, never from a CDN, and every vendored path a page references exists.
 */
final class VendoredLibrariesTest extends TestCase
{
	private const PAGES = array('index.php', 'view.php');

	public function testPagesDoNotLoadTheseLibrariesFromACdn(): void
	{
		foreach (self::PAGES as $page) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page);
			foreach (array('jquery-ui', 'jquery.cycle', 'konva', 'minicolors') as $lib) {
				$this->assertSame(0, preg_match('#https?://[^"\'\s]*' . preg_quote($lib, '#') . '#i', $src), "$page loads $lib from a CDN");
			}
		}
	}

	public function testReferencedVendorFilesExist(): void
	{
		$seen = 0;
		foreach (self::PAGES as $page) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page);
			preg_match_all('#(?:src|href)=["\'](scripts/vendor/[^"\'?]+)#', $src, $m);
			foreach ($m[1] as $path) {
				$seen++;
				$this->assertFileExists(CHOOSOLOGY_ROOT . '/' . $path);
			}
		}
		$this->assertSame(7, $seen);
	}

	public function testThemeImagesReferencedByTheJqueryUiCssExist(): void
	{
		$dir = CHOOSOLOGY_ROOT . '/scripts/vendor/jquery-ui-1.10.4/themes/base';
		preg_match_all('#url\("?(images/[^")]+)#', (string) file_get_contents($dir . '/jquery-ui.min.css'), $m);
		$this->assertNotEmpty($m[1]);
		foreach (array_unique($m[1]) as $img) {
			$this->assertFileExists($dir . '/' . $img);
		}
	}

	private const TINYMCE = '/scripts/vendor/tinymce-7.6.1';
	private const TINYMCE_USERS = array('index.php', 'vised/vised.js', 'vised/screeneditor.php', 'mystuff/account.php');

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
		foreach (array('vised/screeneditor.php', 'mystuff/account.php') as $file) {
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
