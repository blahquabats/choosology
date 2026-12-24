<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/home-helpers.php';

final class HomeHelpersTest extends TestCase
{
	public function testMixTakesMostlyFromTheFirstListWithoutRepeats(): void
	{
		$this->assertSame(array(1, 10, 2, 20, 3), choosology_home_mix(array(array(1, 2, 3, 4), array(10, 11), array(20, 21)), 5));
		$this->assertSame(array(1, 2, 3), choosology_home_mix(array(array(1), array(1, 2), array(2, 3)), 9));
		$this->assertSame(array(5, 6), choosology_home_mix(array(array(), array(), array(5, 6, 7)), 2));
		$this->assertSame(array(), choosology_home_mix(array(array(), array(), array()), 7));
	}

	public function testOldNewsIsNotNews(): void
	{
		$now = strtotime('2026-12-23 12:00:00');
		$this->assertNull(choosology_home_news(array(), $now));
		$this->assertNull(choosology_home_news(array(array('whenposted' => '2014-03-01 00:00:00')), $now));
		$this->assertNull(choosology_home_news(array(array('whenposted' => '')), $now));
		$this->assertSame('hi', choosology_home_news(array(array('whenposted' => '2026-12-01 00:00:00', 'text' => 'hi')), $now)['text']);
	}
}
