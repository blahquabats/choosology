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
		$order = array('window', 'wallpaper', 'flooring', '--frame', '--fixtures', 'bookshelf', 'corner', 'desk"', 'computer', 'mascot', '--desk-props', 'lighting');
		$last = -1;
		foreach ($order as $layer) {
			$at = strpos($page, 'ms-room-layer--' . ltrim($layer, '-'));
			$this->assertNotFalse($at, $layer);
			$this->assertGreaterThan($last, $at, $layer);
			$last = $at;
		}
	}

	/** The doll sits on whichever computer is in use, and each mascot has one. */
	public function testMascotDollsHaveAPackAndASeatOnEveryComputer(): void
	{
		$packs = array_column(choosology_guide_mascot_seed(), 'key');
		$dolls = array();
		foreach (choosology_office_catalog_defs() as $item) {
			if (($item['slot'] ?? '') === 'mascot') {
				$dolls[] = substr($item['item_key'], strlen('mascot__'));
			} elseif (($item['slot'] ?? '') === 'computer') {
				$this->assertSame(choosology_office_perch_of($item), choosology_office_perch($item), $item['item_key'] . ': the listed seat is the drawn one');
			}
		}
		sort($packs);
		sort($dolls);
		$this->assertSame($packs, $dolls);
	}

	public function testEveryHotspotAndPedestalHasAPositionOnTheGrid(): void
	{
		$css = (string) file_get_contents(CHOOSOLOGY_ROOT . '/style/choosology.css');
		foreach (array('experiments', 'resources', 'degrees', 'results', 'messages', 'ledger', 'account') as $hs) {
			$this->assertMatchesRegularExpression('/\.ms-room-hotspot--' . $hs . ' \{ left: [\d.]+%; top: [\d.]+%;/', $css, $hs);
		}
		for ($i = 0; $i < choosology_office_pedestal_count(); $i++) {
			$this->assertStringContainsString('.ms-room-pedestal--' . $i . ' { left:', $css);
		}
	}

	public function testBuiltInDecorStaysInsideItsSlotArea(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/office-admin-helpers.php';
		$regions = choosology_office_slot_regions();
		foreach (choosology_office_catalog_defs() as $item) {
			if ($item['kind'] !== 'decor') {
				continue;
			}
			$r = $regions[$item['slot']];
			$im = imagecreatefrompng(CHOOSOLOGY_ROOT . '/' . $item['asset_path']);
			/* Sample a coarse grid outside the area: every pixel there must be transparent. */
			for ($y = 0; $y < 200; $y += 3) {
				for ($x = 0; $x < 320; $x += 3) {
					if ($x >= $r[0] && $x < $r[0] + $r[2] && $y >= $r[1] && $y < $r[1] + $r[3]) {
						continue;
					}
					$this->assertSame(127, (imagecolorat($im, $x, $y) >> 24) & 0x7F, $item['item_key'] . " at $x,$y");
				}
			}
		}
	}

	public function testLonelyLightbulbIsALightingItem(): void
	{
		$defs = array_column(choosology_office_catalog_defs(), null, 'item_key');
		$this->assertArrayHasKey('lighting__lonely_bulb', $defs);
		$this->assertSame('lighting', $defs['lighting__lonely_bulb']['slot']);
		$im = imagecreatefrompng(CHOOSOLOGY_ROOT . '/images/office/lighting__lonely_bulb.png');
		$alpha = static function ($x, $y) use ($im): int {
			return 127 - ((imagecolorat($im, $x, $y) >> 24) & 0x7F);
		};
		$this->assertGreaterThan(80, $alpha(10, 10), 'the far corners are dark');
		$this->assertGreaterThan(80, $alpha(300, 180));
		$this->assertLessThan(40, $alpha(150, 104), 'the desk is lit');
	}
}
