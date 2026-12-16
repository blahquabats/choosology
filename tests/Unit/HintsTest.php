<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/hints.php';
require_once CHOOSOLOGY_ROOT . '/lib/story-metrics.php';

final class HintsTest extends TestCase
{
	public function testHintWrapsTheTermAndCanBeFocusedForTapping(): void
	{
		$html = choosology_hint_html('A <short> line.', 'experiments');
		$this->assertStringStartsWith('<span class="hint" tabindex="0">experiments<span class="hint-mark" aria-hidden="true">?</span>', $html);
		$this->assertStringContainsString('role="tooltip">A &lt;short&gt; line.</span>', $html);
	}

	public function testBareAndRightAlignedVariants(): void
	{
		$this->assertStringContainsString('class="hint hint--bare hint--right"', choosology_hint_html('x', '', 'right'));
	}

	public function testKnownTermsHaveTextAndUnknownOnesFallBackToTheTerm(): void
	{
		foreach (array('experiments', 'choosologists', 'lab_access', 'datascrip', 'end_node') as $key) {
			$this->assertNotSame('', choosology_hint_text($key), $key);
		}
		$this->assertSame('plain', choosology_hint('nope', 'plain'));
	}

	public function testStoryLabelHintExplainsLengthAndShape(): void
	{
		$text = choosology_story_metrics_hint_text(array('read_words_total' => 2000, 'read_words_play' => 400, 'read_endings' => 5));
		$this->assertSame('One playthrough takes under 3 minutes. Wide: many paths; it takes several readings to see everything.', $text);
		$this->assertSame('', choosology_story_metrics_hint_text(array()));
	}

	public function testSignedInMembersSeeThePlainTermWithoutHints(): void
	{
		$saved = $_SESSION ?? null;
		$_SESSION = array('user' => 'Ada');
		$this->assertFalse(choosology_hints_enabled());
		$this->assertSame('experiments', choosology_hint_html('A line.', 'experiments'));
		$this->assertSame('', choosology_hint_html('A line.'));
		$this->assertSame('Choosologists', choosology_hint('choosologists', 'Choosologists'));
		$_SESSION = array();
		$this->assertTrue(choosology_hints_enabled());
		$this->assertStringContainsString('class="hint-mark"', choosology_hint_html('A line.', 'experiments'));
		$_SESSION = $saved;
	}
}
