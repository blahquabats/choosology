<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/office-admin-helpers.php';

/**
 * Admin → Office Shop: requirement labels, when an item is for sale, in the shop or a
 * gift, the editor's validation, the exact image sizes, and the Lite award notice.
 */
final class OfficeShopAdminTest extends TestCase
{
	private function item(array $over = array()): array
	{
		return $over + array(
			'kind' => 'decor', 'slot' => 'wallpaper', 'price' => 0, 'req_type' => '', 'req_count' => 0,
			'active' => true, 'unlock_rule' => 'admin', 'label' => 'Test', 'blurb' => '',
		);
	}

	private function png(int $w, int $h): string
	{
		$im = imagecreatetruecolor($w, $h);
		ob_start();
		imagepng($im);
		imagedestroy($im);
		return (string) ob_get_clean();
	}

	public function testRequirementLabelsCountProperly(): void
	{
		$this->assertSame('1 published experiment', choosology_office_requirement_label($this->item(array('req_type' => 'published', 'req_count' => 1))));
		$this->assertSame('30 days signed in', choosology_office_requirement_label($this->item(array('req_type' => 'login_days', 'req_count' => 30))));
		$this->assertSame('', choosology_office_requirement_label($this->item(array('req_type' => 'published', 'req_count' => 0))));
		$this->assertSame('', choosology_office_requirement_label($this->item(array('req_type' => 'bogus', 'req_count' => 3))));
	}

	public function testCostRequirementAndGiftRules(): void
	{
		$priced = $this->item(array('price' => 40));
		$this->assertTrue(choosology_office_item_buyable($priced));
		$this->assertTrue(choosology_office_item_in_shop($priced));
		$this->assertFalse(choosology_office_item_is_gift($priced));

		$earned = $this->item(array('req_type' => 'endings', 'req_count' => 5));
		$this->assertFalse(choosology_office_item_buyable($earned));
		$this->assertTrue(choosology_office_item_in_shop($earned));
		$this->assertFalse(choosology_office_item_is_gift($earned));

		$both = $this->item(array('price' => 40, 'req_type' => 'endings', 'req_count' => 5));
		$this->assertTrue(choosology_office_item_buyable($both));

		$this->assertTrue(choosology_office_item_is_gift($this->item()));
		$this->assertFalse(choosology_office_item_in_shop($this->item()));
		$this->assertFalse(choosology_office_item_is_gift($this->item(array('unlock_rule' => 'degree:scribbler'))));
		$this->assertFalse(choosology_office_item_buyable($this->item(array('price' => 40, 'active' => false))));
		$this->assertFalse(choosology_office_item_in_shop($this->item(array('price' => 40, 'unlock_rule' => 'starter'))));
	}

	public function testEditorValidation(): void
	{
		$ok = choosology_office_admin_validate(array('slot' => 'trinket', 'label' => '  Lab   Mug ', 'price' => '12', 'req_type' => 'degrees', 'req_count' => '3', 'active' => 1), null);
		$this->assertTrue($ok['ok']);
		$this->assertSame('trinket', $ok['item']['kind']);
		$this->assertSame('Lab Mug', $ok['item']['label']);
		$this->assertSame(12, $ok['item']['price']);
		$this->assertSame(3, $ok['item']['req_count']);

		$this->assertFalse(choosology_office_admin_validate(array('slot' => 'ceiling', 'label' => 'X'), null)['ok']);
		$this->assertFalse(choosology_office_admin_validate(array('slot' => 'desk', 'label' => ''), null)['ok']);
		$this->assertFalse(choosology_office_admin_validate(array('slot' => 'desk', 'label' => 'X', 'price' => -1), null)['ok']);
		$this->assertFalse(choosology_office_admin_validate(array('slot' => 'desk', 'label' => 'X', 'req_type' => 'plays', 'req_count' => 0), null)['ok']);
		$max = str_repeat('é', CHOOSOLOGY_OFFICE_BLURB_MAX);
		$this->assertTrue(choosology_office_admin_validate(array('slot' => 'desk', 'label' => 'X', 'blurb' => $max), null)['ok']);
		$this->assertFalse(choosology_office_admin_validate(array('slot' => 'desk', 'label' => 'X', 'blurb' => $max . 'é'), null)['ok']);
		/* A longer description from before the limit may stay, but not grow or change. */
		$old = $this->item(array('blurb' => $max . 'old'));
		$this->assertTrue(choosology_office_admin_validate(array('label' => 'X', 'blurb' => $max . 'old'), $old)['ok']);
		$this->assertFalse(choosology_office_admin_validate(array('label' => 'X', 'blurb' => $max . 'new'), $old)['ok']);
		$none = choosology_office_admin_validate(array('slot' => 'desk', 'label' => 'X', 'req_type' => '', 'req_count' => 9), null);
		$this->assertSame(0, $none['item']['req_count']);

		/* Editing keeps the item's slot whatever is posted. */
		$edit = choosology_office_admin_validate(array('slot' => 'trinket', 'label' => 'X'), $this->item(array('slot' => 'corner')));
		$this->assertSame('corner', $edit['item']['slot']);
	}

	public function testImagesMustBePngsOfTheSlotsArea(): void
	{
		$this->assertTrue(choosology_office_image_check($this->png(139, 75), 'desk')['ok']);
		$this->assertTrue(choosology_office_image_check($this->png(320, 130), 'wallpaper')['ok']);
		$this->assertTrue(choosology_office_image_check($this->png(320, 200), 'lighting')['ok']);
		$this->assertTrue(choosology_office_image_check($this->png(32, 32), 'trinket')['ok']);
		$wrong = choosology_office_image_check($this->png(320, 200), 'desk');
		$this->assertFalse($wrong['ok']);
		$this->assertStringContainsString('139×75', $wrong['error']);
		$this->assertFalse(choosology_office_image_check('not an image', 'trinket')['ok']);
		$this->assertSame($this->png(32, 32), choosology_office_decode_image_data('data:image/png;base64,' . base64_encode($this->png(32, 32))));
	}

