<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class MessagesIntegrationTest extends TestCase
{
	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		if (session_status() === PHP_SESSION_NONE) {
			@session_start();
		}
		$_SESSION['user'] = 'testuser';
	}

	public function testResolveUsername(): void
	{
		$this->assertSame('testuser', choosology_resolve_username('testuser'));
		$this->assertNull(choosology_resolve_username('missing-user-xyz'));
	}

	/** A name made of digits is a name, never someone else's account number. */
	public function testANumericNameIsNotAnAccountNumber(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$id = (string) choosology_db_value($db, "SELECT id FROM users WHERE name = 'adminuser'");
		$this->assertNull(choosology_resolve_username($id));
		$this->assertSame(0, choosology_send_message($id, 'testuser', 'Private', 'For nobody', 'normal'));
		choosology_db_exec($db, "INSERT INTO users (name, pass, email, authent, usertype, joined) VALUES (?, 'x', 'n@example.com', '', 0, NOW())", array($id));
		$this->assertSame($id, choosology_resolve_username($id));
	}

	public function testSendAndUnreadCount(): void
	{
		$id = choosology_send_message('testuser', 'adminuser', 'Hello', 'Body text', 'normal');
		$this->assertGreaterThan(0, $id);
		$this->assertSame(1, choosology_unread_message_count('testuser'));
		$this->assertSame(0, choosology_unread_message_count('adminuser'));
	}

	public function testReportMessageToAdmins(): void
	{
		$id = choosology_send_message('testuser', 'adminuser', 'To report', 'Secret', 'normal');
		$sent = choosology_report_message($id, 'testuser', 'Looks spammy');
		$this->assertGreaterThanOrEqual(1, $sent);
		$this->assertGreaterThanOrEqual(1, choosology_unread_message_count('adminuser'));
	}

	public function testAdminUsernames(): void
	{
		$admins = choosology_admin_usernames();
		$this->assertContains('adminuser', $admins);
		$this->assertNotContains('testuser', $admins);
	}

	public function testMarkSingleAndAllMessagesSeenFiltersUnreadDropdown(): void
	{
		$first = choosology_send_message('testuser', 'Choosology', 'Degree awarded', 'Lab Initiate', 'system');
		$second = choosology_send_message('testuser', 'adminuser', 'Hello', 'First note', 'normal');
		$third = choosology_send_message('testuser', 'Choosology', 'DataScrip award', 'Received 10<br><span>Awarded by admin</span>', 'system');
		$otherUserMsg = choosology_send_message('adminuser', 'testuser', 'Ping', 'Admin copy', 'normal');

		$this->assertSame(3, choosology_unread_message_count('testuser'));
		$this->assertSame(1, choosology_unread_message_count('adminuser'));

		$unreadList = choosology_recent_messages('testuser', 20, true);
		$this->assertCount(3, $unreadList);
		$this->assertSame('Received 10 Awarded by admin', $unreadList[0]['preview']);

		// Another user cannot mark testuser's message as read.
		$this->assertSame(0, choosology_mark_message_seen('adminuser', $first));
		$this->assertSame(3, choosology_unread_message_count('testuser'));

		// Clicking one event marks only that message seen and removes it from the unread list.
		$this->assertSame(1, choosology_mark_message_seen('testuser', $second));
		$this->assertSame(0, choosology_mark_message_seen('testuser', $second));
		$this->assertSame(2, choosology_unread_message_count('testuser'));

		$afterSingle = choosology_recent_messages('testuser', 20, true);
		$remainingIds = array_map(static fn (array $row): int => $row['id'], $afterSingle);
		$this->assertSame(array($third, $first), $remainingIds);

		// Mixed recent list still orders unread items ahead of already-seen items.
		$mixed = choosology_recent_messages('testuser', 20, false);
		$this->assertCount(3, $mixed);
		$this->assertFalse($mixed[0]['seen']);
		$this->assertFalse($mixed[1]['seen']);
		$this->assertTrue($mixed[2]['seen']);
		$this->assertSame($second, $mixed[2]['id']);

		// Mark all as read clears testuser's unread list without touching adminuser's inbox.
		$this->assertSame(2, choosology_mark_message_seen('testuser', 0));
		$this->assertSame(0, choosology_unread_message_count('testuser'));
		$this->assertSame(array(), choosology_recent_messages('testuser', 20, true));
		$this->assertSame(1, choosology_unread_message_count('adminuser'));
		$this->assertGreaterThan(0, $otherUserMsg);
	}

	public function testCommentNoticeIsBuiltFromTheCatalog(): void
	{
		$db = ChoosologyTestDb::mysqli();
		mysqli_query(
			$db,
			"INSERT INTO advs (user, created, title, status, edited, avail, pass, font, titlefont, bg, box, borderwidth, usesimplestyling, totalwordcount, titlestyle, textstyle, linkstyle)
			 VALUES ('testuser', NOW(), 'Tom &amp; Jerry <i>Lab</i>', '0', NOW(), 'public', '', 'Arial', 'Arial', '#ffffff', '#ccddff', 2, 1, 0, '', '', '')"
		);
		$adv = (int) mysqli_insert_id($db);
		$this->assertTrue(checkSendMessage('adminuser', 'adv' . $adv, 7));

		$row = choosology_db_one($db, "SELECT title, body, from_user, message_type FROM messages WHERE to_user = 'testuser' ORDER BY id DESC LIMIT 1");
		$this->assertSame(t('messages.system.adv_comment_subject', array('name' => 'adminuser')), $row['title']);
		$this->assertSame('adminuser commented on your experiment', $row['title']);
		$this->assertStringContainsString('<strong>adminuser</strong> left a comment on <em>Tom &amp; Jerry Lab</em>.', $row['body']);
		$this->assertStringContainsString('<a href="#/view/' . $adv . '/comments">Read the comments</a>', $row['body']);
		$this->assertStringContainsString('<a href="#/view/' . $adv . '/7">' . th('messages.system.open_screen') . '</a>', $row['body']);
		$this->assertSame('system', $row['message_type']);
	}

	public function testRestrictedStoriesHearOfCommentsAndADigestCountsOnlyOtherPeoples(): void
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_db_must($db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount, digest_notify, digest_last_sent) VALUES ('testuser', NOW(), 'T', '0', NOW(), 'restricted', '', 0, 'daily', DATE_SUB(NOW(), INTERVAL 3 DAY))");
		$adv = choosology_db_insert_id();
		$this->assertTrue(checkSendMessage('adminuser', 'adv' . $adv));
		choosology_db_must($db, "UPDATE advs SET avail = 'none' WHERE id = ?", array($adv));
		$this->assertFalse(checkSendMessage('adminuser', 'adv' . $adv), 'nobody else can read an unlisted one');
		choosology_db_must($db, "UPDATE advs SET avail = 'restricted' WHERE id = ?", array($adv));

		choosology_db_must($db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('testuser', 'my own', NOW(), ?)", array('adv' . $adv));
		$this->assertSame(0, choosology_run_adventure_digests('testuser'), 'their own comment is no news');
		choosology_db_must($db, "UPDATE advs SET digest_last_sent = DATE_SUB(NOW(), INTERVAL 3 DAY) WHERE id = ?", array($adv));
		choosology_db_must($db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('adminuser', 'hello', NOW(), ?)", array('adv' . $adv));
		$this->assertSame(1, choosology_run_adventure_digests('testuser'));
		$this->assertStringContainsString(th('messages.digest.comments', array('count' => 1)), (string) choosology_db_value($db, "SELECT body FROM messages WHERE to_user = 'testuser' ORDER BY id DESC LIMIT 1"));
	}

	public function testSubjectsAreCutWithoutBreakingCharacters(): void
	{
		$cut = choosology_message_subject(str_repeat('é', 80));
		$this->assertSame(55, mb_strlen($cut), 'as many characters as the column holds');
		$this->assertSame(1, preg_match('//u', $cut), 'still valid UTF-8');
		$this->assertSame('Re: Hello', choosology_message_reply_subject('Hello'));
		$this->assertSame('Re: Hello', choosology_message_reply_subject('Re: Hello'));
		$this->assertSame('RE: Hello', choosology_message_reply_subject('RE: Hello'));
	}
}
