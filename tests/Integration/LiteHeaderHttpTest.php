<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** The top of every Lite page: the account at the top right, places in the menu. */
final class LiteHeaderHttpTest extends TestCase
{
	private string $cookie = '';

	protected function setUp(): void
	{
		ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		choosology_db_exec(ChoosologyTestDb::mysqli(), 'DELETE FROM signin_failures');
	}

	protected function tearDown(): void
	{
		ChoosologyTestDb::resetFixtures();
	}

	private function page(string $path, ?array $fields = null): string
	{
		$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
			'method' => $fields === null ? 'GET' : 'POST',
			'header' => array('Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $this->cookie),
			'content' => http_build_query($fields ?? array()), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
		))));
		foreach ($http_response_header as $h) {
			if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $h, $m)) {
				$this->cookie = $m[1];
			}
		}
		return $body;
	}

	private function part(string $html, string $pattern): string
	{
		$this->assertSame(1, preg_match($pattern, $html, $m), $pattern);
		return $m[0];
	}

	public function testVisitorsSignInAtTheTopAndFindAboutBesideTheDescription(): void
	{
		$home = $this->page('/lite/index.php');
		$this->assertStringContainsString('>Sign in</a>', $this->part($home, '/<p class="lite-userbox">.*?<\/p>/s'));
		$this->assertStringNotContainsString('login.php', $this->part($home, '/<nav class="lite-menubar".*?<\/nav>/s'));
		$this->assertStringContainsString('about.php', $this->part($home, '/<div class="lite-home-hello">.*?<\/div>/s'));
		$this->assertSame(1, substr_count($home, 'about.php'));
		$this->assertSame(1, substr_count($home, 'login.php'));
	}

	/* One main part, one h1 and a way past the menu on every page: what a screen reader finds its way by. */
	public function testEveryPageHasOneMainPartOneHeadingAndAWayPastTheMenu(): void
	{
		$check = function (string $path): void {
			$html = $this->page('/lite/' . $path);
			$this->assertSame(1, preg_match_all('/<main\b/', $html), $path);
			$this->assertSame(1, substr_count($html, '</main>'), $path);
			$this->assertSame(1, preg_match_all('/<h1\b/', $html), $path);
			$this->assertStringContainsString('<a class="lite-skip" href="#main">' . th('common.lite.skip') . '</a>', $html, $path);
			$this->assertStringContainsString('id="main"', $html, $path);
		};
		foreach (array('index.php', 'browse.php', 'news.php', 'about.php', 'terms.php', 'login.php', 'signup.php', 'forgot.php', 'labels.php', 'view.php?id=999999') as $path) {
			$check($path);
		}
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		foreach (array('account.php', 'office.php', 'results.php', 'ledger.php', 'write.php') as $path) {
			$check($path);
		}
		preg_match('/name="token" value="([^"]+)"/', $this->page('/lite/write.php'), $m);
		$this->page('/lite/write.php', array('title' => 'Tide', 'structure' => '', 'token' => $m[1]));
		$story = (array) choosology_db_one(ChoosologyTestDb::mysqli(), 'SELECT id, begin FROM advs ORDER BY id DESC LIMIT 1');
		[$id, $begin] = array((int) $story['id'], (int) $story['begin']);
		foreach (array("view.php?id=$id", "write.php?id=$id", "screen.php?id=$id&screen=$begin", "story-settings.php?id=$id", "story-todos.php?id=$id") as $path) {
			$check($path);
		}
	}

	public function testTheDateFormatIsOnlyChosenInMyAccount(): void
	{
		$this->assertStringNotContainsString('date_format', $this->page('/lite/news.php'));
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$this->assertStringNotContainsString('date_format', $this->page('/lite/ledger.php') . $this->page('/lite/news.php'));
		$this->assertStringContainsString('name="date_format"', $this->page('/lite/account.php'));
	}

	public function testAWrongPasswordIsAnnounced(): void
	{
		$html = $this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'wrong'));
		$this->assertStringContainsString('<p class="lite-error" role="alert">', $html);
	}

	public function testMembersSeeTheirAccountAndTheWayOutThere(): void
	{
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		foreach (array('index.php', 'browse.php') as $path) {
			$html = $this->page('/lite/' . $path);
			$box = $this->part($html, '/<p class="lite-userbox">.*?<\/p>/s');
			foreach (array('<strong>testuser</strong>', 'account.php', '>Sign out</a>') as $part) {
				$this->assertStringContainsString($part, $box);
			}
			$this->assertDoesNotMatchRegularExpression('/<a [^>]*><strong>/', $box, 'the name is only a name');
			$this->assertLessThan(strpos($html, 'lite-menubar'), strpos($html, 'lite-userbox'), 'above the menu');
			$this->assertStringNotContainsString('login.php', $this->part($html, '/<nav class="lite-menubar".*?<\/nav>/s'));
		}
	}

	/** Help: gray where the guide has nothing written; otherwise it starts over, seen, refused or turned off. */
	public function testHelpStartsThePagesTourWhateverHappenedToItBefore(): void
	{
		$help = '/<button type="submit" name="help" value="([^"]*)"( disabled)?>/';
		foreach (array('index.php', 'news.php') as $path) {
			preg_match($help, $this->page('/lite/' . $path), $m);
			$this->assertSame(' disabled', $m[2] ?? '', "$path, a visitor");
		}
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$db = ChoosologyTestDb::mysqli();
		choosology_db_exec($db, "UPDATE users SET guide_enabled = 0 WHERE name = 'testuser'");
		choosology_guide_save_progress($db, 'u:testuser', 'first_login_tour', 'dismissed', '', null);
		$home = $this->page('/lite/index.php');
		$this->assertStringNotContainsString('id="guide_panel"', $home);
		preg_match($help, $home, $m);
		$this->assertSame(array('first_login', ''), array($m[1], $m[2] ?? ''));

		$this->page('/lite/guide.php', array('help' => 'first_login', 'next' => 'index.php'));
		$home = $this->page('/lite/index.php');
		$this->assertStringContainsString('data-interaction="first_login_tour"', $home, 'without scripts: on the page it returns to');
		$answer = array('interaction_key' => 'first_login_tour', 'panel' => '1');
		$next = json_decode($this->page('/lite/guide.php', $answer + array('choice' => 'show_around')), true);
		$this->assertStringContainsString('data-highlight="home"', $next['html'], 'with them: the next step, in place');
		$this->assertSame(array('goto' => '', 'html' => ''), json_decode($this->page('/lite/guide.php', $answer + array('choice' => 'close')), true));
		$this->assertStringNotContainsString('id="guide_panel"', $this->page('/lite/index.php'), 'still turned off');
		$this->assertSame('', json_decode($this->page('/lite/guide.php', array('help' => 'nonsense', 'panel' => '1')), true)['html']);
	}

	public function testAboutSaysWhichLayoutThisIsAndNowhereElseDoes(): void
	{
		$home = $this->page('/lite/index.php');
		$about = $this->part($home, '/<dialog class="lite-about".*?<\/dialog>/s');
		foreach (array(th('common.lite.mode_note'), '1991–' . date('Y'), t('common.lite.about.visitor')) as $part) {
			$this->assertStringContainsString($part, $about);
		}
		$this->assertSame(1, substr_count($home, th('common.lite.mode_note')));
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$this->assertStringContainsString('<br>testuser</p>', $this->part($this->page('/lite/write.php'), '/<dialog class="lite-about".*?<\/dialog>/s'));
	}

	public function testTheXGoesToWhatIsBehindTheWindow(): void
	{
		$x = '/<(a|span) class="lite-x"(?: href="([^"]*)")?/';
		preg_match($x, $this->page('/lite/index.php'), $m);
		$this->assertSame('span', $m[1], 'nothing is behind Home');
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		preg_match('/name="token" value="([^"]+)"/', $this->page('/lite/write.php'), $m);
		$this->page('/lite/write.php', array('title' => 'Tide', 'structure' => '', 'token' => $m[1]));
		$story = (array) choosology_db_one(ChoosologyTestDb::mysqli(), 'SELECT id, begin FROM advs ORDER BY id DESC LIMIT 1');
		foreach (array('about.php' => 'index.php', 'browse.php' => 'index.php', 'write.php' => 'office.php', 'office.php' => 'index.php', 'ledger.php' => 'office.php', 'results.php' => 'office.php', "write.php?id=$story[id]" => 'write.php', "screen.php?id=$story[id]&screen=$story[begin]" => "write.php?id=$story[id]") as $path => $behind) {
			$html = $this->page('/lite/' . $path);
			$this->assertSame(1, preg_match($x, $html, $m), $path);
			$this->assertStringEndsWith('/lite/' . $behind, $m[2], $path);
			$this->assertStringNotContainsString('□', $html);
		}
	}

	public function testMyOfficeHoldsTheLatestExperimentsANewOneAndTheWayToTheRest(): void
	{
		$menu = '/<nav class="lite-menubar".*?<\/nav>/s';
		$this->assertStringNotContainsString('office.php', $this->part($this->page('/lite/index.php'), $menu), 'a visitor has none');
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$db = ChoosologyTestDb::mysqli();
		preg_match('/name="token" value="([^"]+)"/', $this->page('/lite/office.php'), $m);
		for ($i = 1; $i <= 6; $i++) {
			$this->page('/lite/write.php', array('title' => "Tide $i <3 <doors>", 'structure' => '', 'token' => $m[1]));
		}
		$mine = (int) choosology_db_value($db, "SELECT COUNT(*) FROM advs WHERE user = 'testuser' AND avail <> 'removed'");
		$office = $this->page('/lite/office.php');
		$bar = $this->part($office, $menu);
		$this->assertStringContainsString('aria-current="page">My Office</a>', $bar);
		$this->assertStringNotContainsString('ledger.php', $bar);
		$this->assertSame(5, substr_count($this->part($office, '/<ul class="lite-list">.*?<\/ul>/s'), '<li>'));
		$this->assertStringContainsString(th('office.lite.all', array('n' => $mine)), $office);
		foreach (array('results', 'ledger', 'account') as $page) {
			$this->assertMatchesRegularExpression('/class="lite-btn" href="[^"]*' . $page . '\.php"/', $office);
		}
		$results = $this->page('/lite/results.php');
		$this->assertStringContainsString('>Tide 6 &lt;3 &lt;doors&gt;</a>', $results, 'the whole title');
		$this->assertStringContainsString('Tide 6 &lt;3 &lt;doors&gt;', $this->page('/mystuff/results.php?q=doors'), 'in Classic too');
		$this->assertNotNull(choosology_db_one($db, "SELECT 1 AS x FROM user_achievements WHERE uname = 'testuser' AND achievement_key = 'results_analyst'"));
		$this->cookie = '';
		$this->assertStringNotContainsString('lite-office-new', $this->page('/lite/office.php'));
	}

	public function testMyAccountIsMarkedOnItsOwnPages(): void
	{
		$current = '/<a [^>]*aria-current="page"[^>]*>([^<]*)</';
		$this->assertDoesNotMatchRegularExpression($current, $this->page('/lite/labels.php'), 'a visitor has no account to mark');
		$this->page('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		foreach (array('account.php', 'labels.php', 'bulletin.php') as $path) {
			preg_match_all($current, $this->page('/lite/' . $path), $m);
			$this->assertSame(array('My Account'), $m[1], $path);
		}
		preg_match_all($current, $this->page('/lite/browse.php'), $m);
		$this->assertSame(array('Browse'), $m[1]);
	}
}
