<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/choice-blind.php';

final class ChoiceBlindTest extends TestCase
{
	public function testBlindIsOnUnlessTheAuthorTurnedItOff(): void
	{
		$this->assertTrue(choosology_choice_blind_on(array()));
		$this->assertTrue(choosology_choice_blind_on(array('choice_blind' => null)));
		$this->assertTrue(choosology_choice_blind_on(array('choice_blind' => '1')));
		$this->assertFalse(choosology_choice_blind_on(array('choice_blind' => '0')));
		$this->assertFalse(choosology_choice_blind_on(array('choice_blind' => 0)));
	}

	public function testSettingsSaveTheOptionAndDefaultToOn(): void
	{
		$save = file_get_contents(CHOOSOLOGY_ROOT . '/lib/experiment-save.php');
		$this->assertIsString($save);
		$this->assertStringContainsString("'choice_blind' => \$choiceBlind", $save);
		$this->assertStringContainsString("array_key_exists('choice_blind', \$data) ? (empty(\$data['choice_blind']) ? 0 : 1) : 1", $save);
		$modal = file_get_contents(CHOOSOLOGY_ROOT . '/vised/advsettings.php');
		$this->assertIsString($modal);
		$this->assertStringContainsString('id="as_choice_blind"', $modal);
		$this->assertStringNotContainsString('as_structure', $modal);
	}
}
