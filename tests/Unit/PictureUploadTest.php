<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/resource-helpers.php';

/** The pure parts of a picture upload (lib/resource-helpers.php). */
final class PictureUploadTest extends TestCase
{
	/** A JPEG whose camera was held $way, written in either byte order. */
	private static function jpeg(int $way, string $order): string
	{
		list($s, $l) = $order === 'II' ? array('v', 'V') : array('n', 'N');
		$tiff = $order . pack($s, 42) . pack($l, 8) . pack($s, 2)
			. pack($s, 0x010F) . pack($s, 2) . pack($l, 4) . "Cam\0"
			. pack($s, 0x0112) . pack($s, 3) . pack($l, 1) . pack($s, $way) . pack($s, 0) . pack($l, 0);
		return "\xFF\xD8\xFF\xE0" . pack('n', 4) . 'xx' . "\xFF\xE1" . pack('n', 8 + strlen($tiff)) . "Exif\0\0" . $tiff . "\xFF\xDA";
	}

	public function testReadsHowTheCameraWasHeld(): void
	{
		foreach (array('II', 'MM') as $order) {
			foreach (range(1, 8) as $way) {
				$this->assertSame($way, choosology_jpeg_orientation(self::jpeg($way, $order)));
			}
		}
		$this->assertSame(1, choosology_jpeg_orientation(self::jpeg(99, 'II')));
		/* Cut off anywhere, or no JPEG at all: upright, and no error. */
		$whole = self::jpeg(6, 'MM');
		for ($n = 0; $n < strlen($whole); $n++) {
			$this->assertContains(choosology_jpeg_orientation(substr($whole, 0, $n)), array(1, 6));
		}
		$this->assertSame(1, choosology_jpeg_orientation("\x89PNG"));
	}

	/** Two by one, red then blue: where the red ends up says how it was turned. */
	public function testTurnsAPictureUpright(): void
	{
		$red = array(1 => array(2, 1, 0, 0), 2 => array(2, 1, 1, 0), 3 => array(2, 1, 1, 0), 4 => array(2, 1, 0, 0),
			5 => array(1, 2, 0, 0), 6 => array(1, 2, 0, 0), 7 => array(1, 2, 0, 1), 8 => array(1, 2, 0, 1));
		foreach ($red as $way => list($w, $h, $x, $y)) {
			$im = imagecreatetruecolor(2, 1);
			imagesetpixel($im, 0, 0, 0xFF0000);
			imagesetpixel($im, 1, 0, 0x0000FF);
			$im = choosology_picture_upright($im, $way);
			$this->assertSame(array($w, $h, 0xFF0000), array(imagesx($im), imagesy($im), imagecolorat($im, $x, $y)), "orientation $way");
		}
	}

	public function testLimits(): void
	{
		$this->assertSame(array(2097152, 131072, 512, 1073741824, -1), array_map('choosology_ini_bytes', array('2M', '128K', '512', '1g', '-1')));
		$this->assertLessThanOrEqual(CHOOSOLOGY_PROFILE_PICTURE_MAX_BYTES, choosology_profile_picture_max_bytes());
		$this->assertTrue(choosology_picture_fits_memory(4000, 3000, '128M', 10 * 1048576), 'a 12-megapixel photo');
		$this->assertFalse(choosology_picture_fits_memory(9000, 7000, '128M', 10 * 1048576));
		$this->assertTrue(choosology_picture_fits_memory(9000, 7000, '-1', 0));
	}
}
