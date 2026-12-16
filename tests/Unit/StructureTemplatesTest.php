<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/structure-templates.php';

final class StructureTemplatesTest extends TestCase
{
	public function testOptionsAreTheThreeSizes(): void
	{
		$this->assertSame(array('quick', 'standard', 'larger'), array_keys(choosology_structure_options()));
		$this->assertNull(choosology_structure_plan('huge', 100, 100));
	}

	public function testEndingCountsMatchTheLabels(): void
	{
		$expect = array('quick' => array(2, 3), 'standard' => array(5, 8), 'larger' => array(12, 22));
		foreach ($expect as $key => $counts) {
			$plan = choosology_structure_plan($key, 100, 300);
			$this->assertSame($counts[0], choosology_structure_ending_count($plan), $key . ' endings');
			$this->assertSame($counts[1], count($plan), $key . ' screens');
		}
	}

	public function testEveryNewScreenIsReachableAndEndingsHaveNoChoices(): void
	{
		foreach (array_keys(choosology_structure_options()) as $key) {
			$plan = choosology_structure_plan($key, 100, 300);
			$seen = array('start' => true);
			$queue = array('start');
			while ($queue) {
				$id = array_shift($queue);
				foreach ($plan[$id]['children'] as $child) {
					$seen[$child] = true;
					$queue[] = $child;
				}
				$this->assertLessThanOrEqual(8, count($plan[$id]['children']));
				if ($plan[$id]['ending']) {
					$this->assertSame(array(), $plan[$id]['children']);
				}
			}
			$this->assertSame(count($plan), count($seen), $key);
		}
	}

	public function testStartKeepsItsPositionAndNothingGoesOffTheTop(): void
	{
		$plan = choosology_structure_plan('larger', 140, 120);
		$this->assertSame(140, $plan['start']['x']);
		$this->assertSame(120, $plan['start']['y']);
		$this->assertSame('', $plan['start']['name']);
		$this->assertGreaterThanOrEqual(20, min(array_column($plan, 'y')));
		$plan = choosology_structure_plan('quick', 100, 400);
		$this->assertSame(400, $plan['start']['y']);
		$this->assertSame(400, intdiv($plan['end1']['y'] + $plan['end2']['y'], 2));
	}

	public function testApplyNeverWritesTheStartingScreensTextOrName(): void
	{
		$src = file_get_contents(CHOOSOLOGY_ROOT . '/lib/structure-templates.php');
		$this->assertIsString($src);
		$this->assertDoesNotMatchRegularExpression('/UPDATE advscreens SET[^;]*`(text|name)`/', $src);
	}

	public function testScreensLandOnTheEditorGridWhenTheStartDoes(): void
	{
		/* The default starting screen sits on the 57px grid (vised/setup.js). */
		foreach (array('quick', 'standard', 'larger') as $key) {
			$plan = choosology_structure_plan($key, CHOOSOLOGY_START_SCREEN_X, CHOOSOLOGY_START_SCREEN_Y);
			foreach ($plan as $id => $node) {
				$this->assertSame(0, ($node['x'] - CHOOSOLOGY_START_SCREEN_X) % 57, $key . ' ' . $id . ' x');
				$this->assertSame(0, ($node['y'] - CHOOSOLOGY_START_SCREEN_Y) % 57, $key . ' ' . $id . ' y');
			}
		}
	}
}
