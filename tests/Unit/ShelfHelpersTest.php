<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/shelf-helpers.php';

/** My Experiments' bookshelf: thickness, colours and orders (lib/shelf-helpers.php). */
final class ShelfHelpersTest extends TestCase
{
	private static function hue(string $hex): float
	{
		return choosology_rgb_hsl(choosology_hex_rgb($hex))[0];
	}

	public function testLongerExperimentsMakeNoticeablyThickerBinders(): void
	{
		$widths = array_map('choosology_shelf_width', array(0, 100, 500, 1500, 5000));
		foreach (array_slice($widths, 1) as $i => $w) {
			$this->assertGreaterThanOrEqual($widths[$i] + 10, $w);
		}
		$this->assertGreaterThan($widths[4], choosology_shelf_width(20000));
		$this->assertSame(CHOOSOLOGY_SHELF_MAX_WIDTH, choosology_shelf_width(1000000));
		$this->assertSame(1, choosology_shelf_lettering($widths[0])['lines']);
	}

	public function testWordsCountTextAndChoiceLabelsOfLiveScreens(): void
	{
		$rows = array(
			array('text' => '<p>One two</p><p>three</p>', 'choice1' => 'Go <b>on</b>|Q-D-|12', 'deleted' => '0'),
			array('text' => 'Not reachable yet', 'choice1' => null),
			array('text' => 'gone gone', 'deleted' => '1'),
		);
		$this->assertSame(8, choosology_story_words($rows));
	}

	public function testSpineTakesTheExperimentsColour(): void
	{
		$this->assertEqualsWithDelta(220, self::hue(choosology_shelf_colors('#FFFFFF', '#CCDDFF', '#9999CC')['spine']), 5);
		$red = choosology_shelf_colors('#120000', '#B00000', '#FFF703');
		$this->assertEqualsWithDelta(0, self::hue($red['spine']), 3, 'the panel counts for more than its thin border');
		$this->assertSame('#fff703', $red['band']);
		$this->assertEqualsWithDelta(233, self::hue(choosology_shelf_colors('#0F2FFF', '#CDCDCD', '#818181')['spine']), 5, 'a colourful page behind a grey panel');
		$this->assertSame('#333333', choosology_shelf_colors('#ffffff', '#ffffff', '#000000')['spine']);
		/* Whatever the colours, the spine is dark enough to stand out from its cream label. */
		foreach (array('#ffffff', '#fffb91', '#ffff00', '#000000', '', 'red') as $c) {
			$spine = choosology_shelf_colors($c, $c, $c)['spine'];
			$this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $spine);
			$this->assertLessThan(0.45, choosology_rgb_luminance(choosology_hex_rgb($spine)), $c);
		}
	}

	public function testAPickedColourIsUsedAsItIs(): void
	{
		$picked = choosology_shelf_colors('#FFFFFF', '#CCDDFF', '#9999CC', '#F0E0FF');
		$this->assertSame('#f0e0ff', $picked['spine']);
		$this->assertEqualsWithDelta(270, $picked['sort'], 6, 'sorted by the colour it shows');
		$this->assertSame(choosology_shelf_colors('#FFFFFF', '#CCDDFF', '#9999CC'), choosology_shelf_colors('#FFFFFF', '#CCDDFF', '#9999CC', ''));
		$this->assertGreaterThan(1000, choosology_shelf_colors('#0000ff', '#0000ff', '#0000ff', '#2b2b2b')['sort']);
		foreach (CHOOSOLOGY_SHELF_PALETTE as $key => $hex) {
			$this->assertNotSame($key, choosology_shelf_palette_label($key), 'has a name');
		}
	}

	public function testEveryOrder(): void
	{
		$b = static function (int $id, string $title, float $color, ?int $pos): array {
			return array('id' => $id, 'title' => $title, 'color' => $color, 'pos' => $pos);
		};
		$ranks = choosology_shelf_ranks(array($b(5, 'cave 10', 1000.3, null), $b(3, 'Cave 9', 220, 1), $b(4, 'Attic', 10, 0)));
		$ids = static function (string $sort) use ($ranks): array {
			$r = array_combine(array_keys($ranks), array_column($ranks, $sort));
			asort($r);
			return array_keys($r);
		};
		$this->assertSame(array(5, 3, 4), $ids('edited'));
		$this->assertSame(array(4, 3, 5), $ids('color'), 'greys last');
		$this->assertSame(array(4, 3, 5), $ids('title'), 'any case, numbers by value');
		$this->assertSame(array(5, 4, 3), $ids('hand'), 'one that was never placed comes first');
	}

	/** Every route that saves an experiment keeps its word count; the pages that show it never count. */
	public function testWordCountIsKeptWhereExperimentsAreSaved(): void
	{
		$src = static function (string $f): string { return (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $f); };
		foreach (array('lib/graph-save.php', 'lib/screen-save.php', 'lib/structure-templates.php', 'lib/screen-choice-add.php') as $f) {
			$this->assertStringContainsString('choosology_adv_touch_edited($db', $src($f), $f);
		}
		foreach (array('lib/clipboard-helpers.php', 'lib/experiment-save.php', 'lib/try-draft-save.php') as $f) {
			$this->assertStringContainsString('choosology_story_words_update($db', $src($f), $f);
		}
		foreach (array('mystuff/experiments.php', 'lib/shelf-helpers.php', 'mystuff/results.php') as $f) {
			$this->assertDoesNotMatchRegularExpression('/choosology_story_(text_words|words)\(/', $src($f), $f);
		}
	}
}
