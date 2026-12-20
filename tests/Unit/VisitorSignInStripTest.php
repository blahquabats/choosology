<?php
declare(strict_types=1);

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
		$index = $this->src('index.php');
		$this->assertStringContainsString("<span class='msg-login-as'>\" . th('auth.strip.visitor') . \"</span>", $index);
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
	}

	public function testPanelOpensFromTheStripAndFromSigninLinks(): void
	{
		$js = $this->src('scripts/index.js');
		$this->assertStringContainsString('function choosologySignInPanel(open, focus)', $js);
		$this->assertStringContainsString('window.choosologyOpenSignIn', $js);
		$this->assertStringContainsString("a[href='#/signin']", $js);
		$this->assertStringContainsString("this.get('#/signin'", $this->src('scripts/routes.js'));
		$home = str_replace("\r\n", "\n", $this->src('home.php'));
		$this->assertStringContainsString("'link_start' => '<a href=\"#/signin\">'", $home);
		$this->assertStringContainsString("'link_start' => '<a href=\"#/mystuff\">'", $home);
		$this->assertSame('{link_start}Sign in{link_end} above for your workstation, or browse {experiments} and lab notes below.', choosology_i18n_message('browse.home.intro_visitor', 'en'));
		$this->assertSame('Your workstation is in {link_start}My Office{link_end}, or browse experiments and lab notes below.', choosology_i18n_message('browse.home.intro_member', 'en'));
		$this->assertStringContainsString("case 'login.php':\n\t\t\t\$route = '#/signin';", str_replace("\r\n", "\n", $this->src('lite/_bootstrap.php')));
	}

	public function testPanelMatchesTheStripWidth(): void
	{
		$css = str_replace("\r\n", "\n", $this->src('style/choosology.css'));
		$this->assertStringContainsString(".classic-top-cluster > #topbox:has(.visitor-row)\n{\n    position: relative;", $css);
		$this->assertStringContainsString("#loginbox-inner.loginbox-drop\n{\n    position: absolute;\n    top: 100%;\n    left: -1px;\n    right: -1px;", $css);
	}
}
