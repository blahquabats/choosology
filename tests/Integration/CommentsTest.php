<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/auxfuncs.php';
require_once CHOOSOLOGY_ROOT . '/messagesfunc.php';
require_once CHOOSOLOGY_ROOT . '/lib/comment-box.php';
require_once CHOOSOLOGY_ROOT . '/lib/restricted-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/lite-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/follow-helpers.php';

/** Comments follow the experiment they are on, and keep the words as typed. */
final class CommentsTest extends TestCase
{
	private mysqli $db;
	private array $session;

	protected function setUp(): void
	{
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		$this->session = $_SESSION ?? array();
		$_SESSION = array();
	}

	protected function tearDown(): void
	{
		$_SESSION = $this->session;
		ChoosologyTestDb::resetFixtures();
	}

	private function adv(string $avail, int $hold = 0): int
	{
		choosology_db_exec($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount, review_hold) VALUES ('adminuser', NOW(), 'T', '0', NOW(), ?, '', 0, ?)", array($avail, $hold));
		return choosology_db_insert_id();
	}

	private function stored(): int
	{
		return (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM comments');
	}

	public function testOnlyWhoCanOpenAnExperimentCanReadOrComment(): void
	{
		foreach (array(array('none', 0), array('private', 0), array('removed', 0), array('restricted', 0), array('public', 1)) as $case) {
			$board = array('adv', $this->adv(...$case));
			$this->assertFalse(choosology_comment_board_open($this->db, $board, ''), $case[0]);
			$this->assertFalse(choosology_comment_board_open($this->db, $board, 'testuser'), $case[0]);
			$this->assertSame(t('messages.comments.unavailable'), choosology_comment_add($this->db, $board, 0, 'testuser', 'hello'));
		}
		$this->assertSame(0, $this->stored());
		$private = array('adv', $this->adv('none'));
		$this->assertTrue(choosology_comment_board_open($this->db, $private, 'adminuser'), 'its author can');
		$open = array('adv', $this->adv('public'));
		$this->assertTrue(choosology_comment_board_open($this->db, $open, ''));
		$this->assertSame(t('messages.comments.signed_out'), choosology_comment_add($this->db, $open, 0, '', 'hello'));
		$this->assertSame('', choosology_comment_add($this->db, $open, 3, 'testuser', 'hello'));
		$this->assertFalse(choosology_comment_board_open($this->db, array('adv', 999999999), 'adminuser'));
		$this->assertFalse(choosology_comment_board_open($this->db, array('news', 999999999), ''));
	}

	public function testWordsAreKeptAsTyped(): void
	{
		$board = array('adv', $this->adv('public'));
		$typed = "It's \"great\" & I <3 it \\o/\nC:\\new <b>line</b>";
		$this->assertSame('', choosology_comment_add($this->db, $board, 0, 'testuser', "  $typed\n"));
		$row = choosology_comment_page($this->db, $board, 0, 1)['rows'][0];
		$this->assertSame($typed, choosology_comment_plain($row['text']));
		$html = choosology_comment_html($row, 'classic', '', 1);
		$this->assertStringContainsString('I &lt;3 it', $html);
		$this->assertStringNotContainsString('<b>line', $html);
		$this->assertStringNotContainsString('comment-undo', $html);
		$this->assertSame(t('messages.comments.too_quick'), choosology_comment_add($this->db, $board, 0, 'testuser', $typed));
	}

	public function testOlderCommentsReadCleanly(): void
	{
		$this->assertSame("Don't stop\nnow & \"then\"", choosology_comment_plain('Don\\&#039;t stop\\nnow &amp; \\&quot;then\\&quot;'));
		$this->assertSame("one\ntwo", choosology_comment_plain('one&lt;br /&gt;two'));
		$this->assertSame('alert(1) hi', choosology_comment_plain('<script>alert(1)</script> hi'));
	}

	public function testOnlyYourOwnCommentCanBeDeletedUnlessYouAreAnAdmin(): void
	{
		$board = array('adv', $this->adv('public'));
		choosology_comment_add($this->db, $board, 0, 'testuser', 'mine');
		$id = (int) choosology_db_value($this->db, 'SELECT id FROM comments');
		$this->assertSame(t('messages.comments.signed_out'), choosology_comment_delete($this->db, $id, '', false));
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_delete($this->db, $id, 'someone', false));
		$this->assertSame(1, $this->stored());
		$this->assertSame('', choosology_comment_delete($this->db, $id, 'adminuser', true));
		$this->assertSame(0, $this->stored());
	}

