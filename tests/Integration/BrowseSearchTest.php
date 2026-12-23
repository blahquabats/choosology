<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** searchadv.php, run on the test database in its own process: Browse lists, paging and suggestions. */
final class BrowseSearchTest extends TestCase
{
	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$db = ChoosologyTestDb::mysqli();
		mysqli_query($db, 'DELETE FROM advs');
		for ($i = 1; $i <= 13; $i++) {
			$title = $i === 13 ? "Link's <b>100%</b> Tale" : 'Probe ' . $i;
			$this->assertSame(1, choosology_db_exec($db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, font, titlefont, bg, box, borderwidth, usesimplestyling, totalwordcount, titlestyle, textstyle, linkstyle, rating)
				VALUES ('testuser', NOW(), ?, '0', NOW(), 'public', '', 'Arial', 'Arial', '#ffffff', '#ccddff', 2, 1, 0, '', '', '', '')", array($title)));
			$adv = choosology_db_insert_id();
			choosology_db_exec($db, "INSERT INTO advscreens (user, title, name, text, created, advused, wordcount) VALUES ('testuser', '', 's', 'Words', NOW(), ?, 1)", array((string) $adv));
			choosology_db_exec($db, 'UPDATE advs SET `begin` = ? WHERE id = ?', array(choosology_db_insert_id(), $adv));
		}
	}

	protected function tearDown(): void
	{
		if (ChoosologyTestDb::available()) {
			mysqli_query(ChoosologyTestDb::mysqli(), 'DELETE FROM advs');
			ChoosologyTestDb::resetFixtures();
		}
	}

	private function ask(array $post): string
	{
		$code = '$_SERVER["REQUEST_METHOD"] = "POST"; $_SERVER["HTTP_HOST"] = "127.0.0.1"; $_POST = json_decode($argv[1], true); chdir($argv[2]); require "searchadv.php";';
		$cmd = 'CHOOSOLOGY_DB_DATABASE=choosology_test ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg((string) json_encode($post)) . ' ' . escapeshellarg(CHOOSOLOGY_ROOT);
		return (string) shell_exec($cmd);
	}

	/** @return list<string> */
	private function ids(string $html): array
	{
		preg_match_all('/data-viewid\s*=\s*"(\d+)"/', $html, $m);
		return $m[1];
	}

	public function testMoreButtonsNeverPointAtHomeAndTheLastResultIsReachable(): void
	{
		$survey = $this->ask(array('which' => 'gs', 'limit' => 4));
		$this->assertSame(3, substr_count($survey, "<button type='button' class='seemore'"));
		$one = $this->ask(array('which' => 'rp', 'limit' => 4, 'page' => 1));
		$two = $this->ask(array('which' => 'rp', 'limit' => 4, 'page' => 2));
		$this->assertStringContainsString("data-which='rp' data-page='2'", $one);
		$this->assertStringContainsString("data-page='1'", $two);
		$this->assertStringNotContainsString("data-page='3'", $two);
		$this->assertCount(13, array_unique(array_merge($this->ids($one), $this->ids($two))));
		foreach (array($survey, $one, $two) as $html) {
			$this->assertDoesNotMatchRegularExpression('/href\s*=\s*[\'"]#[\'"]/', $html, 'a "#" link opens Home');
		}
	}

	/** Browse offers Edit on your own cards; deleting is only in My Experiments. */
	public function testOwnCardsHaveEditAndOnlyMyExperimentsHasDelete(): void
	{
		$code = 'chdir($argv[1]); $_SERVER["HTTP_HOST"] = "127.0.0.1"; require "connect.php"; require_once "auxfuncs.php"; $id = (int) choosology_db_value($db, "SELECT MIN(id) FROM advs");
			foreach (array(array("testuser", false), array("testuser", true), array("adminuser2", true)) as $c) echo buildMiniFlag($id, $c[0], true, $c[1]), "!@!@!";';
		$cards = explode('!@!@!', (string) shell_exec('CHOOSOLOGY_DB_DATABASE=choosology_test ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(CHOOSOLOGY_ROOT)));
		$has = static function (string $html): array { return array(strpos($html, 'editadvbutton') !== false, strpos($html, 'deleteadvbutton') !== false); };
		$this->assertSame(array(true, false), $has($cards[0]));
		$this->assertSame(array(true, true), $has($cards[1]));
		$this->assertSame(array(false, false), $has($cards[2]), 'not theirs');
		$this->assertStringContainsString('buildMiniFlag($r[\'aid\'], $name, true)', (string) file_get_contents(CHOOSOLOGY_ROOT . '/auxfuncs.php'));
		$this->assertSame(2, substr_count((string) file_get_contents(CHOOSOLOGY_ROOT . '/mystuff/experiments.php'), 'buildMiniFlag($adv[\'id\'], $name, 1, true)'));
	}

	public function testTheArchivesShuffleHoldsAcrossColumnsAndPages(): void
	{
		$post = array('which' => 'fa', 'limit' => 4, 'seed' => 4242);
		$first = $this->ids($this->ask($post + array('page' => 1)));
		$all = array_merge($first, $this->ids($this->ask($post + array('page' => 2))));
		$this->assertCount(13, $all);
		$this->assertCount(13, array_unique($all));
		$survey = explode('!@!@!', $this->ask(array('which' => 'gs') + $post));
		$this->assertSame(array_slice($first, 0, 4), $this->ids($survey[2]), 'see more continues the same shuffle');
		$this->assertNotSame($first, $this->ids($this->ask(array('seed' => 7) + $post)));
	}

	public function testSuggestionsLinkToExperimentsAndTreatTheTermAsText(): void
	{
		$many = $this->ask(array('searchval' => 'probe'));
		$this->assertSame(10, substr_count($many, "href='#/view/"));
		$this->assertStringContainsString('data-browse-all', $many);
		$one = $this->ask(array('searchval' => "link's"));
		$this->assertStringContainsString('Link&#039;s 100% Tale', $one);
		$this->assertStringNotContainsString('data-browse-all', $one);
		$this->assertStringContainsString(choosology_i18n_message('browse.browse.no_matches', 'en'), $this->ask(array('searchval' => 'pro%1')));
		/* An old styled title: found by its words, never by its markup. */
		$db = ChoosologyTestDb::mysqli();
		choosology_db_exec($db, "UPDATE advs SET title = ? WHERE title = 'Probe 5'", array('&lt;span style=&quot;color: red&quot;&gt;A &quot;Probe&quot; &amp;amp; I&lt;/span&gt;'));
		$this->assertStringContainsString('A &quot;Probe&quot; &amp; I<', $this->ask(array('searchval' => '"probe" & i')));
		$this->assertStringContainsString(choosology_i18n_message('browse.browse.no_matches', 'en'), $this->ask(array('searchval' => 'span')));
		$this->assertStringContainsString(choosology_i18n_message('browse.browse.no_matches', 'en'), $this->ask(array('searchval' => 'quot')));
		$this->assertStringNotContainsString('Probe', $this->ask(array('searchval' => 'tale')));
		preg_match_all('/>([^<]+)<\/a>/', $this->ask(array('searchval' => 'probe')), $m);
		$this->assertStringStartsWith('Probe', $m[1][0], 'titles that begin with the term come first');
		$found = $this->ask(array('which' => 'as', 'title' => '<i>probe 1', 'limit' => 4));
		$this->assertStringContainsString('&lt;i&gt;probe 1', $found);
		$this->assertCount(4, $this->ids($this->ask(array('which' => 'as', 'title' => 'probe 1', 'limit' => 4))));
	}
}
