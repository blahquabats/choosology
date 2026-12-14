<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/rating-helpers.php';

final class RatingHelpersTest extends TestCase
{
	public function testSaveRejectsBadInputBeforeTouchingTheDatabase(): void
	{
		$db = mysqli_init(); /* never connected: these checks must not need it */
		$this->assertSame(0, choosology_rating_save($db, '', 12, 1, 4)['ok']);
		$this->assertSame(0, choosology_rating_save($db, 'reader', 12, 1, 0)['ok']);
		$this->assertSame(0, choosology_rating_save($db, 'reader', 12, 1, 6)['ok']);
		$this->assertSame('Choose a rating from 1 to 5.', choosology_rating_save($db, 'reader', 12, 1, 9)['error']);
	}

	public function testClassicAndLiteBothSaveThroughTheHelper(): void
	{
		$ratjax = file_get_contents(CHOOSOLOGY_ROOT . '/ratjax.php');
		$rate = file_get_contents(CHOOSOLOGY_ROOT . '/lite/rate.php');
		$lite = file_get_contents(CHOOSOLOGY_ROOT . '/lib/lite-helpers.php');
		$this->assertIsString($ratjax);
		$this->assertIsString($rate);
		$this->assertIsString($lite);
		$this->assertStringContainsString('choosology_rating_save(', $ratjax);
		$this->assertStringContainsString('choosology_rating_save(', $rate);
		$this->assertStringContainsString("hash_equals(\$token", $rate);
		$this->assertStringContainsString('choosology_lite_rating_form_html(', $lite);
	}
}
