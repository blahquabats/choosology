<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/story-metrics.php';

final class StoryMetricsTest extends TestCase
{
	private function words(int $n): string
	{
		return '<p>' . trim(str_repeat('word ', $n)) . '</p>';
	}

	private function measure(array $rows, string $begin = '1'): array
	{
		return choosology_story_metrics_measure(choosology_story_metrics_graph($rows, $begin), $begin, 7);
	}

	public function testLinearChainIsOnePlaythrough(): void
	{
		$rows = array();
		for ($i = 1; $i <= 5; $i++) {
			$rows[] = array('id' => $i, 'text' => $this->words(100), 'choice1' => $i < 5 ? 'Next|Q-D-|' . ($i + 1) : '');
		}
		$m = $this->measure($rows);
		$this->assertSame(1, $m['endings']);
		$this->assertSame($m['words_total'], $m['words_play']);
		$l = choosology_story_metrics_labels($m['words_total'], $m['words_play'], $m['endings']);
		$this->assertSame('Linear', $l['shape']);
		$this->assertSame('< 3 min', $l['length']); /* 504 words is about 2.2 minutes */
	}

	public function testBranchesCountReachableScreensOnlyAndIgnoreDeletedOnes(): void
	{
		$rows = array(
			array('id' => 1, 'text' => $this->words(10), 'choice1' => 'A|Q-D-|2', 'choice2' => 'B|Q-D-|3', 'choice3' => 'C|Q-D-|9'),
			array('id' => 2, 'text' => $this->words(10)),
			array('id' => 3, 'text' => $this->words(10)),
			array('id' => 4, 'text' => $this->words(500)), /* unreachable */
			array('id' => 9, 'text' => $this->words(500), 'deleted' => '1'),
		);
		$m = $this->measure($rows);
		$this->assertSame(3, $m['screens']);
		$this->assertSame(2, $m['endings']);
		$this->assertSame(32, $m['words_total']); /* 30 words of text + "A" and "B" */
	}

	public function testChoicesBackToTheStartAreIgnoredLikeThePlayViews(): void
	{
		$rows = array(
			array('id' => 1, 'text' => $this->words(10), 'choice1' => 'Go|Q-D-|2'),
			array('id' => 2, 'text' => $this->words(10), 'choice1' => 'Again|Q-D-|1'),
		);
		$m = $this->measure($rows);
		$this->assertSame(1, $m['endings']);
	}

	public function testAStoryWithNoEndingIsLoopingAndCountsOnePass(): void
	{
		$rows = array(
			array('id' => 1, 'text' => $this->words(10), 'choice1' => 'Go|Q-D-|2'),
			array('id' => 2, 'text' => $this->words(10), 'choice1' => 'On|Q-D-|3'),
			array('id' => 3, 'text' => $this->words(10), 'choice1' => 'Back|Q-D-|2'),
		);
		$m = $this->measure($rows);
		$this->assertSame(0, $m['endings']);
		$this->assertSame($m['words_total'], $m['words_play']);
		$this->assertSame('Looping', choosology_story_metrics_labels($m['words_total'], $m['words_play'], 0)['shape']);
	}

	public function testMeasuringIsRepeatable(): void
	{
		$rows = array(
			array('id' => 1, 'text' => $this->words(10), 'choice1' => 'A|Q-D-|2', 'choice2' => 'B|Q-D-|3'),
			array('id' => 2, 'text' => $this->words(300), 'choice1' => 'C|Q-D-|4', 'choice2' => 'D|Q-D-|5'),
			array('id' => 3, 'text' => $this->words(20)),
			array('id' => 4, 'text' => $this->words(40)),
			array('id' => 5, 'text' => $this->words(900)),
		);
		$this->assertSame($this->measure($rows), $this->measure($rows));
	}

	public function testLabelsFollowTheBands(): void
	{
		$this->assertSame(array('length' => '', 'shape' => '', 'minutes' => 0.0), choosology_story_metrics_labels(0, 0, 0));
		$this->assertSame('< 3 min', choosology_story_metrics_labels(200, 100, 3)['length']);
		$this->assertSame('< 3 min', choosology_story_metrics_labels(1500, 600, 3)['length']);
		$this->assertSame('3–10 min', choosology_story_metrics_labels(5000, 1000, 3)['length']);
		$this->assertSame('10+ min', choosology_story_metrics_labels(9000, 3000, 3)['length']);
		$this->assertSame('Branching', choosology_story_metrics_labels(200, 100, 3)['shape']);
		$this->assertSame('Wide', choosology_story_metrics_labels(500, 100, 6)['shape']);
		$this->assertSame('Sprawling', choosology_story_metrics_labels(900, 100, 12)['shape']);
		$this->assertSame('< 3 min · Wide', choosology_story_metrics_text(array('read_words_total' => 2000, 'read_words_play' => 400, 'read_endings' => 5)));
		$this->assertSame('', choosology_story_metrics_text(array()));
	}

	public function testEachShapeHasAClassicAndAPixelIcon(): void
	{
		foreach (array('Linear', 'Branching', 'Wide', 'Sprawling', 'Looping') as $shape) {
			$classic = choosology_story_shape_icon_svg($shape, 'classic');
			$lite = choosology_story_shape_icon_svg($shape, 'lite');
			$this->assertStringContainsString('aria-hidden="true"', $classic, $shape);
			$this->assertStringContainsString('viewBox="0 0 24 24"', $classic, $shape);
			$this->assertStringContainsString('viewBox="0 0 12 12"', $lite, $shape);
			$this->assertStringContainsString('crispEdges', $lite, $shape);
		}
		$this->assertSame('', choosology_story_shape_icon_svg('Nonsense', 'classic'));
		/* The looping icons have no arrowhead: a plain ring with three dots, and a rounded pixel ring. */
		$this->assertStringNotContainsString('<path', choosology_story_shape_icon_svg('Looping', 'classic'));
		$this->assertStringNotContainsString('M2 2', choosology_story_shape_icon_svg('Looping', 'lite'));
	}

	public function testHtmlKeepsTheShapeWordBesideTheIcon(): void
	{
		$adv = array('read_words_total' => 2000, 'read_words_play' => 400, 'read_endings' => 5);
		$html = choosology_story_metrics_html($adv, 'lite');
		$this->assertStringStartsWith('&lt; 3 min · <span class="story-shape"><svg', $html);
		$this->assertStringEndsWith('</svg>Wide</span>', $html);
		$this->assertSame('', choosology_story_metrics_html(array(), 'classic'));
	}
}
