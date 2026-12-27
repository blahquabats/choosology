<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SiteIconsTest extends TestCase
{
	public function testEveryPageNamesIconsThatExist(): void
	{
		require_once CHOOSOLOGY_ROOT . '/paths-config.php';
		preg_match_all('/href="[^"]*?((?:images\/)?[\w-]+\.(?:ico|png))\?v=(\w+)"/', choosology_icon_links(), $m);
		$this->assertSame(array('favicon.ico', 'images/apple-touch-icon.png'), $m[1]);
		foreach ($m[1] as $file) {
			$this->assertGreaterThan(100, filesize(CHOOSOLOGY_ROOT . '/' . $file), $file);
		}
		foreach (array('index.php', 'resetpass.php', 'storyreview.php', 'lite/_bootstrap.php') as $page) {
			$this->assertStringContainsString('choosology_icon_links()', (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page), $page);
		}
		$this->assertSame(array(16, 16), array_slice(getimagesize(CHOOSOLOGY_ROOT . '/images/choosology31.gif'), 0, 2));
	}
}
