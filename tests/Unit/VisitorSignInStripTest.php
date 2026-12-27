<?php
declare(strict_types=1);

require_once CHOOSOLOGY_ROOT . '/lib/signin-strip.php';

use PHPUnit\Framework\TestCase;

/**
 * Classic's visitor header: a slim "Visitor · Sign in · Apply for lab access" strip whose
 * sign-in form stays folded away until asked for (index.php + scripts/index.js).
 */
final class VisitorSignInStripTest extends TestCase
{
	private function src(string $file): string
	{
		return (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $file);
	}

	public function testVisitorsGetASlimStripWithTheFormFoldedAway(): void
	{
		$this->assertStringContainsString('echo choosology_signin_strip_html();', $this->src('index.php'));
		$index = choosology_signin_strip_html();
		$this->assertStringContainsString("<span class='msg-login-as'>Visitor</span>", $index);
		$this->assertSame('Visitor', t('auth.strip.visitor'));
		$this->assertStringContainsString("id='visitor_signin' aria-expanded='false' aria-controls='loginbox-inner'", $index);
		$this->assertStringContainsString("<div id='loginbox-inner' class='loginbox-inner loginbox-drop' hidden>", $index);
		/* Apply sits in the strip, Forgot inside the panel; the login fields keep their ids. */
		$this->assertLessThan(strpos($index, "id='loginbox-inner'"), strpos($index, "id='opensignup'"));
		$this->assertGreaterThan(strpos($index, "id='loginbox-inner'"), strpos($index, "id='openforgot'"));
		foreach (array("id='loginuser'", "id='loginpass'", "id='rememberlogin'", "id='loginsubmit'") as $id) {
			$this->assertStringContainsString($id, $index);
		}
		$this->assertStringNotContainsString('loginbox-eyebrow', $index);
		/* A member signed out while writing gets the same form, and nothing about joining. */
		$again = choosology_signin_strip_html(true);
		$this->assertStringContainsString("id='loginpass'", $again);
		$this->assertStringNotContainsString('opensignup', $again);
	}

	public function testPanelOpensFromTheStripAndFromSigninLinks(): void
	{
		$js = $this->src('scripts/index.js');
		$this->assertStringContainsString('function choosologySignInPanel(open, focus)', $js);
		$this->assertStringContainsString('window.choosologyOpenSignIn', $js);
		$this->assertStringContainsString("a[href='#/signin']", $js);
		$this->assertStringContainsString("this.get('#/signin'", $this->src('scripts/routes.js'));
		$this->assertStringContainsString("case 'login.php':\n\t\t\t\$route = '#/signin';", str_replace("\r\n", "\n", $this->src('lite/_bootstrap.php')));
	}

	public function testPanelMatchesTheStripWidth(): void
	{
		$css = str_replace("\r\n", "\n", $this->src('style/choosology.css'));
		$this->assertStringContainsString(".classic-top-cluster > #topbox:has(.visitor-row)\n{\n    position: relative;", $css);
		$this->assertStringContainsString("#loginbox-inner.loginbox-drop\n{\n    position: absolute;\n    top: 100%;\n    left: -1px;\n    right: -1px;", $css);
	}
}