	public function testPagesAndScreens(): void
	{
		$id = $this->adv('public');
		for ($i = 1; $i <= 23; $i++) {
			choosology_db_exec($this->db, 'INSERT INTO comments (author, text, date, whichboard, whichscreen) VALUES (?, ?, NOW(), ?, ?)', array("O'Brien", "c$i", "adv$id", $i === 5 ? 0 : ($i % 2) + 1));
		}
		$board = array('adv', $id);
		$this->assertSame(array(23, 20), array(choosology_comment_page($this->db, $board, 0, 1)['total'], count(choosology_comment_page($this->db, $board, 0, 1)['rows'])));
		$this->assertSame(array('c3', 'c2', 'c1'), array_column(choosology_comment_page($this->db, $board, 0, 2)['rows'], 'text'));
		$this->assertSame(12, choosology_comment_page($this->db, $board, 1, 1)['total'], "a screen's own, and those on no screen");
		$this->assertSame(array(2, 3), array(choosology_comment_page($this->db, $board, 0, 9)['page'], count(choosology_comment_page($this->db, $board, 0, 9)['rows'])), 'past the end is the last page');
	}

	public function testAnAuthorTakesACommentOffTheirOwnStoryAndReadersSeeThatTheyDid(): void
	{
		$board = array('adv', $this->adv('public'));
		choosology_comment_add($this->db, $board, 0, 'testuser', 'rude words');
		$id = (int) choosology_db_value($this->db, 'SELECT id FROM comments');
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_remove($this->db, $id, 'testuser'), 'not on someone else\'s story');
		$this->assertStringContainsString('value="remove"', choosology_comments_page_html($this->db, $board, 0, 1, 'adminuser', false, 'classic'));
		$this->assertSame('', choosology_comment_remove($this->db, $id, 'adminuser'));
		$this->assertSame(1, $this->stored(), 'kept for the admins');
		foreach (array('classic', 'lite') as $surface) {
			$html = choosology_comments_page_html($this->db, $board, 0, 1, '', false, $surface);
			$this->assertStringContainsString(th('messages.comments.removed_by_author'), $html);
			$this->assertStringNotContainsString('rude words', $html);
		}
		$this->assertSame('', choosology_comments_at_ending_html($this->db, $board[1], 0));
		choosology_db_exec($this->db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('testuser', 'x', NOW(), 'news1')");
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_remove($this->db, choosology_db_insert_id(), 'adminuser'), 'news has no story author');
	}

	public function testAReportGoesToTheAdminsOnceAndTheirAnswerClosesIt(): void
	{
		$status = fn(): array => array_column(choosology_db_all($this->db, 'SELECT status FROM comment_reports ORDER BY id'), 'status');
		choosology_db_must($this->db, 'DELETE FROM comment_reports');
		choosology_db_must($this->db, 'DELETE FROM messages');
		$board = array('adv', $this->adv('public'));
		choosology_db_must($this->db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('cy', 'rude & words', NOW(), ?), ('testuser', 'mine', NOW(), ?), ('cy', 'fine', NOW(), ?)", array_fill(0, 3, 'adv' . $board[1]));
		list($rude, $mine, $fine) = array_map('intval', array_column(choosology_db_all($this->db, 'SELECT id FROM comments ORDER BY id'), 'id'));

		$this->assertStringContainsString('value="report"', choosology_comments_page_html($this->db, $board, 0, 1, 'testuser', false, 'classic'));
		$this->assertStringNotContainsString('value="report"', choosology_comments_page_html($this->db, $board, 0, 1, '', false, 'classic') . choosology_comments_page_html($this->db, $board, 0, 1, 'adminuser', true, 'lite'));
		$this->assertSame(array('', t('messages.comments.report_thanks')), choosology_comment_act($this->db, $board, 0, 'testuser', false, 'report', '', $rude, ' Look <b>here</b> '));
		$this->assertStringContainsString(th('messages.comments.reported'), choosology_comments_page_html($this->db, $board, 0, 1, 'testuser', false, 'lite'));
		$this->assertSame('', choosology_comment_report_send($this->db, $board, $rude, 'testuser', false, 'again'));
		$this->assertSame(array('open'), $status(), 'once at a time');
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_report_send($this->db, $board, $mine, 'testuser', false, ''), 'not your own');
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_report_send($this->db, array('news', 1), $rude, 'testuser', false, ''), 'only on the board it was read on');
		choosology_comment_report_send($this->db, $board, $rude, 'bob', false, '');
		$told = choosology_db_all($this->db, "SELECT to_user, body FROM messages WHERE message_type = 'report'");
		$this->assertSame(array('adminuser'), array_column($told, 'to_user'), 'one message for the first report, and none to the commenter');
		$this->assertStringContainsString('Look &lt;b&gt;here&lt;/b&gt;', $told[0]['body']);

		choosology_db_must($this->db, 'UPDATE comments SET reviewed = 1');
		$waiting = choosology_restricted_pending_comments($this->db);
		$this->assertSame(array($rude), array_column($waiting, 'id'), 'back in the queue though it had been approved');
		$this->assertSame(array('testuser', 'bob'), array_column($waiting[0]['reports'], 'reader'));
		$this->assertSame(array('rude & words', '#/view/' . $board[1] . '/comments', 1), array($waiting[0]['text'], $waiting[0]['link'], choosology_restricted_pending_comment_count($this->db)));
		choosology_db_must($this->db, 'UPDATE comments SET reviewed = 0');
		$this->assertSame($rude, choosology_restricted_pending_comments($this->db)[0]['id']);
		$this->assertSame(2, choosology_restricted_moderate_comment($this->db, 'approve_all', 0, array($rude, $mine, $fine))['affected'], 'reported ones are decided one at a time');
		$this->assertTrue(choosology_restricted_moderate_comment($this->db, 'approve', $rude, array(), 'adminuser')['ok']);
		$this->assertSame(array('closed', 'closed'), $status());
		$this->assertSame(array(), choosology_restricted_pending_comments($this->db));

		choosology_comment_report_send($this->db, $board, $rude, 'testuser', false, '');
		$this->assertTrue(choosology_restricted_moderate_comment($this->db, 'delete', $rude, array(), 'adminuser')['ok']);
		choosology_comment_report_send($this->db, $board, $fine, 'testuser', false, '');
		$this->assertSame('', choosology_comment_delete($this->db, $fine, 'cy', false));
		$this->assertSame(array('closed', 'closed', 'removed', 'gone'), $status());
		$this->assertSame('rude & words', choosology_db_value($this->db, "SELECT words FROM comment_reports WHERE status = 'removed'"), 'the record outlives it');
		choosology_comment_reports_remove_account($this->db, 'cy');
		$this->assertSame(0, (int) choosology_db_value($this->db, "SELECT COUNT(*) FROM comment_reports WHERE words <> '' OR author = 'cy'"));
	}

	public function testReportsOfCommentsHaveADailyLimit(): void
	{
		choosology_db_must($this->db, 'DELETE FROM comment_reports');
		$board = array('adv', $this->adv('public'));
		choosology_db_must($this->db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('cy', 'x', NOW(), ?)", array('adv' . $board[1]));
		for ($i = 1; $i <= CHOOSOLOGY_COMMENT_REPORT_DAILY; $i++) {
			choosology_db_must($this->db, "INSERT INTO comment_reports (comment_id, words, reader, status, created_at) VALUES (?, '', 'testuser', 'closed', NOW())", array(900000 + $i));
		}
		$this->assertSame(t('labels.report.error_limit'), choosology_comment_report_send($this->db, $board, (int) choosology_db_value($this->db, 'SELECT id FROM comments'), 'testuser', false, ''));
		choosology_db_must($this->db, 'DELETE FROM comment_reports');
	}

	public function testANoticeQuotesTheCommentUntilItIsTakenBack(): void
	{
		choosology_db_must($this->db, 'DELETE FROM messages');
		$board = array('adv', $this->adv('public'));
		$body = fn(): string => implode('', array_column(choosology_db_all($this->db, "SELECT body FROM messages WHERE to_user = 'adminuser'"), 'body'));
		$this->assertSame('', choosology_comment_add($this->db, $board, 77, 'testuser', "Two <i>lines</i>\nand a \\ slash"));
		$this->assertStringContainsString("Two &lt;i&gt;lines&lt;/i&gt;<br>\nand a \\ slash</blockquote>", $body());
		$this->assertStringContainsString('href="#/view/' . $board[1] . '/77"', $body());
		$this->assertSame('', choosology_comment_delete($this->db, (int) choosology_db_value($this->db, 'SELECT id FROM comments'), 'testuser', false));
		$this->assertStringNotContainsString('blockquote', $body());
		$this->assertStringContainsString(th('messages.system.read_comments'), $body(), 'the notice itself stays');
	}

	public function testAReplySitsUnderItsCommentAndTellsWhoWroteIt(): void
	{
		choosology_db_must($this->db, 'DELETE FROM messages');
		$board = array('adv', $this->adv('public'));
		$inbox = fn(string $who): array => array_column(choosology_db_all($this->db, "SELECT title FROM messages WHERE to_user = ? AND message_type = 'system' ORDER BY id", array($who)), 'title');
		choosology_db_must($this->db, "INSERT INTO comments (author, text, date, whichboard, whichscreen) VALUES ('testuser', 'Is it haunted?', '2026-01-01 10:00:00', ?, 7), ('cy', 'Later', '2026-01-02 10:00:00', ?, 7)", array('adv' . $board[1], 'adv' . $board[1]));
		list($asked, $later) = array_map('intval', array_column(choosology_db_all($this->db, 'SELECT id FROM comments ORDER BY id'), 'id'));

		$this->assertSame(array('', t('messages.comments.reply_posted')), choosology_comment_act($this->db, $board, 0, 'adminuser', false, 'reply', 'Only a little', $asked));
		$reply = choosology_db_one($this->db, 'SELECT id, parent, whichscreen FROM comments ORDER BY id DESC LIMIT 1');
		$this->assertSame(array($asked, 7), array((int) $reply['parent'], (int) $reply['whichscreen']));
		$this->assertSame(array(t('messages.system.reply_subject', array('name' => 'adminuser'))), $inbox('testuser'));
		$this->assertStringContainsString('Only a little</blockquote>', (string) choosology_db_value($this->db, "SELECT body FROM messages WHERE to_user = 'testuser'"));
		$this->assertSame(array(), $inbox('adminuser'), 'nothing about their own');

		$found = choosology_comment_page($this->db, $board, 7, 1);
		$this->assertSame(array(2, array($later, $asked)), array($found['total'], array_map('intval', array_column($found['rows'], 'id'))));
		$this->assertSame(array((int) $reply['id']), array_map('intval', array_column($found['rows'][1]['replies'], 'id')));
		$html = choosology_comments_page_html($this->db, $board, 0, 1, 'testuser', false, 'lite');
		$this->assertGreaterThan(strpos($html, 'haunted?'), strpos($html, 'comment-replies'));
		$this->assertSame(2, substr_count($html, 'value="reply"'), 'comments have the link and replies do not');
		$this->assertStringNotContainsString('value="reply"', choosology_comments_page_html($this->db, $board, 0, 1, '', false, 'classic'));

		$this->assertSame(t('messages.comments.not_found'), choosology_comment_add($this->db, $board, 0, 'testuser', 'deeper', (int) $reply['id']), 'one level');
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_add($this->db, array('adv', $this->adv('public')), 0, 'testuser', 'elsewhere', $asked), 'on its own board');
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_act($this->db, $board, 0, 'testuser', false, 'reply', 'to nothing', 0)[0]);
	}

	public function testTheStorysAuthorHearsOfAReplyOnce(): void
	{
		choosology_db_must($this->db, 'DELETE FROM messages');
		$board = array('adv', $this->adv('public'));
		choosology_db_must($this->db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('adminuser', 'Ask me anything', '2026-01-01', ?), ('cy', 'Same', '2026-01-01', ?)", array('adv' . $board[1], 'adv' . $board[1]));
		list($theirs, $other) = array_map('intval', array_column(choosology_db_all($this->db, 'SELECT id FROM comments ORDER BY id'), 'id'));
		$titles = fn(): array => array_column(choosology_db_all($this->db, "SELECT title FROM messages WHERE to_user = 'adminuser' ORDER BY id"), 'title');
		$this->assertSame('', choosology_comment_add($this->db, $board, 0, 'testuser', 'Thanks!', $theirs));
		$this->assertSame(array(t('messages.system.reply_subject', array('name' => 'testuser'))), $titles());
		choosology_db_must($this->db, "UPDATE comments SET date = '2026-01-03' WHERE author = 'testuser'");
		$this->assertSame('', choosology_comment_add($this->db, $board, 0, 'testuser', 'Thanks!', $other), 'the same words may answer two people');
		$this->assertSame(t('messages.system.adv_comment_subject', array('name' => 'testuser')), $titles()[1]);
		$this->assertStringContainsString('cy', implode(' ', array_column(choosology_restricted_pending_comments($this->db), 'answers')));
	}

	public function testADeletedCommentKeepsItsPlaceWhileItHasReplies(): void
	{
		$board = array('adv', $this->adv('public'));
		choosology_db_must($this->db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('testuser', 'regrets', '2026-01-01', ?)", array('adv' . $board[1]));
		$first = choosology_db_insert_id();
		$this->assertSame('', choosology_comment_add($this->db, $board, 0, 'adminuser', 'an answer', $first));
		$reply = (int) choosology_db_value($this->db, 'SELECT MAX(id) FROM comments');
		$this->assertSame('', choosology_comment_delete($this->db, $first, 'testuser', false));
		$html = choosology_comments_page_html($this->db, $board, 0, 1, 'testuser', false, 'classic');
		$this->assertStringContainsString(th('messages.comments.gone'), $html);
		$this->assertStringContainsString('an answer', $html);
		$this->assertStringNotContainsString('testuser', $html);
		$this->assertStringNotContainsString('regrets', $html . choosology_db_value($this->db, 'SELECT text FROM comments WHERE id = ?', array($first)));
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_delete($this->db, $first, 'testuser', false));
		$this->assertSame(t('messages.comments.not_found'), choosology_comment_add($this->db, $board, 0, 'cy', 'hello?', $first));
		$this->assertNotContains($first, array_column(choosology_restricted_pending_comments($this->db), 'id'));
		choosology_db_must($this->db, "INSERT INTO messages (to_user, from_user, sent_date, body, seen, message_type, title, to_deleted, from_deleted) VALUES ('testuser', 'Choosology', NOW(), ?, 0, 'system', 'x', 0, 0)", array('<strong>adminuser</strong>' . choosology_comment_quote_html('an answer')));
		$note = choosology_db_insert_id();
		$this->assertSame('', choosology_comment_delete($this->db, $reply, 'adminuser', false));
		$this->assertSame(0, $this->stored(), 'both go with the last reply');
		$this->assertStringNotContainsString('an answer', (string) choosology_db_value($this->db, 'SELECT body FROM messages WHERE id = ?', array($note)));
	}

	public function testWhatEachReaderCanDoToAComment(): void
	{
		$row = array('author' => 'Ann', 'removed' => 0);
		$this->assertSame(array('', 'delete', 'delete', 'remove', ''), array(
			choosology_comment_power($row, 'Bea', '', false), choosology_comment_power($row, 'Bea', 'ann', false), choosology_comment_power($row, 'Bea', 'Cy', true),
			choosology_comment_power($row, 'Bea', 'bea', false), choosology_comment_power($row, 'Bea', 'Cy', false),
		));
		$this->assertSame('', choosology_comment_power(array('removed' => 1) + $row, 'Bea', 'Bea', false));
		$this->assertSame('', choosology_comment_power(array('author' => '[deleted user]') + $row, 'Bea', 'Bea', false));
	}

	public function testTheAuthorIsTaggedDatesFollowTheReaderAndVisitorsAreAskedIn(): void
	{
		$board = array('adv', $this->adv('public'));
		choosology_db_exec($this->db, "INSERT INTO comments (author, text, date, whichboard) VALUES ('testuser', 'a', '2026-03-09 10:00:00', ?), ('adminuser', 'b', '2026-03-10 10:00:00', ?)", array('adv' . $board[1], 'adv' . $board[1]));
		foreach (array('classic' => '#/author/testuser', 'lite' => 'author.php?user=testuser') as $surface => $link) {
			$this->assertStringNotContainsString($link, choosology_comments_page_html($this->db, $board, 0, 1, '', false, $surface), 'signed out');
			$_SESSION['user'] = 'adminuser';
			$html = choosology_comments_page_html($this->db, $board, 0, 1, '', false, $surface);
			unset($_SESSION['user']);
			$this->assertSame(1, substr_count($html, '<span class="comment-tag">' . th('messages.comments.author_tag')), $surface);
			$this->assertStringContainsString($link, $html);
			$this->assertStringContainsString(choosology_format_user_date('2026-03-09 10:00:00', 'date'), $html);
			$this->assertStringContainsString(th('messages.comments.sign_in_to_add'), choosology_comments_form_html($board, 0, '', $surface));
			$this->assertStringNotContainsString('<textarea', choosology_comments_form_html($board, 0, '', $surface));
		}
	}

	public function testBoardNamesAreExact(): void
	{
		$this->assertSame(array('adv', 12), choosology_comment_board('adv12'));
		$this->assertSame(array('news', 3), choosology_comment_board('news3'));
		foreach (array('', 'adv', 'adv0', 'adv12 OR 1=1', "adv1'", 'review', 'byuser3', 'user3', 'adv-1') as $bad) {
			$this->assertNull(choosology_comment_board($bad), $bad);
		}
	}
}
