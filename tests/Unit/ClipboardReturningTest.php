<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';

/**
 * Clipboard for returning members: checklist clearing, the editor refresher, and the
 * auto-open handshake with the page (scripts/clipboard.js, ajax/clipboard.php).
 */
final class ClipboardReturningTest extends TestCase
{
	public function testChecklistIsClearedOnlyWhenEveryItemIsDismissed(): void
	{
		$this->assertFalse(choosology_clipboard_checklist_cleared(array()));
		$this->assertFalse(choosology_clipboard_checklist_cleared(array(array('dismissed' => true), array('dismissed' => false))));
		$this->assertTrue(choosology_clipboard_checklist_cleared(array(array('dismissed' => true), array('dismissed' => true))));
	}

	public function testClearingTheChecklistEarnsAnIntroductoryDegree(): void
	{
		$catalog = choosology_achievement_catalog();
		$this->assertSame('Orientation Complete', $catalog['orientation_complete']['label']);
		$api = (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/clipboard.php');
		$this->assertStringContainsString("choosology_award_achievement(\$db, \$user, 'orientation_complete')", $api);
	}

	public function testEditorRefresherListsOnlyChangesAfterTheLastVisit(): void
	{
		$all = choosology_editor_changes();
		$this->assertNotEmpty($all);
		$this->assertSame(count($all), count(choosology_editor_changes_since('2020-01-01 00:00:00')));
		$this->assertSame(array(), choosology_editor_changes_since('2099-01-01 00:00:00'));
		$newest = $all[0]['date'];
		foreach (choosology_editor_changes_since($newest . ' 12:00:00') as $text) {
			$this->assertIsString($text);
		}
		$this->assertCount(0, choosology_editor_changes_since($newest . ' 12:00:00'));
	}

	public function testDismissIsASubtleXWithATitle(): void
	{
		$js = (string) file_get_contents(CHOOSOLOGY_ROOT . '/scripts/clipboard.js');
		$this->assertStringContainsString('class="clip-check-x" data-check-dismiss title="\' + esc(T("office.clip.check_dismiss"))', $js);
		$this->assertSame('Dismiss task', t('office.clip.check_dismiss'));
		$this->assertStringNotContainsString('data-check-dismiss>Dismiss</button>', $js);
	}

	public function testAutoOpenIsDecidedByTheServerOncePerVisit(): void
	{
		$js = (string) file_get_contents(CHOOSOLOGY_ROOT . '/scripts/clipboard.js');
		$this->assertStringContainsString('window.CHOOSOLOGY_CLIPBOARD_AUTO', $js);
		$this->assertStringNotContainsString('localStorage', $js);
		$this->assertStringContainsString("window.CHOOSOLOGY_CLIPBOARD_AUTO = <?php", (string) file_get_contents(CHOOSOLOGY_ROOT . '/index.php'));
		$this->assertStringContainsString("\$_SESSION['clipboard_auto_pending'] = 0;", (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/clipboard.php'));
	}
}
