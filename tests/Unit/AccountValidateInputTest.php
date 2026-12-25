<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * choosology_account_validate_input(): shared by Classic (ajax/saveaccount.php) and Lite (lite/account.php).
 */
final class AccountValidateInputTest extends TestCase
{
	private function stored(string $password = 'secret1'): string
	{
		return choosology_legacy_password_hash($password);
	}

	public function testMissingKeysLeaveSettingsUnchanged(): void
	{
		$v = choosology_account_validate_input(array('date_format' => 'dmy'), $this->stored());
		$this->assertTrue($v['ok']);
		$this->assertSame('dmy', $v['date_format']);
		$this->assertNull($v['about']);
		$this->assertNull($v['pic']);
		$this->assertNull($v['view_restricted']);
		$this->assertNull($v['guide_enabled']);
		$this->assertNull($v['ui_mode']);
		$this->assertNull($v['new_pass_hash']);
	}

	public function testFormStyleCheckboxValues(): void
	{
		$off = choosology_account_validate_input(array('view_restricted' => '0', 'guide_enabled' => '0'), $this->stored());
		$this->assertSame(0, $off['view_restricted']);
		$this->assertSame(0, $off['guide_enabled']);
		$on = choosology_account_validate_input(array('view_restricted' => '1', 'guide_enabled' => '1'), $this->stored());
		$this->assertSame(1, $on['view_restricted']);
		$this->assertSame(1, $on['guide_enabled']);
	}

	public function testPicAndUiNormalization(): void
	{
		$v = choosology_account_validate_input(array('pic' => '', 'ui_mode' => 'LITE'), $this->stored());
		$this->assertSame('0', $v['pic']);
		$this->assertSame('lite', $v['ui_mode']);
		$v = choosology_account_validate_input(array('pic' => '042', 'ui_mode' => 'anything'), $this->stored());
		$this->assertSame('42', $v['pic']);
		$this->assertSame('classic', $v['ui_mode']);
		$bad = choosology_account_validate_input(array('pic' => '12; DROP'), $this->stored());
		$this->assertFalse($bad['ok']);
	}

	public function testBioIsSanitizedAndLimited(): void
	{
		$v = choosology_account_validate_input(array('about' => '<p onclick="x()">Hi <script>alert(1)</script><b>there</b></p>'), $this->stored());
		$this->assertTrue($v['ok']);
		$this->assertStringNotContainsString('script', $v['about']);
		$this->assertStringNotContainsString('onclick', $v['about']);
		$this->assertStringContainsString('<b>there</b>', $v['about']);
		$long = choosology_account_validate_input(array('about' => str_repeat('a', 401)), $this->stored());
		$this->assertFalse($long['ok']);
	}

	public function testPasswordChangeRules(): void
	{
		$partial = choosology_account_validate_input(array('new_password' => 'newpass1'), $this->stored());
		$this->assertFalse($partial['ok']);
		$mismatch = choosology_account_validate_input(array('current_password' => 'secret1', 'new_password' => 'newpass1', 'confirm_password' => 'other'), $this->stored());
		$this->assertFalse($mismatch['ok']);
		$short = choosology_account_validate_input(array('current_password' => 'secret1', 'new_password' => 'abc', 'confirm_password' => 'abc'), $this->stored());
		$this->assertFalse($short['ok']);
		$wrong = choosology_account_validate_input(array('current_password' => 'nope', 'new_password' => 'newpass1', 'confirm_password' => 'newpass1'), $this->stored());
		$this->assertSame('Current password is incorrect.', $wrong['error']);
		$ok = choosology_account_validate_input(array('current_password' => 'secret1', 'new_password' => 'newpass1', 'confirm_password' => 'newpass1'), $this->stored());
		$this->assertTrue($ok['ok']);
		$this->assertStringStartsWith('$', $ok['new_pass_hash']);
		$this->assertTrue(password_verify('newpass1', $ok['new_pass_hash']));
	}

	public function testEmptyPasswordFieldsKeepPassword(): void
	{
		$v = choosology_account_validate_input(array('current_password' => '', 'new_password' => '', 'confirm_password' => ''), $this->stored());
		$this->assertTrue($v['ok']);
		$this->assertNull($v['new_pass_hash']);
	}

	public function testClipboardAutoOpenSetting(): void
	{
		$this->assertSame(0, choosology_account_validate_input(array('clipboard_auto' => '0'), $this->stored())['clipboard_auto']);
		$this->assertSame(1, choosology_account_validate_input(array('clipboard_auto' => '1'), $this->stored())['clipboard_auto']);
		$this->assertNull(choosology_account_validate_input(array('about' => 'Hi'), $this->stored())['clipboard_auto']);
	}
}
