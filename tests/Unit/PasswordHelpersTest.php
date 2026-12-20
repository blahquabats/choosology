<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** lib/password-helpers.php and the pure parts of lib/signin-helpers.php. */
final class PasswordHelpersTest extends TestCase
{
	public function testNewHashesVerifyAndAreNotLegacy(): void
	{
		$h = choosology_password_hash('lab coat 7');
		$this->assertStringStartsWith('$', $h);
		$this->assertFalse(choosology_password_is_legacy($h));
		$this->assertTrue(choosology_password_verify('lab coat 7', $h));
		$this->assertFalse(choosology_password_verify('lab coat 8', $h));
		$this->assertFalse(choosology_password_needs_upgrade($h));
	}

	public function testLegacyDigestsStillVerifyAndAskForAnUpgrade(): void
	{
		$old = choosology_legacy_password_hash('secret');
		$this->assertTrue(choosology_password_is_legacy($old));
		$this->assertTrue(choosology_password_verify('secret', $old));
		$this->assertTrue(choosology_password_verify('secret', strtoupper($old)));
		$this->assertFalse(choosology_password_verify('Secret', $old));
		$this->assertTrue(choosology_password_needs_upgrade($old));
	}

	public function testLegacyDigestOfAnEscapedPasswordStillVerifies(): void
	{
		/* Classic sign-in used to hash the password after connect.php escaped it. */
		$typed = "it's \"5\" & <up>";
		$escapedNow = htmlspecialchars(addslashes($typed), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401);
		$escapedPre81 = htmlspecialchars(addslashes($typed), ENT_COMPAT | ENT_HTML401);
		$this->assertTrue(choosology_password_verify($typed, choosology_legacy_password_hash($escapedNow)));
		$this->assertTrue(choosology_password_verify($typed, choosology_legacy_password_hash($escapedPre81)));
		$this->assertTrue(choosology_password_verify($typed, choosology_legacy_password_hash($typed)));
	}

	public function testUnusableValuesNeverVerify(): void
	{
		foreach (array('', '   ', '!removed-0123456789abcdef0123456789abcdef', 'plaintext') as $stored) {
			$this->assertFalse(choosology_password_verify('anything', $stored), $stored);
		}
		$this->assertFalse(choosology_password_verify('', choosology_password_hash('x')));
	}

	public function testLengthRules(): void
	{
		$this->assertSame('', choosology_password_length_error('abcde', 5));
		$this->assertStringContainsString('at least 5', choosology_password_length_error('abcd', 5));
		$this->assertStringContainsString('too long', choosology_password_length_error(str_repeat('a', 73), 5));
		$this->assertSame('', choosology_password_length_error(str_repeat('a', 72), 5));
	}

	public function testThrottleDecision(): void
	{
		$this->assertFalse(choosology_signin_throttle_decision(0, 0));
		$this->assertFalse(choosology_signin_throttle_decision(CHOOSOLOGY_SIGNIN_MAX_PER_ACCOUNT - 1, CHOOSOLOGY_SIGNIN_MAX_PER_IP - 1));
		$this->assertTrue(choosology_signin_throttle_decision(CHOOSOLOGY_SIGNIN_MAX_PER_ACCOUNT, 0));
		$this->assertTrue(choosology_signin_throttle_decision(0, CHOOSOLOGY_SIGNIN_MAX_PER_IP));
	}

	public function testIdentKeyIgnoresCaseAndSpacesAndHidesTheName(): void
	{
		$k = choosology_signin_ident_key(' TestUser ');
		$this->assertSame($k, choosology_signin_ident_key('testuser'));
		$this->assertSame(64, strlen($k));
		$this->assertStringNotContainsString('testuser', $k);
	}

	public function testEverySignInPathUsesTheSharedHelper(): void
	{
		foreach (array('ajax/authentajax.php', 'lite/login.php') as $rel) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $rel);
			$this->assertStringContainsString('choosology_signin_attempt(', $src, $rel);
			$this->assertStringContainsString('choosology_signin_start_session(', $src, $rel);
			$this->assertStringNotContainsString('md5(', $src, $rel);
		}
		$this->assertStringContainsString('choosology_signin_start_session(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/authent.php'));
		$this->assertStringContainsString('choosology_signin_start_session(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/signup-helpers.php'));
		$this->assertStringNotContainsString('md5($sel', (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/signup-helpers.php'));
	}

	public function testEveryPasswordFormUsesTheSameMinimum(): void
	{
		$this->assertSame(6, CHOOSOLOGY_PASSWORD_MIN_BYTES);
		$this->assertSame('', choosology_password_length_error('abcdef'));
		$this->assertStringContainsString('at least 6', choosology_password_length_error('abcde'));
		$stored = choosology_password_hash('secret1');
		$short = choosology_account_validate_input(array('current_password' => 'secret1', 'new_password' => 'abcde', 'confirm_password' => 'abcde'), $stored);
		$this->assertFalse($short['ok']);
		$this->assertStringContainsString('at least 6', (string) $short['error']);
		$ok = choosology_account_validate_input(array('current_password' => 'secret1', 'new_password' => 'abcdef', 'confirm_password' => 'abcdef'), $stored);
		$this->assertTrue($ok['ok']);
		/* Sign-up and the reset link read the same constant rather than a number of their own. */
		$signup = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/signup-helpers.php');
		$this->assertStringContainsString('choosology_password_length_error($pass1)', $signup);
		$reset = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/password-reset-helpers.php');
		$this->assertStringContainsString('strlen($pass1) < CHOOSOLOGY_PASSWORD_MIN_BYTES', $reset);
		$this->assertStringContainsString('minlength="<?php echo CHOOSOLOGY_PASSWORD_MIN_BYTES; ?>"', (string) file_get_contents(CHOOSOLOGY_ROOT . '/resetpass.php'));
	}
}
