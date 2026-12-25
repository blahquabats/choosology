<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/experiment-save.php';
require_once CHOOSOLOGY_ROOT . '/lib/restricted-mark.php';

/**
 * Adventure review queue against choosology_test.
 */
final class AdventureReviewIntegrationTest extends TestCase
{
	private mysqli $db;
	private int $advId = 0;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		/* Its own users (testuser, adminuser), not whatever an earlier test class left. */
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		$_SESSION = array('user' => 'adminuser', 'usertype' => 1);
		@mysqli_query($this->db, "UPDATE users SET probation=0 WHERE name='testuser'");
	}

	protected function tearDown(): void
	{
		if ($this->advId > 0) {
			choosology_adventure_review_delete($this->db, $this->advId);
			$this->advId = 0;
		}
		@mysqli_query($this->db, "UPDATE users SET probation=0 WHERE name='testuser'");
		$_SESSION = array();
	}

	private function makeAdventure(string $title = 'Review Fixture'): int
	{
		$titleEsc = mysqli_real_escape_string($this->db, $title);
		mysqli_query(
			$this->db,
			"INSERT INTO advs (user, created, title, status, edited, avail, pass, font, titlefont, bg, box, borderwidth, usesimplestyling, totalwordcount, titlestyle, textstyle, linkstyle)
			 VALUES ('testuser', NOW(), '$titleEsc', '0', NOW(), 'none', '', 'Trebuchet MS', 'Arial', '#ffffff', '#ccddff', 2, 1, 0, '', '', '')"
		);
		$id = (int) mysqli_insert_id($this->db);
		mysqli_query(
			$this->db,
			"INSERT INTO advscreens (
				user, title, name, text, screenbgcolor, screenboxcolor, screenbordercolor, screenborderwidth,
				use_defaults, created, advused, xpos, ypos, deleted, wordcount
			) VALUES (
				'testuser', '', 'Start', 'Start here.', '#ffffff', '#ccddff', '#9999cc', 2,
				1, NOW(), '$id', 0, 0, 0, 2
			)"
		);
		$screenId = (int) mysqli_insert_id($this->db);
		mysqli_query($this->db, "UPDATE advs SET `begin`='$screenId' WHERE id=$id LIMIT 1");
		$this->advId = $id;
		return $id;
	}

	public function testPublishEnqueuesWithoutHoldByDefault(): void
	{
		$id = $this->makeAdventure();
		$result = choosology_adventure_review_on_avail_change($this->db, $id, 'testuser', 'public', 'none', '');
		$this->assertTrue($result['ok']);
		$this->assertSame('pending', $result['review_status']);
		$this->assertSame(0, (int) $result['review_hold']);

		$pending = choosology_adventure_review_pending($this->db);
		$ids = array_column($pending, 'id');
		$this->assertContains($id, $ids);
	}

	public function testProbationAndFlagsForceHold(): void
	{
		choosology_adventure_review_set_probation($this->db, 'testuser', true);
		$id = $this->makeAdventure('Held Fixture');
		$result = choosology_adventure_review_on_avail_change($this->db, $id, 'testuser', 'public', 'none', '');
		$this->assertTrue($result['ok']);
		$this->assertSame(1, (int) $result['review_hold']);

		$discovery = choosology_adventure_discovery_sql('a', false);
		$r = mysqli_query(
			$this->db,
			"SELECT id FROM advs a WHERE a.id=$id AND $discovery LIMIT 1"
		);
		$this->assertSame(0, $r ? mysqli_num_rows($r) : -1);
	}

	public function testAcceptRestrictedAndRejectNotify(): void
	{
		$id = $this->makeAdventure('Decision Fixture');
		choosology_adventure_review_on_avail_change($this->db, $id, 'testuser', 'public', 'none', '');

		$accepted = choosology_adventure_review_moderate($this->db, 'adminuser', 'accept_restricted', $id);
		$this->assertTrue($accepted['ok']);
		$row = mysqli_fetch_assoc(mysqli_query($this->db, "SELECT avail, review_status, review_hold FROM advs WHERE id=$id"));
		$this->assertSame('restricted', $row['avail']);
		$this->assertSame('restricted', $row['review_status']);
		$this->assertSame('0', (string) $row['review_hold']);

		/* Re-queue a fresh adventure for reject. */
		$id2 = $this->makeAdventure('Reject Fixture');
		choosology_adventure_review_on_avail_change($this->db, $id2, 'testuser', 'public', 'none', '');
		$before = (int) (mysqli_fetch_assoc(mysqli_query(
			$this->db,
			"SELECT COUNT(*) AS c FROM messages WHERE to_user='testuser'"
		))['c'] ?? 0);
		$rejected = choosology_adventure_review_moderate(
			$this->db,
			'adminuser',
			'reject',
			$id2,
			"Please revise the <b>opening</b> scene.\nThanks."
		);
		$this->assertTrue($rejected['ok']);
		$notice = mysqli_fetch_assoc(mysqli_query($this->db, 'SELECT title, body FROM messages WHERE id=' . (int) $rejected['message_id']));
		$this->assertSame('Experiment not accepted', $notice['title']);
		$this->assertStringContainsString('Your experiment “Reject Fixture” was not accepted', $notice['body']);
		$this->assertStringContainsString('Administrator’s note:<br>Please revise the &lt;b&gt;opening&lt;/b&gt; scene.<br>' . "\n" . 'Thanks.', $notice['body']);
		$this->advId = $id; /* id2 already deleted */
		$gone = mysqli_fetch_assoc(mysqli_query($this->db, "SELECT id FROM advs WHERE id=$id2"));
		$this->assertNull($gone);
		$after = (int) (mysqli_fetch_assoc(mysqli_query(
			$this->db,
			"SELECT COUNT(*) AS c FROM messages WHERE to_user='testuser'"
		))['c'] ?? 0);
		$this->assertGreaterThan($before, $after);
	}

	/** What the author picks can't undo a site administrator's decision; another look can. */
	public function testOnlyAnAdministratorLiftsTheRestrictedMark(): void
	{
		$id = $this->makeAdventure('Marked Fixture');
		$save = function (string $avail, array $more = array()) use ($id): array {
			$r = choosology_experiment_settings_save($this->db, 'testuser', $id, array('avail' => $avail, 'labels_stated' => 'all') + $more, true);
			$this->assertSame(1, $r['ok'], (string) json_encode($r));
			return choosology_db_one($this->db, 'SELECT avail, review_status, review_hold, restricted_mark, rereview_at IS NOT NULL AS asked, title FROM advs WHERE id = ?', array($id));
		};
		/* Not the author's to choose. */
		$this->assertSame('public', $save('restricted')['avail']);
		$this->assertFalse(choosology_rereview_request($this->db, 'testuser', $id));
		choosology_adventure_review_moderate($this->db, 'adminuser', 'accept_restricted', $id);

		/* 3.1 sends "public" with any other change. */
		$row = $save('public', array('title' => 'Marked, renamed'));
		$this->assertSame(array('restricted', 'restricted', 0, 'Marked, renamed'), array($row['avail'], $row['review_status'], (int) $row['asked'], $row['title']));

		/* Taken down and listed again: still Restricted, and back in the queue by itself. */
		$this->assertSame(array('private', 'none', 0), array_values(array_map(static fn($v) => is_numeric($v) ? (int) $v : $v, array_intersect_key($save('private'), array('avail' => 1, 'review_status' => 1, 'asked' => 1)))));
		$this->assertFalse(choosology_rereview_request($this->db, 'testuser', $id), 'nobody reads a private story');
		$row = $save('public');
		$this->assertSame(array('restricted', 'pending', 0, 1), array($row['avail'], $row['review_status'], (int) $row['review_hold'], (int) $row['asked']));

		/* Kept Restricted, then asked for, once, by its author only. */
		choosology_adventure_review_moderate($this->db, 'adminuser', 'accept_restricted', $id);
		$this->assertFalse(choosology_rereview_request($this->db, 'adminuser', $id));
		$this->assertTrue(choosology_rereview_request($this->db, 'testuser', $id));
		$this->assertFalse(choosology_rereview_request($this->db, 'testuser', $id));
		$pending = array_column(choosology_adventure_review_pending($this->db), null, 'id')[$id];
		$this->assertSame('restricted', $pending['avail']);
		$this->assertNotSame('', $pending['rereview_at']);

		/* Accepting it as Public is what lifts it. */
		choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id);
		$this->assertSame(array('avail' => 'public', 'restricted_mark' => 0, 'rereview_at' => null), array_map(static fn($v) => is_numeric($v) ? (int) $v : $v, choosology_db_one($this->db, 'SELECT avail, restricted_mark, rereview_at FROM advs WHERE id = ?', array($id))));
		$save('private');
		$this->assertSame('public', $save('public')['avail']);
	}

	public function testSettingsSayWhereAStoryStands(): void
	{
		$key = static fn(string $avail, int $hold): string => choosology_listed_note_key(array('avail' => $avail, 'review_hold' => $hold));
		$this->assertSame('editor.settings.listed', $key('public', 0));
		$this->assertSame('editor.settings.review_held', $key('public', 1));
		$this->assertSame('editor.settings.review_held', $key('restricted', 1));
		$this->assertSame(array('', '', ''), array($key('restricted', 0), $key('private', 0), $key('none', 0)));
	}

	public function testTheAuthorHearsWhatWasDecided(): void
	{
		choosology_db_exec($this->db, 'DELETE FROM messages');
		$id = $this->makeAdventure('Fish & <b>Chips</b>');
		choosology_db_exec($this->db, "UPDATE advs SET labels_stated = 'all' WHERE id = ?", array($id));
		choosology_adventure_review_on_avail_change($this->db, $id, 'testuser', 'public', 'none', '');
		$news = function (string $decision) use ($id): array {
			choosology_db_exec($this->db, 'DELETE FROM messages');
			$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', $decision, $id)['ok']);
			return array_map(static fn(array $m): array => array($m['to_user'], $m['from_user'], $m['title'], $m['body']), choosology_db_all($this->db, "SELECT * FROM messages WHERE message_type = 'system'"));
		};
		$told = $news('accept_restricted');
		$this->assertSame(array('testuser', 'adminuser', t('messages.system.restricted_subject')), array_slice($told[0], 0, 3));
		$this->assertStringNotContainsString('<b>', $told[0][3]);
		$this->assertStringContainsString('href="#/edit/' . $id . '"', $told[0][3]);

		/* "Just reply" has to be true. */
		$this->assertTrue(choosology_message_can_reply('system', $told[0][1]));
		$this->assertFalse(choosology_message_can_reply('system', 'Choosology'));
		$this->assertFalse(choosology_message_can_reply('report', 'testuser'));
		$this->assertTrue(choosology_message_can_reply('normal', 'testuser'));

		choosology_rereview_request($this->db, 'testuser', $id);
		$this->assertSame(t('messages.system.rereview_kept_subject'), $news('accept_restricted')[0][2]);

		/* Reviewed for another reason (a report), and still Restricted: nothing new to say. */
		choosology_db_exec($this->db, "UPDATE advs SET review_status = 'pending' WHERE id = ?", array($id));
		$this->assertSame(array(), $news('accept_restricted'));

		choosology_rereview_request($this->db, 'testuser', $id);
		$this->assertSame(t('messages.system.rereview_lifted_subject'), $news('accept')[0][2]);

		/* An ordinary accept says nothing. */
		choosology_db_exec($this->db, "UPDATE advs SET review_status = 'pending' WHERE id = ?", array($id));
		$this->assertSame(array(), $news('accept'));
	}
}
