<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/lib/rating-helpers.php';

/**
 * "From the Archives" lists stories no reader has rated, whatever advs.rating says.
 */
final class ArchivesIntegrationTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		choosology_rating_ensure_schema($this->db);
	}

	protected function tearDown(): void
	{
		if (isset($this->db)) {
			ChoosologyTestDb::resetFixtures();
		}
	}

	private function makeStory(string $title, string $storedRating): int
	{
		$t = mysqli_real_escape_string($this->db, $title);
		$r = mysqli_real_escape_string($this->db, $storedRating);
		mysqli_query(
			$this->db,
			"INSERT INTO advs (user, created, title, status, edited, avail, pass, font, titlefont, bg, box, borderwidth, usesimplestyling, totalwordcount, titlestyle, textstyle, linkstyle, rating)
			 VALUES ('testuser', NOW(), '$t', '0', NOW(), 'public', '', 'Arial', 'Arial', '#ffffff', '#ccddff', 2, 1, 0, '', '', '', '$r')"
		);
		return (int) mysqli_insert_id($this->db);
	}

	private function rate(int $adv, string $who, int $stars): void
	{
		mysqli_query($this->db, "INSERT INTO ratings (adv, owner, who, rating, screen) VALUES ($adv, 'testuser', '" . mysqli_real_escape_string($this->db, $who) . "', $stars, 0)");
	}

	/** @return list<int> */
	private function archiveIds(): array
	{
		$rows = choosology_db_all($this->db, 'SELECT a.id FROM advs a WHERE ' . choosology_archives_sql('a') . ' ORDER BY a.id');
		return array_map('intval', array_column($rows, 'id'));
	}

	public function testUnratedStoriesAreAlwaysInTheArchives(): void
	{
		$neverRated = $this->makeStory('Never rated', 'NA');
		$blankRating = $this->makeStory('Blank stored rating', '');
		$staleRating = $this->makeStory('Stale stored rating', '4');
		$selfRated = $this->makeStory('Only the author rated', '5');
		$this->rate($selfRated, 'testuser', 5);
		$readerRated = $this->makeStory('A reader rated', '3');
		$this->rate($readerRated, 'adminuser', 3);
		$anonRated = $this->makeStory('A visitor rated', '4');
		$this->rate($anonRated, '', 4);

		$ids = $this->archiveIds();
		$this->assertSame(array($neverRated, $blankRating, $staleRating, $selfRated), $ids);
	}
}
