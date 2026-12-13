<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/try-draft.php';

/**
 * The editor's Undo brings a deleted screen back by posting it again without
 * the deleted flag. The real save (vised/saveadv.php) and the try-out draft
 * must both treat that as "live again".
 */
final class TryDraftUndoTest extends TestCase
{
	public function testPostingADeletedScreenWithoutTheFlagRestoresIt(): void
	{
		$draft = choosology_try_draft_blank();
		$draft['screens']['2'] = choosology_try_blank_screen('2', 'Cave', 300, 120, 'Dark.');
		$draft['screens']['1']['choice1'] = 'Enter|Q-D-|2';

		$deleted = choosology_try_apply_boxes($draft, array(
			'box_1' => array('title' => 'Start', 'x' => 140, 'y' => 120, 'connections' => array()),
			'box_2' => array('title' => 'Cave', 'x' => 300, 'y' => 120, 'deleted' => 1, 'connections' => array()),
		));
		$this->assertSame('1', $deleted['draft']['screens']['2']['deleted']);

		$restored = choosology_try_apply_boxes($deleted['draft'], array(
			'box_1' => array('title' => 'Start', 'x' => 140, 'y' => 120, 'connections' => array(1 => 'Enter|Q-D-|2')),
			'box_2' => array('title' => 'Cave', 'x' => 300, 'y' => 120, 'connections' => array()),
		));
		$this->assertSame(1, $restored['ok']);
		$this->assertSame('0', $restored['draft']['screens']['2']['deleted']);
		$this->assertSame('Dark.', $restored['draft']['screens']['2']['text']);
		$this->assertSame('Enter|Q-D-|2', $restored['draft']['screens']['1']['choice1']);
	}

	public function testRealSaveClearsTheDeletedFlagForLiveScreens(): void
	{
		$src = file_get_contents(CHOOSOLOGY_ROOT . '/vised/saveadv.php');
		$this->assertIsString($src);
		$this->assertStringContainsString("deleted = '\" . (!empty(\$p['deleted']) ? 1 : 0)", $src);
	}
}
