<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Experiment settings and the screen editor: colours that settings choose
 * reach readers, "Automatic" text stays readable, and the server backs the
 * panels' checks. (Panel behaviour: tests/js/editor-panels.test.js.)
 */
final class EditorPanelsTest extends TestCase
{
	public function testReadableColorKeepsTheStorysColourWhileReadable(): void
	{
		$this->assertSame('#000000', choosology_readable_color('#000000', '#ccddff'));
		$this->assertSame('#3333ff', choosology_readable_color('#3333ff', '#ffffff'));
		$this->assertSame('', choosology_readable_color('', '#ccddff'), 'no colour on a light panel: the page black');
		$this->assertSame('#e4e5e8', choosology_readable_color('#000000', '#1f2a3c'), 'black on a dark panel turns light');
		$this->assertSame('#e4e5e8', choosology_readable_color('', '#1f2a3c'));
		$this->assertSame('#000000', choosology_readable_color('#eeeeee', '#ffffff'), 'pale on white turns black');
		$this->assertSame('rgb(1,2,3)', choosology_readable_color('rgb(1,2,3)', '#000'), 'non-hex colours are kept');
	}

	public function testAutomaticColoursApplyOnlyWithoutAnAuthorColour(): void
	{
		$adv = array('box' => '#1f2a3c', 'textstyle' => 'color: #000000;', 'linkstyle' => 'color: #3333ff;', 'textcolor' => '', 'linkcolor' => '');
		$this->assertStringContainsString('color: #e4e5e8', choosology_adv_play_typography_css($adv, 'text'));
		$this->assertStringContainsString('color: #e4e5e8', choosology_adv_play_typography_css($adv, 'choice'));
		$adv['textcolor'] = '#ff0000';
		$this->assertStringContainsString('color: #ff0000', choosology_adv_play_typography_css($adv, 'text'), 'an author colour wins, readable or not');
		$light = array('box' => '#ccddff', 'textstyle' => 'color: #000000;', 'linkstyle' => 'color: #3333ff;');
		$this->assertStringContainsString('color: #000000', choosology_adv_play_typography_css($light, 'text'), 'light panels look as before');
		$this->assertStringContainsString('color: #3333ff', choosology_adv_play_typography_css($light, 'choice'));
	}

	public function testExperimentColoursApplyToEditorMadeScreens(): void
	{
		$made = array('use_defaults' => '1', 'screenbgcolor' => '#ffffff', 'screenboxcolor' => '#ccddff', 'screenbordercolor' => '#9999cc', 'screenborderwidth' => 2);
		$this->assertSame(array('bg' => '', 'box' => '', 'border' => '', 'borderwidth' => null), choosology_screen_own_colors($made));
		$own = array_merge($made, array('use_defaults' => '0', 'screenboxcolor' => '#00ff00'));
		$this->assertSame('#00ff00', choosology_screen_own_colors($own)['box']);
		$this->assertSame(2, choosology_screen_own_colors($own)['borderwidth']);
		$adv = array('bg' => '#223344', 'box' => '#ffeecc', 'border' => '#aa3300', 'borderwidth' => 5);
		$read = choosology_adv_reading_presentation($adv, $made);
		$this->assertStringContainsString('#223344', $read['background']);
		$this->assertStringContainsString('background-color:#ffeecc', $read['panel']);
		foreach (array('view.php', 'ajax/screenajax.php') as $page) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page);
			$this->assertStringContainsString('choosology_screen_own_colors($screen)', $src, $page);
			$this->assertStringNotContainsString("\$screen['screenboxcolor']", $src, "$page reads a screen colour directly");
		}
	}

	public function testServerBacksThePanelChecks(): void
	{
		$save = (string) file_get_contents(CHOOSOLOGY_ROOT . '/ajax/saveadvmeta.php');
		$this->assertStringContainsString("if (\$beginRaw === '' && \$avail !== 'none')", $save, 'sharing needs a starting screen');
		$this->assertStringContainsString("'field' => 'title'", $save);
		$this->assertStringContainsString("'field' => 'begin'", $save);
	}

	public function testPanelsShareOneStylesheetAndKeepBehaviourInScripts(): void
	{
		$css = (string) file_get_contents(CHOOSOLOGY_ROOT . '/style/editor-panels.css');
		foreach (array('.labpanel-head', '.labpanel-section-title', '.labpanel-foot', '.labpanel-btn--primary', '.imgpick') as $sel) {
			$this->assertStringContainsString($sel, $css);
		}
		$this->assertStringNotContainsString('advsettings-', (string) file_get_contents(CHOOSOLOGY_ROOT . '/style/choosology.css'));
		$this->assertStringContainsString('style/editor-panels.css', (string) file_get_contents(CHOOSOLOGY_ROOT . '/index.php'));
		foreach (array('vised/advsettings.php', 'vised/screeneditor.php') as $page) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $page);
			$this->assertStringContainsString('class="labpanel ', $src, $page);
			$this->assertSame(0, preg_match('#<script>|<style#', $src), "$page keeps no inline script or style");
		}
		$vised = (string) file_get_contents(CHOOSOLOGY_ROOT . '/vised.php');
		foreach (array('scripts/editor-panels.js', 'scripts/adv-settings.js', 'scripts/screen-editor.js') as $js) {
			$this->assertStringContainsString($js, $vised);
		}
	}
}