	public function testNewKeysAreSlugsThatNeverCollide(): void
	{
		$this->assertSame('wallpaper__starry_night', choosology_office_new_item_key('wallpaper', 'Starry Night!', array()));
		$this->assertSame('wallpaper__starry_night_2', choosology_office_new_item_key('wallpaper', 'Starry Night', array('wallpaper__starry_night' => 1)));
	}

	public function testUploadedArtIsServedFromStorageNotTheCode(): void
	{
		$path = choosology_office_upload_asset_path('trinket__mug.png', 'abc');
		$this->assertSame('ajax/officeart.php?f=trinket__mug.png&v=abc', $path);
		$this->assertStringEndsWith(DIRECTORY_SEPARATOR . 'office' . DIRECTORY_SEPARATOR . 'trinket__mug.png', choosology_office_asset_file($path));
	}

	public function testLiteNoticeTitlesAndEscapes(): void
	{
		$this->assertSame('', choosology_awards_lite_html(array()));
		$degree = array('kind' => 'degree', 'label' => 'Scribbler', 'blurb' => 'Saved a note.', 'reason' => '', 'thumb_url' => '', 'scrip' => 10);
		$item = array('kind' => 'item', 'label' => 'Mug <b>', 'blurb' => '', 'reason' => 'A gift from the lab.', 'thumb_url' => '', 'scrip' => 0);
		$both = choosology_awards_lite_html(array($degree, $item));
		$this->assertStringContainsString('<legend>Degree granted</legend>', $both);
		$this->assertStringContainsString('(+10 DataScrip)', $both);
		$this->assertStringContainsString('Mug &lt;b&gt;', $both);
		$this->assertStringContainsString('<legend>Granted to your office</legend>', choosology_awards_lite_html(array($item)));
	}

	public function testSlotAreasMatchTheArtToolAndOnlyLightingCoversTheRoom(): void
	{
		$tool = (string) file_get_contents(CHOOSOLOGY_ROOT . '/tools/office-art.py');
		foreach (choosology_office_slot_regions() as $slot => $r) {
			$this->assertStringContainsString(sprintf('"%s": (%d, %d, %d, %d)', $slot, $r[0], $r[1], $r[0] + $r[2], $r[1] + $r[3]), $tool, $slot);
			$this->assertLessThanOrEqual(320, $r[0] + $r[2], $slot);
			$this->assertLessThanOrEqual(200, $r[1] + $r[3], $slot);
			if ($slot !== 'lighting') {
				$this->assertLessThan(320 * 200, $r[2] * $r[3], $slot . ' is limited to its area');
			}
		}
		$this->assertSame(array(0, 0, 320, 200), choosology_office_slot_regions()['lighting']);
		$slots = choosology_office_admin_slots();
		$this->assertSame(139, $slots['desk']['width']);
		$this->assertSame(91, $slots['desk']['x']);
		$this->assertNotSame('', $slots['desk']['note']);
	}

	public function testUploadsLandAtTheirSpotAndWallpaperKeepsTheWindowClear(): void
	{
		$src = imagecreatetruecolor(139, 75);
		imagefill($src, 0, 0, imagecolorallocate($src, 200, 0, 0));
		ob_start();
		imagepng($src);
		$desk = (string) ob_get_clean();
		$layer = imagecreatefromstring(choosology_office_place_in_room($desk, 'desk'));
		$this->assertSame(320, imagesx($layer));
		$this->assertSame(127, (imagecolorat($layer, 90, 103) >> 24) & 0x7F, 'transparent outside the area');
		$this->assertSame(0, (imagecolorat($layer, 91, 104) >> 24) & 0x7F, 'opaque at the area\'s corner');

		$wall = imagecreatetruecolor(320, 130);
		ob_start();
		imagepng($wall);
		$wallLayer = imagecreatefromstring(choosology_office_place_in_room((string) ob_get_clean(), 'wallpaper'));
		$this->assertSame(127, (imagecolorat($wallLayer, 150, 40) >> 24) & 0x7F, 'window opening cleared');
		$this->assertSame(0, (imagecolorat($wallLayer, 20, 40) >> 24) & 0x7F, 'wall kept');
	}

	public function testEarnedTextSaysHowATrinketWasComeBy(): void
	{
		$rule = array('unlock_rule' => 'degree:field_release');
		$degree = choosology_office_earned_text($rule, 'degree:field_release');
		$this->assertStringContainsString(t('office.degree.field_release'), $degree);
		$this->assertStringContainsString(t('office.degree.field_release_blurb'), $degree);
		$this->assertSame($degree, choosology_office_earned_text($rule, ''), 'an unnamed source falls back to the rule');
		$this->assertStringContainsString(t('office.degree.terminal_specimen'), choosology_office_earned_text(array('unlock_rule' => 'degree:terminal_specimen'), 'ending_find'), 'from before it had a Degree');
		$this->assertSame(t('office.trinket.earned_shop'), choosology_office_earned_text($rule, 'shop'));
		$this->assertSame(t('office.trinket.earned_gift'), choosology_office_earned_text(array('unlock_rule' => 'admin'), 'gift'));
		$req = choosology_office_earned_text(array('req_type' => 'plays', 'req_count' => 5), 'requirement');
		$this->assertStringContainsString(t('office.req.plays', array('count' => 5)), $req);
		$this->assertSame('', choosology_office_earned_text(array(), 'requirement'), 'a requirement since removed');
		$this->assertSame('', choosology_office_earned_text(array(), 'degree:no_such'));
	}
}
