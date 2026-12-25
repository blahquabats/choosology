<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** "Follow Career With Interest" (lib/follow-helpers.php) against choosology_test. */
require_once CHOOSOLOGY_ROOT . '/messagesfunc.php';
require_once CHOOSOLOGY_ROOT . '/lib/comment-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/schema-upgrade.php';

final class FollowIntegrationTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		require_once dirname(__DIR__, 2) . '/lib/follow-helpers.php';
		require_once dirname(__DIR__, 2) . '/lib/adventure-review-helpers.php';
		require_once dirname(__DIR__, 2) . '/lib/account-removal.php';
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		/* testuser is the author; reader and grownup (sees Restricted) are readers. */
		$pass = choosology_legacy_password_hash('testpass');
		foreach (array('reader' => 0, 'grownup' => 1) as $name => $restricted) {
			choosology_db_exec(
				$this->db,
				"INSERT INTO users (name, pass, email, authent, usertype, joined, view_restricted, fbshow) VALUES (?, ?, ?, '', 0, NOW(), ?, 1)",
				array($name, $pass, $name . '@example.com', $restricted)
			);
		}
		$_SESSION = array('user' => 'reader');
	}

	protected function tearDown(): void
	{
		$_SESSION = array();
	}

	private function story(string $avail, int $hold = 0, string $title = 'Tom &amp; Jerry'): int
	{
		choosology_db_exec(
			$this->db,
			"INSERT INTO advs (user, created, title, status, edited, avail, review_hold, review_status, labels_stated, totalwordcount) VALUES ('testuser', NOW(), ?, '0', NOW(), ?, ?, 'pending', 'all', 0)",
			array($title, $avail, $hold)
		);
		return choosology_db_insert_id();
	}

	private function notices(string $user): array
	{
		return choosology_db_all($this->db, "SELECT * FROM messages WHERE to_user = ? AND message_type = 'follow' ORDER BY id", array($user));
	}

	public function testFollowAndStop(): void
	{
		$this->assertSame(array('ok' => 1, 'following' => 1, 'name' => 'testuser'), choosology_follow_set($this->db, 'reader', 'TestUser', true));
		$this->assertSame(1, choosology_follow_set($this->db, 'reader', 'testuser', true)['ok'], 'following twice is fine');
		$this->assertTrue(choosology_follow_is_following($this->db, 'reader', 'testuser'));
		$this->assertFalse(choosology_follow_is_following($this->db, 'testuser', 'reader'));
		$this->assertSame(0, choosology_follow_set($this->db, 'reader', 'testuser', false)['following']);
		$this->assertFalse(choosology_follow_is_following($this->db, 'reader', 'testuser'));
	}

	public function testWhoCannotBeFollowed(): void
	{
		$this->assertSame(t('common.not_signed_in'), choosology_follow_set($this->db, '', 'testuser', true)['error']);
		foreach (array('READER', 'nobody-here', '') as $name) {
			$this->assertSame(t('reader.follow.error_unavailable'), choosology_follow_set($this->db, 'reader', $name, true)['error'], $name);
		}
	}

	public function testPublishingTellsFollowersOnce(): void
	{
		choosology_follow_set($this->db, 'reader', 'testuser', true);
		$draft = $this->story('none');
		$this->assertSame(0, choosology_follow_notify_published($this->db, $draft), 'not published');
		choosology_db_exec($this->db, "UPDATE advs SET avail = 'public' WHERE id = ?", array($draft));
		$this->assertSame(1, choosology_follow_notify_published($this->db, $draft));
		$this->assertSame(0, choosology_follow_notify_published($this->db, $draft), 'a later save says nothing');

		$rows = $this->notices('reader');
		$this->assertCount(1, $rows);
		$this->assertSame('Choosology', $rows[0]['from_user']);
		$this->assertSame(t('messages.system.follow_subject', array('name' => 'testuser')), $rows[0]['title']);
		$this->assertStringContainsString('<em>Tom &amp; Jerry</em>', $rows[0]['body']);
		$this->assertStringContainsString('href="#/view/' . $draft . '"', $rows[0]['body']);
		$this->assertStringContainsString('href="#/author/testuser"', $rows[0]['body']);
		$this->assertSame(array(), $this->notices('grownup'), 'not a follower');
	}

	public function testHeldExperimentsAreAnnouncedWhenAccepted(): void
	{
		choosology_follow_set($this->db, 'reader', 'testuser', true);
		$id = $this->story('public', 1);
		$this->assertSame(0, choosology_follow_notify_published($this->db, $id));
		$_SESSION = array('user' => 'adminuser', 'usertype' => 1);
		$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id)['ok']);
		$this->assertCount(1, $this->notices('reader'));
	}

	public function testRestrictedOnlyReachesReadersWhoCanOpenIt(): void
	{
		choosology_follow_set($this->db, 'reader', 'testuser', true);
		choosology_follow_set($this->db, 'grownup', 'testuser', true);
		$this->assertSame(1, choosology_follow_notify_published($this->db, $this->story('restricted')));
		$this->assertSame(array(), $this->notices('reader'));
		$this->assertCount(1, $this->notices('grownup'));
	}

	public function testLiteListSkipsWhatCannotBeOpenedAndClears(): void
	{
		choosology_follow_set($this->db, 'reader', 'testuser', true);
		$gone = $this->story('public', 0, 'Gone');
		$here = $this->story('public');
		choosology_follow_notify_published($this->db, $gone);
		choosology_follow_notify_published($this->db, $here);
		choosology_db_exec($this->db, "UPDATE advs SET avail = 'none' WHERE id = ?", array($gone));
		$this->assertSame(
			array(array('id' => $here, 'title' => 'Tom & Jerry', 'author' => 'testuser')),
			choosology_follow_unread($this->db, 'reader')
		);
		choosology_send_message('reader', 'Choosology', 'Other', 'Body', 'system');
		choosology_follow_mark_read($this->db, 'reader');
		$this->assertSame(array(), choosology_follow_unread($this->db, 'reader'));
		$this->assertSame(1, choosology_unread_message_count('reader'), 'other messages stay unread');
	}

	public function testUpgradeNeverAnnouncesOldExperiments(): void
	{
		$listed = $this->story('public');
		$unlisted = $this->story('none');
		$held = $this->story('public', 1);
		$draft = $this->story('none');
		choosology_db_exec($this->db, "UPDATE advs SET published = '2012-01-01 00:00:00' WHERE id = ?", array($unlisted));
		choosology_db_exec($this->db, 'ALTER TABLE advs DROP COLUMN followers_notified');
		$this->assertTrue(choosology_schema_upgrade($this->db, 'test', true)['ok']);
		choosology_schema_remember($this->db, 'schema', choosology_schema_fingerprint());
		$marked = array_column(choosology_db_all($this->db, 'SELECT id FROM advs WHERE followers_notified IS NOT NULL ORDER BY id'), 'id');
		$this->assertSame(array($listed, $unlisted), array_map('intval', $marked));
		$this->assertNotContains($held, $marked);
		$this->assertNotContains($draft, $marked);
	}

	public function testRemovingAnAccountForgetsBothSides(): void
	{
		choosology_follow_set($this->db, 'reader', 'testuser', true);
		choosology_follow_set($this->db, 'testuser', 'grownup', true);
		choosology_db_must($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount) VALUES ('adminuser', NOW(), 'T', '0', NOW(), 'public', '', 0)");
		$this->assertSame('', choosology_comment_add($this->db, array('adv', choosology_db_insert_id()), 0, 'testuser', 'my secret words'));
		$quoted = "SELECT COUNT(*) FROM messages WHERE to_user = 'adminuser' AND body LIKE '%my secret words%'";
		$this->assertSame(1, (int) choosology_db_value($this->db, $quoted));
		$this->assertSame(1, choosology_account_remove($this->db, 'testuser', 'testpass')['ok']);
		$this->assertSame(0, (int) choosology_db_value($this->db, $quoted), 'their comments go from notices too');
		$this->assertSame(0, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM career_follows'));
		$this->assertSame(0, choosology_follow_set($this->db, 'reader', 'testuser', true)['ok'], 'removed accounts');
	}

	public function testButtonShowsOnlyWhereItWorks(): void
	{
		$this->assertSame('', choosology_follow_button_html($this->db, '', 'testuser', 'classic'), 'signed out');
		$this->assertSame('', choosology_follow_button_html($this->db, 'testuser', 'testuser', 'classic'), 'own profile');
		$off = choosology_follow_button_html($this->db, 'reader', 'testuser', 'classic', 'choice');
		$this->assertStringContainsString('data-following="0"', $off);
		$this->assertStringContainsString('>' . th('reader.follow.follow') . '</button>', $off);
		choosology_follow_set($this->db, 'reader', 'testuser', true);
		$this->assertStringContainsString('data-following="1"', choosology_follow_button_html($this->db, 'reader', 'testuser', 'classic'));
		$lite = choosology_follow_button_html($this->db, 'reader', 'testuser', 'lite', '', 'view.php?id=3');
		$this->assertStringContainsString('name="op" value="stop"', $lite);
		$this->assertStringContainsString('name="next" value="view.php?id=3"', $lite);
		$this->assertStringContainsString('name="token" value="' . $_SESSION['lite_follow_token'] . '"', $lite);
	}
}
