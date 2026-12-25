<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/home-helpers.php';

/** The Experiment of the Day only ever comes from what an admin approved, as it was approved. */
final class DailyAdventureTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		$this->db = ChoosologyTestDb::mysqli();
		$this->clear();
		$_SESSION = array();
	}

	protected function tearDown(): void
	{
		$this->clear();
		$_SESSION = array();
	}

	private function clear(): void
	{
		foreach (array('advs', 'advscreens', 'daily_adventures', 'ratings') as $table) {
			choosology_db_exec($this->db, "DELETE FROM $table");
		}
	}

	private function story(string $title, string $avail = 'public', string $user = 'testuser', string $flags = ''): int
	{
		choosology_db_must($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount, content_flags) VALUES (?, NOW(), ?, '0', DATE_SUB(NOW(), INTERVAL 1 DAY), ?, '', 0, ?)", array($user, $title, $avail, $flags));
		$id = choosology_db_insert_id();
		choosology_db_must($this->db, "INSERT INTO advscreens (user, name, text, advused) VALUES (?, 's', 'The other room', ?)", array($user, (string) $id));
		$second = choosology_db_insert_id();
		choosology_db_must($this->db, "INSERT INTO advscreens (user, name, text, advused, choice1) VALUES (?, 's', '<p>A dark room.</p>', ?, ?)", array($user, (string) $id, "Go on <script>x</script>|Q-D-|$second"));
		choosology_db_must($this->db, 'UPDATE advs SET `begin` = ? WHERE id = ?', array(choosology_db_insert_id(), $id));
		return $id;
	}

	private function approve(int $id): void
	{
		$this->assertTrue(choosology_daily_approve($this->db, $id, true)['ok']);
	}

	private function state(int $id): string
	{
		return array_column(choosology_daily_approved($this->db), 'state', 'id')[$id] ?? 'not approved';
	}

	public function testNothingIsShownUnlessSomeoneApprovedIt(): void
	{
		$this->story('Loved by everyone');
		$this->assertNull(choosology_daily_today($this->db));
		$this->assertNull(choosology_home_story($this->db, choosology_daily_today($this->db)));
		$draft = $this->story('Draft', 'none');
		$this->assertFalse(choosology_daily_approve($this->db, $draft, true)['ok']);
		$this->assertFalse(choosology_daily_approve($this->db, 999999, true)['ok']);
		$this->assertFalse(choosology_daily_use_today($this->db, $draft)['ok']);
		$this->assertNull(choosology_daily_today($this->db));
	}

	public function testChangedWordsNeedApprovingAgain(): void
	{
		$id = $this->story('Good');
		$this->approve($id);
		$this->assertSame($id, choosology_daily_today($this->db));

		/* Saved, or a card moved on the graph: still what was approved. */
		choosology_db_exec($this->db, 'UPDATE advscreens SET xpos = 400 WHERE advused = ?', array((string) $id));
		choosology_db_exec($this->db, 'UPDATE advs SET edited = DATE_ADD(NOW(), INTERVAL 1 MINUTE) WHERE id = ?', array($id));
		$this->assertSame('ready', $this->state($id));

		choosology_db_exec($this->db, "UPDATE advscreens SET text = 'Something else entirely' WHERE advused = ? AND choice1 IS NULL", array((string) $id));
		$this->assertSame('changed', $this->state($id));
		$this->assertNull(choosology_daily_today($this->db), 'even on the day it was showing');

		$this->approve($id);
		$this->assertSame($id, choosology_daily_today($this->db));
	}

	public function testUnpublishedOrHeldStoriesDropOut(): void
	{
		$id = $this->story('Good');
		$this->approve($id);
		choosology_db_exec($this->db, 'UPDATE advs SET review_hold = 1 WHERE id = ?', array($id));
		$this->assertSame('held', $this->state($id));
		$this->assertNull(choosology_daily_today($this->db));
		choosology_db_exec($this->db, "UPDATE advs SET review_hold = 0, avail = 'restricted' WHERE id = ?", array($id));
		$this->assertSame('unlisted', $this->state($id));
		$this->assertNull(choosology_daily_today($this->db));
	}

	public function testStoriesTakeTurnsAndTodayStaysPut(): void
	{
		$a = $this->story('A');
		$b = $this->story('B');
		$c = $this->story('C');
		array_map(fn(int $id) => $this->approve($id), array($a, $b, $c));
		$shown = array();
		foreach (array(3, 2, 1) as $daysAgo) {
			$today = choosology_daily_today($this->db);
			$this->assertSame($today, choosology_daily_today($this->db));
			$shown[] = $today;
			/* …and a day passes. */
			choosology_db_exec($this->db, 'UPDATE daily_adventures SET day = ? WHERE day = ?', array(date('Y-m-d', strtotime("-$daysAgo days")), date('Y-m-d')));
		}
		$this->assertEqualsCanonicalizing(array($a, $b, $c), $shown);
		$this->assertSame($shown[0], choosology_daily_today($this->db), 'the longest ago comes round again');

		$this->assertTrue(choosology_daily_use_today($this->db, $c)['ok']);
		$this->assertSame($c, choosology_daily_today($this->db));
		choosology_daily_approve($this->db, $c, false);
		$this->assertContains(choosology_daily_today($this->db), array($a, $b), 'withdrawn during its day');
	}

	public function testStartWithAnotherGoesRoundTheApprovedOnes(): void
	{
		$a = $this->story('A');
		$this->story('Not approved');
		$this->approve($a);
		$this->assertNull(choosology_daily_after($this->db, $a));
		$c = $this->story('C');
		$this->approve($c);
		$this->assertSame($c, choosology_daily_after($this->db, $a));
		$this->assertSame($a, choosology_daily_after($this->db, $c));
	}

	public function testAdminsFindPublicStoriesByTitleOrNumber(): void
	{
		$a = $this->story('Lighthouse');
		$this->story('Lighthouse draft', 'none');
		$this->assertSame(array($a), array_column(choosology_daily_find($this->db, 'light'), 'id'));
		$this->assertSame(array($a), array_column(choosology_daily_find($this->db, "#$a"), 'id'));
		$this->assertSame(array(), choosology_daily_find($this->db, ' '));
	}

	public function testTheOpenPageLeadsIntoTheStory(): void
	{
		$id = $this->story('Good');
		$this->approve($id);
		$story = choosology_home_story($this->db, $id);
		$html = choosology_home_story_html($story, true, false);
		$this->assertStringContainsString('A dark room.', $html);
		$this->assertStringContainsString("#/view/$id/" . $story['choices'][0]['target'], $html);
		$this->assertStringNotContainsString('<script', $html);
		$this->assertStringNotContainsString('data-home-another', $html);
	}

	public function testReadingListLeavesOutFlaggedOwnAndShownStories(): void
	{
		$mine = $this->story('Mine');
		$flagged = $this->story('Flagged', 'public', 'adminuser', 'mature');
		$draft = $this->story('Draft', 'none', 'adminuser');
		$open = $this->story('Open', 'public', 'adminuser');
		$other = $this->story('Other', 'public', 'adminuser');
		$ids = array_map('intval', array_column(choosology_home_reading($this->db, 9, array($open), 'testuser'), 'aid'));
		$this->assertSame(array($other), $ids, "not $mine, $flagged, $draft or $open");
	}

	public function testHomeShelfShowsTheLastEditedFirst(): void
	{
		$old = $this->story('Old', 'none');
		$new = $this->story('New', 'none');
		choosology_db_exec($this->db, 'UPDATE advs SET edited = NOW() WHERE id = ?', array($new));
		choosology_db_exec($this->db, "UPDATE advscreens SET text = '' WHERE advused = ? AND choice1 IS NULL", array((string) $new));
		$shelf = choosology_home_shelf($this->db, 'testuser');
		$this->assertSame(array($new, $old), array_column($shelf['binders'], 'id'));
		$this->assertSame(1, $shelf['empty']);
		$this->assertSame(array(), choosology_home_shelf($this->db, 'nobody')['binders']);
	}

	public function testItsAuthorGetsTheRedLetterDayOnce(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/office-helpers.php';
		$forget = function (): void {
			foreach (array('user_achievements', 'office_inventory', 'datascrip_ledger') as $table) {
				choosology_db_exec($this->db, "DELETE FROM $table WHERE uname IN ('testuser', 'adminuser')");
			}
		};
		$has = fn(string $who): array => array((int) isset(choosology_degree_held($this->db, $who)['red_letter_day']), (int) in_array('trinket__red_letter_day', choosology_office_owned_keys($this->db, $who), true));
		$paid = fn(): int => (int) choosology_db_value($this->db, "SELECT COALESCE(SUM(amount), 0) FROM datascrip_ledger WHERE uname = 'testuser'");
		$forget();
		$mine = $this->story('Mine');
		$this->approve($mine);
		choosology_degree_sync($this->db, 'testuser');
		$this->assertSame(array(0, 0), $has('testuser'), 'approved is not yet shown');

		choosology_daily_today($this->db);
		$this->assertSame(array(1, 1), $has('testuser'));
		$once = $paid();
		$this->assertGreaterThan(0, $once);

		/* An admin puts another on the same day: its author gets it too, and the first one keeps it. */
		$theirs = $this->story('Theirs', 'public', 'adminuser');
		$this->approve($theirs);
		$this->assertTrue(choosology_daily_use_today($this->db, $theirs)['ok']);
		$this->assertSame(array(array(1, 1), array(1, 1)), array($has('testuser'), $has('adminuser')));
		choosology_daily_use_today($this->db, $mine);
		choosology_degree_sync($this->db, 'testuser');
		$this->assertSame($once, $paid(), 'paid once');

		/* Someone whose day was before the Degree existed. */
		$forget();
		$this->assertSame(array('red_letter_day'), choosology_degree_sync($this->db, 'testuser'));
		$this->assertSame(array(1, 1), $has('testuser'));
		$forget();
	}
}
