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
		$this->assertSame('Reach an ending first, then rate.', choosology_rating_save($db, '', 12, 1, 4)['error']);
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

	public function testSignedInRatingsCountFully(): void
	{
		$this->assertSame(array('average' => 4.0, 'count' => 2, 'signed' => 2, 'anonymous' => 0), choosology_rating_composite(8, 2, 0, 0));
		$this->assertSame(0.0, choosology_rating_composite(0, 0, 0, 0)['average']);
	}

	public function testAnonymousRatingsWeighHalf(): void
	{
		/* One signed-in 5 and two anonymous 1s: (5 + 1 x 1) / (1 + 1) = 3.0 */
		$this->assertSame(3.0, choosology_rating_composite(5, 1, 2, 2)['average']);
		$this->assertSame(3, choosology_rating_composite(5, 1, 2, 2)['count']);
		/* Anonymous only: still their own average. */
		$this->assertSame(2.5, choosology_rating_composite(0, 0, 5, 2)['average']);
	}

	public function testAnonymousInfluenceIsCapped(): void
	{
		/* Four signed-in 5s against 100 anonymous 1s: anonymous weight caps at 10 x 0.5 = 5,
		   so (20 + 5 x 1) / (4 + 5) = 2.8 rather than sliding toward 1. */
		$r = choosology_rating_composite(20, 4, 100, 100);
		$this->assertSame(2.8, $r['average']);
		$this->assertSame(104, $r['count']);
		$this->assertSame(100, $r['anonymous']);
	}

	public function testAnonymousRaterNeedsAnEndingThisVisit(): void
	{
		$saved = $_SESSION ?? null;
		$_SESSION = array();
		$this->assertFalse(choosology_rating_anon_eligible(12));
		$_SESSION['ending_finds'][12] = array(34 => 1);
		$this->assertTrue(choosology_rating_anon_eligible(12));
		$this->assertFalse(choosology_rating_anon_eligible(13));
		$_SESSION = $saved;
	}

	public function testRaterKeyShape(): void
	{
		$this->assertTrue(choosology_rating_anon_key_valid(str_repeat('a1', 16)));
		$this->assertFalse(choosology_rating_anon_key_valid('nope'));
		$this->assertFalse(choosology_rating_anon_key_valid(str_repeat('Z', 32)));
	}

	public function testRatjaxAcceptsSignedOutReaders(): void
	{
		$ratjax = (string) file_get_contents(CHOOSOLOGY_ROOT . '/ratjax.php');
		$this->assertStringNotContainsString("else\n{\n\texit;", $ratjax);
		$this->assertStringContainsString("\$user = (string) (\$_SESSION['user'] ?? '');", $ratjax);
	}

	public function testRaterKeyLivesInTheSessionNotACookie(): void
	{
		$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/rating-helpers.php');
		$this->assertStringNotContainsString('setcookie(', $src);
		$this->assertStringContainsString("\$_SESSION['anon_rater_key']", $src);
		$saved = $_SESSION ?? null;
		$_SESSION = array();
		$this->assertSame('', choosology_rating_anon_key(false));
		$key = choosology_rating_anon_key(true);
		$this->assertTrue(choosology_rating_anon_key_valid($key));
		$this->assertSame($key, choosology_rating_anon_key(false));
		$_SESSION = $saved;
	}
}
