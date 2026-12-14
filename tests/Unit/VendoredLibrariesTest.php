<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * jQuery UI, jQuery Cycle, Konva and MiniColors are served from scripts/vendor/,
 * never from a CDN, and every vendored path a page references exists.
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
}
