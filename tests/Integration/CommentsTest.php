<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/auxfuncs.php';
require_once CHOOSOLOGY_ROOT . '/messagesfunc.php';
require_once CHOOSOLOGY_ROOT . '/lib/comment-box.php';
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
			$html = choosology_comments_page_html($this->db, $board, 0, 1, '', false, $surface);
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
