<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/experiment-save.php';
require_once CHOOSOLOGY_ROOT . '/lib/story-review.php';
require_once CHOOSOLOGY_ROOT . '/lib/takedown.php';

/** Unpublishing somebody's story with a note, instead of deleting it (lib/takedown.php). */
final class TakedownTest extends TestCase
{
	private mysqli $db;
	private int $id;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		$GLOBALS['db'] = $this->db;
		foreach (array('advs', 'advscreens', 'messages', 'story_reports') as $table) {
			choosology_db_exec($this->db, "DELETE FROM $table");
		}
		$_SESSION = array('user' => 'adminuser', 'usertype' => 1);
		$this->id = choosology_experiment_create($this->db, 'testuser', 'Fish & <b>Chips</b>')['id'];
		choosology_db_must($this->db, "UPDATE advscreens SET text = 'A quiet room.' WHERE advused = ?", array((string) $this->id));
		$this->save('public');
	}

	protected function tearDown(): void
	{
		$_SESSION = array();
		choosology_db_exec($this->db, 'DELETE FROM story_reports');
		ChoosologyTestDb::resetFixtures();
	}

	private function save(string $avail): array
	{
		$r = choosology_experiment_settings_save($this->db, 'testuser', $this->id, array('avail' => $avail, 'labels_stated' => 'all'), true);
		$this->assertSame(1, $r['ok'], (string) json_encode($r));
		return $r;
	}

	private function decide(string $action, string $note = ''): array
	{
		return choosology_adventure_review_moderate($this->db, 'adminuser', $action, $this->id, $note);
	}

	private function row(): array
	{
		return (array) choosology_db_one($this->db, 'SELECT * FROM advs WHERE id = ?', array($this->id));
	}

	private function news(): array
	{
		$all = choosology_db_all($this->db, "SELECT to_user, from_user, title, body FROM messages WHERE message_type = 'system' ORDER BY id");
		choosology_db_exec($this->db, 'DELETE FROM messages');
		return $all;
	}

	public function testItGoesBackToItsAuthorWholeWithTheNote(): void
	{
		$this->assertFalse($this->decide('unpublish', '  ')['ok'], 'not without a note');
		$this->assertSame('public', $this->row()['avail']);
		$this->assertTrue($this->decide('unpublish', "Please fix <this>.\nThen try again.")['ok']);
		$row = $this->row();
		$this->assertSame(array('none', 'none', 0, "Please fix <this>.\nThen try again."), array($row['avail'], $row['review_status'], (int) $row['review_hold'], $row['takedown_note']));
		$this->assertSame('A quiet room.', choosology_db_value($this->db, 'SELECT text FROM advscreens WHERE advused = ?', array((string) $this->id)));
		$this->assertSame(array(), choosology_story_review_queue($this->db));

		$told = $this->news();
		$this->assertCount(1, $told);
		$this->assertSame(array('testuser', 'adminuser', t('messages.system.unpublished_subject')), array($told[0]['to_user'], $told[0]['from_user'], $told[0]['title']));
		$this->assertStringContainsString('Please fix &lt;this&gt;.<br>', $told[0]['body']);
		$this->assertStringContainsString('href="#/edit/' . $this->id . '"', $told[0]['body']);
		$this->assertStringNotContainsString('<b>', $told[0]['body']);

		$this->assertFalse($this->decide('unpublish', 'Again')['ok'], 'it is not published now');
		foreach (array('classic', 'lite') as $surface) {
			$html = choosology_takedown_note_html($row, $surface);
			$this->assertStringContainsString('Please fix &lt;this&gt;.', $html);
			$this->assertStringContainsString(th('editor.settings.takedown_again'), $html);
		}
	}

	public function testPublishingItAgainWaitsForAnAdministrator(): void
	{
		$this->decide('unpublish', 'Please fix this.');
		$this->news();
		$this->assertSame(1, $this->save('public')['review_hold']);
		/* Saving it once more doesn't let it out, nor does taking it down and trying again. */
		$this->assertSame(1, $this->save('public')['review_hold']);
		$this->save('private');
		$this->assertSame(1, $this->save('public')['review_hold']);
		$this->assertSame(array(), choosology_db_all($this->db, 'SELECT id FROM advs a WHERE ' . choosology_adventure_discovery_sql('a', true)));
		$waiting = choosology_adventure_review_pending($this->db)[0];
		$this->assertSame(array($this->id, 'Please fix this.', true), array($waiting['id'], $waiting['takedown_note'], $waiting['review_hold']));

		$this->assertTrue($this->decide('accept')['ok']);
		$row = $this->row();
		$this->assertSame(array('public', 0, null, ''), array($row['avail'], (int) $row['review_hold'], $row['takedown_at'], $row['takedown_note']));
		$this->assertSame(array(t('messages.system.republished_subject')), array_column($this->news(), 'title'));
		$this->assertSame('', choosology_takedown_note_html($row, 'classic'));
		$this->save('private');
		$this->assertSame(0, $this->save('public')['review_hold'], 'settled');
	}

	public function testAnyListedStoryAndItsReports(): void
	{
		$this->decide('accept');
		$this->assertFalse($this->decide('reject', 'No')['ok'], 'deleting is for the queue only');
		choosology_db_must($this->db, "INSERT INTO story_reports (adv, reader, status, created_at) VALUES (?, 'reader', 'open', NOW())", array($this->id));
		$this->assertTrue($this->decide('unpublish', 'It breaks the Terms.')['ok']);
		$this->assertSame(array('status' => 'unpublished', 'decided_by' => 'adminuser'), choosology_db_one($this->db, 'SELECT status, decided_by FROM story_reports WHERE adv = ?', array($this->id)));
	}

	public function testOnTheReviewPage(): void
	{
		$cookie = '';
		$send = static function (string $path, ?array $form = null) use (&$cookie): array {
			$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
				'method' => $form === null ? 'GET' : 'POST', 'content' => http_build_query($form ?? array()), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
				'header' => array('Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie),
			))));
			$to = '';
			foreach ($http_response_header as $h) {
				if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $h, $m)) {
					$cookie = $m[1];
				} elseif (preg_match('/^Location: (.*)$/i', $h, $m)) {
					$to = trim($m[1]);
				}
			}
			return array($body, $to);
		};
		$send('/lite/login.php', array('logname' => 'adminuser', 'logpass' => 'testpass'));
		$url = '/storyreview.php?id=' . $this->id;
		$page = $send($url)[0];
		$this->assertSame(1, substr_count($page, 'name="note"'));
		$this->assertStringContainsString('value="reject"', $page);
		$this->decide('accept');
		$page = $send($url)[0];
		$this->assertStringContainsString('value="unpublish"', $page, 'nothing is waiting, but it can still be unpublished');
		$this->assertStringNotContainsString('value="reject"', $page);
		$this->assertStringContainsString('needs a note', $send($url, array('mode' => 'unpublish', 'note' => ''))[0]);
		$this->assertSame('/storyreview.php?done=unpublished', $send($url, array('mode' => 'unpublish', 'note' => 'Please fix this.'))[1]);
		$this->assertSame('none', $this->row()['avail']);
	}
}
