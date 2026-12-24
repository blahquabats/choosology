<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Screen editor: "Choice to a new screen" (lib/screen-choice-add.php). */
final class ScreenChoiceAddTest extends TestCase
{
	public function testLabelsAreCleanedAndTheScreenNameDefaultsToTheChoice(): void
	{
		$r = choosology_add_choice_clean('  Open <b>the</b> door<script>x()</script>|Q-D-|9 ', '');
		$this->assertTrue($r['ok']);
		$this->assertSame('Open <b>the</b> door9', $r['label']);
		$this->assertSame('Open the door9', $r['name']);
		$this->assertSame('The <hall>', choosology_plain_text(choosology_add_choice_clean('Go', ' The <hall> ')['name']), 'a name is plain text, as typed');
		$this->assertSame(60, mb_strlen(choosology_add_choice_clean('Go', str_repeat('n', 80))['name']));
		$empty = choosology_add_choice_clean(' <p>&nbsp;</p> ', 'x');
		$this->assertFalse($empty['ok']);
		$this->assertSame('label', $empty['field']);
		$this->assertFalse(choosology_add_choice_clean(str_repeat('a', 201), '')['ok']);
	}

	public function testFirstFreeSlotAndPosition(): void
	{
		$screen = array('xpos' => 100, 'ypos' => 50, 'choice1' => 'A|Q-D-|2', 'choice2' => '', 'choice3' => 'B|Q-D-|3');
		$this->assertSame(2, choosology_first_free_choice_slot($screen));
		$full = array();
		for ($c = 1; $c <= 8; $c++) {
			$full['choice' . $c] = 'x|Q-D-|' . $c;
		}
		$this->assertSame(0, choosology_first_free_choice_slot($full));
		$this->assertSame(array(328, 164), choosology_add_choice_position($screen, 2));
		$this->assertSame(array(400, 90), choosology_add_choice_position($screen, 2, '400', 90));
		$this->assertSame(array(0, 20000), choosology_add_choice_position($screen, 2, -5, 99999));
	}

	public function testTryDraftAddsAScreenAndChoiceUpToTheCap(): void
	{
		$draft = choosology_try_draft_blank();
		$r = choosology_try_add_choice_screen($draft, '1', 'Go left', 'Left corridor', 500, 120);
		$this->assertTrue($r['ok']);
		$this->assertSame('2', $r['screen_id']);
		$this->assertSame(1, $r['slot']);
		$this->assertSame('Go left|Q-D-|2', $r['draft']['screens']['1']['choice1']);
		$this->assertSame('Left corridor', $r['draft']['screens']['2']['name']);
		$this->assertSame('500', $r['draft']['screens']['2']['xpos']);
		$this->assertSame(3, $r['draft']['next_id']);
		$this->assertFalse(choosology_try_add_choice_screen($draft, '9', 'Go', '')['ok'], 'unknown screen');
		$d = $draft;
		for ($i = 0; $i < choosology_try_screen_cap() - 1; $i++) {
			$step = choosology_try_add_choice_screen($d, '1', 'Way ' . $i, '');
			$this->assertTrue($step['ok'], "screen $i");
			$d = $step['draft'];
		}
		$capped = choosology_try_add_choice_screen($d, '1', 'One more', '');
		$this->assertFalse($capped['ok']);
		$this->assertSame(1, $capped['account']);
	}

	public function testEditorOffersItAndBothEndpointsUseTheHelper(): void
	{
		$editor = (string) file_get_contents(CHOOSOLOGY_ROOT . '/vised/screeneditor.php');
		$this->assertStringContainsString('id="addchoice_open"', $editor);
		$this->assertStringContainsString('count($choices) < 8', $editor);
		$this->assertStringContainsString('choosology_add_choice_screen(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/addchoicescreen.php'));
		$this->assertStringContainsString('choosology_try_add_choice_screen(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/trydraft.php'));
		$js = (string) file_get_contents(CHOOSOLOGY_ROOT . '/scripts/screen-editor.js');
		$this->assertStringContainsString('autosave.flushIfDirty', $js, 'the screen saves before the choice is added');
		$this->assertStringContainsString('root.nextSlot(key)', $js, 'placed like the graph places new screens');
	}
}
