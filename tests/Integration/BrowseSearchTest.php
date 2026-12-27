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

	private function ask(array $post, string $before = ''): string
	{
		$code = $before . '$_SERVER["REQUEST_METHOD"] = "POST"; $_SERVER["HTTP_HOST"] = "127.0.0.1"; $_POST = json_decode($argv[1], true); chdir($argv[2]); require "searchadv.php";';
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
	public function testOwnCardsHaveEditAndNoDelete(): void
	{
		$code = 'chdir($argv[1]); $_SERVER["HTTP_HOST"] = "127.0.0.1"; require "connect.php"; require_once "auxfuncs.php"; $id = (int) choosology_db_value($db, "SELECT MIN(id) FROM advs");
			$card = choosology_story_cards_by_id($db, array($id))[0]; echo buildMiniFlag($card, "testuser", true), "!@!@!", buildMiniFlag($card, "adminuser2", true);';
		list($mine, $theirs) = explode('!@!@!', (string) shell_exec('CHOOSOLOGY_DB_DATABASE=choosology_test ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(CHOOSOLOGY_ROOT)));
		$this->assertStringContainsString('editadvbutton', $mine);
		$this->assertStringContainsString('miniflag', $theirs);
		$this->assertStringNotContainsString('editadvbutton', $theirs);
		$this->assertStringNotContainsString('delete', $mine);
	}

	/** Ratings and pictures are looked up for the whole list: 12 cards cost what 3 do. */
	public function testMoreCardsCostNoMoreQueries(): void
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_db_exec($db, "INSERT INTO pics (id, filename, imagename, cat, size, uploaded, user, type) VALUES (99001, 'missing.png', 'x', '', 'static', NOW(), '&everyone', 'image/png')");
		choosology_db_exec($db, 'UPDATE advs SET pic = 99001 + (id % 4)');
		choosology_db_exec($db, "INSERT INTO ratings (adv, who, rating, screen, owner) SELECT id, 'adminuser2', 4, 1, user FROM advs WHERE id % 2 = 0");
		choosology_db_exec($db, "UPDATE advs SET rating = IF(id % 2 = 0, '4', 'NA')");
		$asked = array();
		foreach (array('rp', 'gs') as $which) {
			foreach (array(1, 4) as $limit) {
				$html = $this->ask(array('which' => $which, 'limit' => $limit), 'register_shutdown_function(function () { echo "QUERIES:", mysqli_fetch_row(mysqli_query($GLOBALS["db"], "SHOW SESSION STATUS LIKE \'Questions\'"))[1]; });');
				$this->assertMatchesRegularExpression('/QUERIES:\d+$/', $html);
				$asked[$which][$limit] = array(count($this->ids($html)), (int) substr($html, strpos($html, 'QUERIES:') + 8));
			}
			$this->assertGreaterThan($asked[$which][1][0], $asked[$which][4][0], 'more cards');
			$this->assertSame($asked[$which][1][1], $asked[$which][4][1], 'the same number of queries');
		}
		choosology_db_exec($db, 'DELETE FROM pics WHERE id = 99001');
	}

	/** The rating on a card is worked out from readers' ratings, and an outdated stored one is corrected. */
	public function testCardsShowEachStorysOwnRating(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$ids = array_map('intval', array_column(choosology_db_all($db, 'SELECT id FROM advs ORDER BY id LIMIT 3'), 'id'));
		foreach (array(array($ids[0], 'adminuser2', 5, null), array($ids[0], '', 2, str_repeat('a', 32)), array($ids[0], 'testuser', 1, null), array($ids[1], 'adminuser2', 2, null)) as $r) {
			choosology_db_exec($db, "INSERT INTO ratings (adv, who, rating, screen, owner, anon_key) VALUES (?, ?, ?, 1, 'testuser', ?)", $r);
		}
		$all = choosology_rating_summaries($db, $ids);
		$this->assertSame($ids, array_keys($all));
		foreach ($ids as $id) {
			$this->assertSame(choosology_rating_summary($db, $id), $all[$id]);
		}
		$this->assertSame(array(2, 4.0), array($all[$ids[0]]['count'], $all[$ids[0]]['average']), "the author's own never counts");
		$this->assertSame(0, $all[$ids[2]]['count']);
		$this->assertSame(array($ids[0] => 5, $ids[1] => 2), choosology_rating_mine_all($db, 'adminuser2', $ids));
		$this->assertSame(array(), choosology_rating_summaries($db, array()));
		choosology_db_exec($db, "UPDATE advs SET rating = '1.5' WHERE id = ?", array($ids[2]));
		$this->ask(array('which' => 're', 'limit' => 20));
		$this->assertSame(array('4', '2', 'NA'), array_column(choosology_db_all($db, 'SELECT rating FROM advs WHERE id IN (' . implode(',', $ids) . ') ORDER BY id'), 'rating'));
	}

	public function testCardsByIdKeepTheirOrderAndPrivateOnesStayTheAuthors(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$code = 'chdir($argv[1]); $_SERVER["HTTP_HOST"] = "127.0.0.1"; require "connect.php"; require_once "auxfuncs.php";
			foreach (choosology_story_cards_by_id($db, json_decode($argv[2])) as $card) echo "[", buildMiniFlag($card, $argv[3]), "]";';
		$ids = array_map('intval', array_column(choosology_db_all($db, 'SELECT id FROM advs ORDER BY id LIMIT 3'), 'id'));
		choosology_db_exec($db, "UPDATE advs SET avail = 'none' WHERE id = ?", array($ids[1]));
		$order = array($ids[2], $ids[1], 0, 99999999, $ids[0], $ids[2]);
		$seen = fn(string $who): array => $this->ids((string) shell_exec('CHOOSOLOGY_DB_DATABASE=choosology_test ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(CHOOSOLOGY_ROOT) . ' ' . escapeshellarg((string) json_encode($order)) . ' ' . escapeshellarg($who)));
		$this->assertSame(array((string) $ids[2], (string) $ids[1], (string) $ids[0]), $seen('testuser'));
		$this->assertSame(array((string) $ids[2], (string) $ids[0]), $seen('adminuser2'));
	}

	public function testAFeaturedCardsAuthorLinksToTheirProfile(): void
	{
		$code = 'chdir($argv[1]); $_SERVER["HTTP_HOST"] = "127.0.0.1"; require "connect.php"; require_once "auxfuncs.php"; $_SESSION["user"] = $argv[2];
			echo buildAdvFlag(choosology_story_cards_by_id($db, array((int) choosology_db_value($db, "SELECT MIN(id) FROM advs")))[0], "");';
		$card = static fn(string $who): string => (string) shell_exec('CHOOSOLOGY_DB_DATABASE=choosology_test ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(CHOOSOLOGY_ROOT) . ' ' . escapeshellarg($who));
		$this->assertStringNotContainsString('#/author/', $card(''));
		$card = $card('adminuser');
		$this->assertStringContainsString('<a class="link" href="#/author/testuser">testuser</a>', $card);
		$this->assertStringNotContainsString('#/mystuff', $card);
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
