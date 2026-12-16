<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/office-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';

/**
 * My Office art (tools/office-art.py): every catalog item has its picture, room layers share
 * one 320x200 grid, and the page stacks them with the always-present fixtures.
 */
final class OfficeArtTest extends TestCase
{
	public function testEveryCatalogItemHasArtOfTheRightSize(): void
	{
		foreach (choosology_office_catalog_defs() as $item) {
			$path = CHOOSOLOGY_ROOT . '/' . $item['asset_path'];
			$this->assertFileExists($path, $item['item_key']);
			$size = getimagesize($path);
			if ($item['kind'] === 'decor') {
				$this->assertSame(array(320, 200), array($size[0], $size[1]), $item['item_key']);
				$this->assertFileExists(CHOOSOLOGY_ROOT . '/' . choosology_office_thumb_path($item), $item['item_key'] . ' thumb');
			} else {
				$this->assertSame(array(32, 32), array($size[0], $size[1]), $item['item_key']);
				$this->assertSame($item['asset_path'], choosology_office_thumb_path($item));
			}
		}
	}

	public function testEachDegreeTrinketPointsAtARealDegree(): void
	{
		$degrees = array_keys(choosology_achievement_catalog());
		foreach (choosology_office_catalog_defs() as $item) {
			if (strpos($item['unlock_rule'], 'degree:') === 0) {
				$this->assertContains(substr($item['unlock_rule'], 7), $degrees, $item['item_key']);
			}
		}
	}

	public function testRoomStacksFixturesBetweenTheSlots(): void
	{
		$page = (string) file_get_contents(CHOOSOLOGY_ROOT . '/mystuff/office.php');
		foreach (array('room__fixtures.png', 'room__desk_props.png') as $art) {
			$this->assertStringContainsString($art, $page);
			$size = getimagesize(CHOOSOLOGY_ROOT . '/images/office/' . $art);
			$this->assertSame(array(320, 200), array($size[0], $size[1]), $art);
		}
		$order = array('window', 'wallpaper', 'flooring', '--fixtures', 'bookshelf', 'corner', 'desk"', 'computer', '--desk-props', 'lighting');
		$last = -1;
		foreach ($order as $layer) {
			$at = strpos($page, 'ms-room-layer--' . ltrim($layer, '-'));
			$this->assertNotFalse($at, $layer);
			$this->assertGreaterThan($last, $at, $layer);
			$last = $at;
		}
	}

	public function testEveryHotspotAndPedestalHasAPositionOnTheGrid(): void
	{
		$css = (string) file_get_contents(CHOOSOLOGY_ROOT . '/style/choosology.css');
		foreach (array('experiments', 'resources', 'degrees', 'results', 'messages', 'ledger', 'account', 'trophy') as $hs) {
			$this->assertMatchesRegularExpression('/\.ms-room-hotspot--' . $hs . ' \{ left: [\d.]+%; top: [\d.]+%;/', $css, $hs);
		}
		for ($i = 0; $i < choosology_office_pedestal_count(); $i++) {
			$this->assertStringContainsString('.ms-room-pedestal--' . $i . ' { left:', $css);
		}
	}
}
