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

		$reach = array_fill_keys(range(1, 5), true);
		$this->assertFalse(choosology_loop_seen_enough(array(1 => 1, 2 => 1, 99 => 1), $reach), 'a screen out of reach is not counted');
		$this->assertTrue(choosology_loop_seen_enough(array(1 => 1, 2 => 1, 3 => 1), $reach));
	}
}
