<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Degree levels: the pure parts (lib/degree-helpers.php, lib/degree-admin-helpers.php) and their art. */
final class DegreeLevelsTest extends TestCase
{
	protected function setUp(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';
		require_once CHOOSOLOGY_ROOT . '/lib/degree-admin-helpers.php';
	}

	public function testBuiltInLevelsRiseAndCountSomethingReal(): void
	{
		foreach (choosology_achievement_catalog() as $key => $d) {
			$this->assertSame(range(1, count($d['levels'])), array_keys($d['levels']), $key);
			$this->assertLessThanOrEqual(CHOOSOLOGY_DEGREE_MAX_LEVEL, count($d['levels']), $key);
			$sorted = array_values(array_unique($d['levels']));
			sort($sorted);
			$this->assertSame($sorted, array_values($d['levels']), $key);
			if (count($d['levels']) > 1) {
				$this->assertArrayHasKey($d['metric'], choosology_degree_admin_metrics(), $key);
			}
			foreach ($d['images'] as $path) {
				$size = getimagesize(CHOOSOLOGY_ROOT . '/' . $path);
				$this->assertSame(array(32, 32), array($size[0], $size[1]), $path);
			}
		}
		foreach (array(2, 3, 4) as $l) {
			$size = getimagesize(CHOOSOLOGY_ROOT . '/' . choosology_degree_pedestal_path($l));
			$this->assertSame(array(18, 9), array($size[0], $size[1]));
		}
		$this->assertSame('', choosology_degree_pedestal_path(1));
	}

	public function testEveryRequirementTypeHasItsOwnWords(): void
	{
		foreach (choosology_office_requirement_types() as $type => $phrases) {
			$this->assertSame('5 ' . $phrases[1], choosology_office_requirement_label(array('req_type' => $type, 'req_count' => 5)), $type);
		}
	}

	public function testMergeAppliesChangesAndAdditions(): void
	{
		$row = array('label' => '', 'blurb' => '', 'grp' => 'office', 'metric' => 'plays', 'level1' => 1, 'level2' => 5, 'level3' => 0, 'level4' => 9,
			'reward' => 3, 'image2' => '', 'image3' => '', 'image4' => '', 'active' => 0);
		$built = array('taskmaster' => array('label' => 'Taskmaster', 'blurb' => 'B', 'group' => 'office'));
		$out = choosology_degree_merge($built, array('taskmaster' => $row, 'mine' => array('label' => 'Mine', 'image2' => 'x.png') + $row), array());
		$this->assertSame('Taskmaster', $out['taskmaster']['label']);
		$this->assertSame(array(1 => 1, 2 => 5), $out['taskmaster']['levels'], 'levels stop at the first gap');
		$this->assertTrue($out['taskmaster']['active'], 'built-ins are never retired');
		$this->assertStringContainsString('taskmaster__2', $out['taskmaster']['images'][2]);
		$this->assertFalse($out['mine']['active']);
		$this->assertSame('x.png', choosology_degree_trinket_path($out['mine'], 4, 'base.png'), 'the nearest picture below');
		$this->assertSame('base.png', choosology_degree_trinket_path($out['mine'], 1, 'base.png'));
	}

	public function testWhichDegreesCanStillRise(): void
	{
		$d = array('metric' => 'plays', 'levels' => array(1 => 1, 2 => 5), 'active' => true);
		$cat = array('b' => $d + array('built_in' => true), 'c' => $d + array('built_in' => false), 'r' => array('active' => false, 'built_in' => false) + $d);
		$this->assertSame(array('c'), array_keys(choosology_degree_open($cat, array())));
		$this->assertSame(array('b'), array_keys(choosology_degree_open($cat, array('b' => 1, 'c' => 2))));
		$this->assertSame(array(0, 1, 1, 2), array_map(static function (int $n) use ($d): int { return choosology_degree_level_for($d, $n); }, array(0, 1, 4, 5)));
	}

	public function testBarsFillFromOneLevelToTheNext(): void
	{
		$d = array('metric' => 'plays', 'levels' => array(1 => 1, 2 => 10, 3 => 30), 'active' => true, 'built_in' => true);
		$bar = static function (int $held, int $have) use ($d): array {
			return array_map(static function (int $l) use ($d, $held, $have): int { return choosology_degree_fill($d, $held, $have, $l); }, array(1, 2, 3));
		};
		$this->assertSame(array(100, 100, 50), $bar(2, 20));
		$this->assertSame(array(100, 0, 0), $bar(1, 1));
		$this->assertSame(array(100, 100, 100), $bar(3, 0), 'held levels stay full whatever the count is now');
		$this->assertSame(array(100, 100, 0), $bar(2, 4), 'granted ahead of the count');
		$this->assertSame(array(100, 96, 0), $bar(1, 99), 'never full before it is held');
		$this->assertSame(array(0, 0, 0), $bar(0, 5), "a built-in's first level has no count");
		$this->assertSame(4, choosology_degree_fill(array('built_in' => false, 'levels' => array(1 => 1000)) + $d, 0, 1, 1), 'any start shows');
		$this->assertSame('', choosology_degree_progress_text($d, 3, 99));
		$this->assertStringContainsString(choosology_degree_requirement($d, 2), choosology_degree_progress_text($d, 1, 7));
	}

	/** @return array<string, array{0:array,1:bool}> */
	public static function forms(): array
	{
		return array(
			'four levels' => array(array('levels' => array(1 => '1', 2 => '5', 3 => '9', 4 => '20')), true),
			'one level' => array(array('levels' => array(1 => '3')), true),
			'by hand only' => array(array('metric' => '', 'levels' => array()), true),
			'skips a level' => array(array('levels' => array(1 => '1', 2 => '', 3 => '9')), false),
			'not rising' => array(array('levels' => array(1 => '5', 2 => '5')), false),
			'no first total' => array(array('levels' => array(1 => '', 2 => '5')), false),
			'not a number' => array(array('levels' => array(1 => '1', 2 => '5x')), false),
			'levels but nothing to count' => array(array('metric' => '', 'levels' => array(1 => '1', 2 => '5')), false),
			'counts itself' => array(array('metric' => 'degrees'), false),
			'no name' => array(array('label' => ' '), false),
			'long sentence' => array(array('blurb' => str_repeat('x', 161)), false),
		);
	}

	/** @dataProvider forms */
	public function testTheEditorsRules(array $over, bool $ok): void
	{
		$form = $over + array('label' => 'Critic', 'blurb' => 'Rated.', 'group' => 'reading', 'metric' => 'ratings_given', 'levels' => array(1 => '1'), 'reward' => 5, 'active' => 1);
		$this->assertSame($ok, choosology_degree_admin_validate($form, null)['ok']);
	}

	public function testNewKeysAreFree(): void
	{
		$this->assertSame('night_owl', choosology_degree_new_key('Night Owl!', array()));
		$this->assertSame('night_owl_2', choosology_degree_new_key('Night  owl', array('night_owl' => 1)));
		$this->assertSame('degree', choosology_degree_new_key('夜', array()));
		$this->assertLessThanOrEqual(40, strlen(choosology_degree_new_key(str_repeat('a b', 60), array())));
	}
}
