<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/try-draft-save.php';

final class TryDraftSaveTest extends TestCase
{
	protected function tearDown(): void
	{
		unset($_SESSION['user'], $_SESSION['choosology_try_draft']);
	}

	public function testBlankDraftHasNoWork(): void
	{
		$this->assertFalse(choosology_try_draft_has_work(choosology_try_draft_blank()));
	}

	public function testEditedStartScreenCountsAsWork(): void
	{
		$draft = choosology_try_draft_blank();
		$saved = choosology_try_save_screen($draft, '1', 'Start', 'Once upon a time');
		$this->assertTrue(choosology_try_draft_has_work($saved['draft']));
	}

	public function testSecondScreenCountsAsWorkUnlessDeleted(): void
	{
		$draft = choosology_try_draft_blank();
		$draft['screens']['2'] = choosology_try_blank_screen('2', 'Next', 10, 10);
		$this->assertTrue(choosology_try_draft_has_work($draft));
		$draft['screens']['2']['deleted'] = '1';
		$this->assertFalse(choosology_try_draft_has_work($draft));
	}

	public function testSessionDraftOnlyReturnedWithWork(): void
	{
		$_SESSION['choosology_try_draft'] = choosology_try_draft_blank();
		$this->assertNull(choosology_try_session_draft_with_work());
		$_SESSION['choosology_try_draft']['screens']['1']['edited'] = '2026-12-12 10:00:00';
		$this->assertIsArray(choosology_try_session_draft_with_work());
	}

	public function testRemapChoicePointsAtNewScreenIds(): void
	{
		$map = array('1' => 501, '2' => 502);
		$this->assertSame('Go north|Q-D-|502', choosology_try_draft_remap_choice('Go north|Q-D-|2', $map));
		$this->assertSame('Fish &amp; chips|Q-D-|501', choosology_try_draft_remap_choice('Fish &amp; chips|Q-D-|1', $map));
	}

	public function testRemapChoiceDropsMissingTargetsAndEmptyLabels(): void
	{
		$map = array('1' => 501);
		$this->assertSame('', choosology_try_draft_remap_choice('Gone|Q-D-|7', $map));
		$this->assertSame('', choosology_try_draft_remap_choice('|Q-D-|1', $map));
		$this->assertSame('', choosology_try_draft_remap_choice('', $map));
		$this->assertSame('', choosology_try_draft_remap_choice('No target', $map));
	}

	public function testWordCountIgnoresMarkup(): void
	{
		$this->assertSame(4, choosology_try_draft_word_count('<p>The cave is&nbsp;dark.</p>'));
		$this->assertSame(0, choosology_try_draft_word_count('<p> </p>'));
	}
}
