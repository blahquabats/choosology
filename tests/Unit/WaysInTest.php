<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/ways-in.php';

/** How readers get to the screen being written (lib/ways-in.php), the same in both editors. */
final class WaysInTest extends TestCase
{
	/** @param array<int,string> $choices target => words */
	private function screen(int $id, string $name, string $text, array $choices = array()): array
	{
		$row = array('id' => $id, 'name' => $name, 'text' => $text);
		$i = 0;
		foreach ($choices as $to => $words) {
			$row['choice' . ++$i] = $words . '|Q-D-|' . $to;
		}
		return $row;
	}

	private function html(array $screens, int $sid): string
	{
		return choosology_ways_in_html(array('begin' => 1, 'screens' => array_column($screens, null, 'id')), $sid, static fn(int $id, string $name): string => "[open $id]");
	}

	public function testTheEndOfAScreen(): void
	{
		$this->assertSame('Short. “Yes.”', choosology_ways_in_ending('<p>Short.</p><p>“<b>Yes</b>.”</p>'));
		$this->assertSame('', choosology_ways_in_ending('<p>&nbsp;</p>'));
		$long = str_repeat('Rain on the roof. ', 30) . 'The door is open.';
		$end = choosology_ways_in_ending($long);
		$this->assertStringStartsWith('… Rain on the roof.', $end);
		$this->assertStringEndsWith('The door is open.', $end);
		$this->assertLessThanOrEqual(CHOOSOLOGY_WAYS_IN_WORDS + 2, mb_strlen($end));
		$one = choosology_ways_in_ending(str_repeat('é word ', 100));
		$this->assertMatchesRegularExpression('/^…(é|word) /u', $one, 'no sentence to begin at: a whole word');
	}

	public function testTheLineAndWhatItOpensTo(): void
	{
		$screens = array(
			$this->screen(1, 'Start', '<p>Two sets of footprints.</p>', array(3 => 'Go <b>up</b>', 2 => 'Go down')),
			$this->screen(2, 'Cellar <x>', '', array(3 => 'Run & hide')),
			$this->screen(3, 'Lamp room', '<p>Hot.</p>', array(3 => 'Look again', 1 => 'Begin again')),
			$this->screen(4, 'Nowhere', '<p>Fog.</p>'),
		);
		$html = $this->html($screens, 3);
		$this->assertStringContainsString('<details class="ways-in" data-ways-in><summary>Readers get here from <b>Start</b>, by choosing “Go up”, and one other way.</summary>', $html);
		$this->assertStringContainsString('Two sets of footprints.', $html);
		$this->assertStringContainsString('“Run &amp; hide”', $html);
		$this->assertStringContainsString('[open 1]', $html);
		$this->assertStringContainsString('[open 2]', $html);
		$this->assertStringNotContainsString('[open 3]', $html, 'coming back to itself is no way in');
		$this->assertStringNotContainsString('<x>', $html);
		$this->assertSame(1, substr_count($html, 'class="ways-empty"'));

		$this->assertStringContainsString(th('write.screen.starts'), $this->html($screens, 1));
		$this->assertStringContainsString(th('write.screen.no_way_in'), $this->html($screens, 4));
	}

	public function testManyWaysAreFolded(): void
	{
		$screens = array($this->screen(50, 'Hub', '<p>Hub.</p>'));
		for ($i = 2; $i <= 11; $i++) {
			$screens[] = $this->screen($i, "Room $i", '<p>x</p>', array(50 => "Door $i"));
		}
		$html = $this->html($screens, 50);
		$this->assertStringContainsString(th('write.screen.ways_more', array('n' => 4)), $html);
		$this->assertSame(10, substr_count($html, '[open '));
		$this->assertLessThan(strpos($html, 'ways-more'), strpos($html, 'Door 7'));
		$this->assertGreaterThan(strpos($html, 'ways-more'), strpos($html, 'Door 8'));
	}
}
