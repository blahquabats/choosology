<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class EndingLogicTest extends TestCase
{
	public function testChoiceDelimiter(): void
	{
		$this->assertSame('|Q-D-|', choosology_choice_delimiter());
	}

	public function testEmptyChoicesAreEnding(): void
	{
		$screen = array();
		$this->assertTrue(choosology_screen_is_ending($screen, '100'));
	}

	public function testOutgoingChoiceIsNotEnding(): void
	{
		$d = choosology_choice_delimiter();
		$screen = array('choice1' => 'Go on' . $d . '200');
		$this->assertFalse(choosology_screen_is_ending($screen, '100'));
	}

	public function testLoopToBeginIsEnding(): void
	{
		$d = choosology_choice_delimiter();
		$screen = array('choice1' => 'Restart' . $d . '100');
		$this->assertTrue(choosology_screen_is_ending($screen, '100'));
	}

	public function testIncompleteChoiceIgnored(): void
	{
		$d = choosology_choice_delimiter();
		$screen = array(
			'choice1' => 'No target' . $d,
			'choice2' => $d . '200',
		);
		$this->assertTrue(choosology_screen_is_ending($screen, '1'));
	}

	public function testAReaderComesFullCircleByAChoiceOnly(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/story-loops.php';
		$walk = static function (array $steps): array {
			$path = array();
			$closed = array();
			foreach ($steps as [$from, $to]) {
				$step = choosology_loop_step($path, $from, $to);
				$path = $step['path'];
				$closed[] = $step['closed'];
			}
			return $closed;
		};
		$this->assertSame(array(false, false, false, true), $walk(array(array(0, 1), array(1, 2), array(2, 3), array(3, 2))));
		$this->assertSame(array(false, false, false, false, false), $walk(array(array(0, 1), array(1, 2), array(2, 3), array(1, 2), array(2, 3))), 'back, then on again');
		$this->assertSame(array(false, false, false, false), $walk(array(array(0, 1), array(1, 2), array(0, 1), array(1, 2))), 'started over');
		$this->assertSame(array(false, false, false, true, true, true), $walk(array(array(0, 1), array(1, 2), array(2, 3), array(3, 2), array(0, 2), array(3, 2))), 'refreshed, either way');
		$this->assertSame(array(false, false), $walk(array(array(7, 8), array(8, 9))), 'came in part-way');

		/* 1 leads to a way through 4-9 and to a small loop, 2 and 3, whose choice back to 1 nobody sees. */
		$d = choosology_choice_delimiter();
		$screens = array(1 => array('choice1' => "a{$d}2", 'choice2' => "b{$d}4"), 2 => array('choice1' => "c{$d}3"), 3 => array('choice1' => "d{$d}2", 'choice2' => "e{$d}1"));
		foreach (range(4, 9) as $n) {
			$screens[$n] = array('choice1' => 'f' . $d . ($n < 9 ? $n + 1 : 4));
		}
		$map = array('begin' => '1', 'screens' => $screens, 'reach' => choosology_screens_within_reach($screens, 1));
		$this->assertCount(9, $map['reach']);
		$seen = static fn(int ...$ids): array => array_fill_keys($ids, 1);
		$this->assertTrue(choosology_loop_seen_enough($seen(1, 2, 3), $map, 2), 'nothing new from here');
		$this->assertFalse(choosology_loop_seen_enough($seen(1, 4, 5, 6), $map, 4), 'four of nine, and more ahead');
		$this->assertFalse(choosology_loop_seen_enough($seen(1, 4, 5, 6, 99), $map, 4), 'a screen out of reach is not counted');
		$this->assertTrue(choosology_loop_seen_enough($seen(1, 4, 5, 6, 7), $map, 4));
	}
}
