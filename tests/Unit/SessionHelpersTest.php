<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/session-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/html-sanitizer.php';

final class SessionHelpersTest extends TestCase
{
	public function testLocalCopiesKeepPhpsOwnSessionFolder(): void
	{
		$this->assertSame('dev', choosology_env());
		$this->assertSame('', choosology_session_dir());
		$this->assertGreaterThanOrEqual(8, CHOOSOLOGY_SESSION_IDLE_HOURS, 'longer than a writing session with a break in it');
	}

	public function testTheSessionIsPreparedBeforeItStarts(): void
	{
		$php = (string) file_get_contents(CHOOSOLOGY_ROOT . '/connect.php');
		$this->assertLessThan(strpos($php, 'session_start()'), strpos($php, 'choosology_session_prepare()'));
		$this->assertStringContainsString('choosology_session_send_state()', (string) file_get_contents(CHOOSOLOGY_ROOT . '/authent.php'));
	}

	public function testBareLineBreaksInAScreenAreKept(): void
	{
		$this->assertSame("One<br>\nTwo", choosology_screen_line_breaks("One\r\nTwo"));
		$this->assertSame("One<br>\n<br>\nTwo", choosology_screen_line_breaks("One\n\nTwo"));
		$this->assertSame("<div>One</div>\n<div>Two</div>", choosology_screen_line_breaks("<div>One</div>\n<div>Two</div>"));
		$this->assertSame("One<br>\nTwo", choosology_screen_line_breaks("One<br>\nTwo"), 'not doubled');
		$this->assertSame("<p>One\nstill one</p>", choosology_screen_line_breaks("<p>One\nstill one</p>"), 'the editor writes these');
	}
}
