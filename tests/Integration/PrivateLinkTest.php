<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/experiment-save.php';
require_once CHOOSOLOGY_ROOT . '/lib/private-link.php';
require_once CHOOSOLOGY_ROOT . '/lib/adventure-review-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/label-reports.php';
require_once CHOOSOLOGY_ROOT . '/lib/story-review.php';

/** Private stories open for whoever has the link, which has a key and not the story's number. */
final class PrivateLinkTest extends TestCase
{
	private mysqli $db;
	private int $id;
	/** @var array<string,string> */
	private array $cookies = array();

	protected function setUp(): void
	{
		ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		$GLOBALS['db'] = $this->db;
		$_SESSION = array();
		$this->id = choosology_experiment_create($this->db, 'testuser', 'The Hidden Door')['id'];
		choosology_db_must($this->db, "UPDATE advscreens SET text = 'A quiet room.' WHERE advused = ?", array((string) $this->id));
	}

	protected function tearDown(): void
	{
		$_SESSION = array();
		ChoosologyTestDb::resetFixtures();
	}

	private function save(string $avail): array
	{
		$r = choosology_experiment_settings_save($this->db, 'testuser', $this->id, array('avail' => $avail, 'labels_stated' => 'all'), true);
		$this->assertSame(1, $r['ok'], (string) json_encode($r));
		return $r;
	}

	private function key(): string
	{
		return (string) choosology_db_value($this->db, 'SELECT share_key FROM advs WHERE id = ?', array($this->id));
	}

	private function get(string $path, string $who = 'reader', ?array $form = null): string
	{
		$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
			'method' => $form === null ? 'GET' : 'POST', 'content' => http_build_query($form ?? array()), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
			'header' => array('Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . ($this->cookies[$who] ?? '')),
		))));
		foreach ($http_response_header as $h) {
			if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i', $h, $m)) {
				$this->cookies[$who] = $m[1];
			}
		}
		return $body;
	}

	public function testKeysCannotBeGuessedOrTakenForNumbers(): void
	{
		$keys = array_map(static fn(): string => choosology_private_key_new(), range(1, 200));
		$this->assertCount(200, array_unique($keys));
		foreach ($keys as $key) {
			$this->assertMatchesRegularExpression(CHOOSOLOGY_PRIVATE_KEY, $key);
		}
		$this->assertSame(0, choosology_private_link_open($this->db, (string) $this->id));
		$this->assertSame(0, choosology_private_link_open($this->db, ''));
		$this->assertSame(0, choosology_private_link_open($this->db, $keys[0]));
	}

	public function testOnlyThePrivateHaveOneAndItStaysTheSame(): void
	{
		$this->assertSame('', $this->save('public')['private_link']);
		$this->assertSame('', $this->key(), 'made only when needed');
		$url = $this->save('private')['private_link'];
		$this->assertStringEndsWith('lite/view.php?key=' . $this->key(), $url);
		$this->assertStringNotContainsString((string) $this->id, str_replace($this->key(), '', parse_url($url, PHP_URL_QUERY)));
		$this->assertSame('', $this->save('none')['private_link']);
		$this->assertSame($url, $this->save('private')['private_link']);
	}

	public function testTheNumberOpensNothingAndTheKeyOpensItInBothViews(): void
	{
		$this->save('private');
		$key = $this->key();
		foreach (array('/lite/view.php?id=', '/view.php?id=') as $page) {
			$this->assertStringNotContainsString('A quiet room.', $this->get($page . $this->id), $page);
		}
		$this->assertStringNotContainsString('A quiet room.', $this->get('/lite/view.php?key=' . choosology_private_key_new()));

		$page = $this->get("/lite/view.php?key=$key", 'lite');
		$this->assertStringContainsString('A quiet room.', $page);
		$this->assertStringContainsString('noindex', $page);
		$this->assertStringNotContainsString('data-share-url', $page, 'handing it out is up to its author');
		$this->assertStringContainsString('#/view/' . $key, $page, 'on to Classic, or switching view, by the key');
		$this->assertStringNotContainsString('view.php?id=' . $this->id, $page);

		$page = $this->get("/view.php?id=$key", 'classic');
		$this->assertStringContainsString('A quiet room.', $page);
		$this->assertStringContainsString("data-story='$key'", $page);
		/* The next screens are asked for by number. */
		$begin = (int) choosology_db_value($this->db, 'SELECT begin FROM advs WHERE id = ?', array($this->id));
		$this->assertStringContainsString('A quiet room.', $this->get("/ajax/screenajax.php?screen=$begin", 'classic'));
		$this->assertStringNotContainsString('A quiet room.', $this->get("/ajax/screenajax.php?screen=$begin", 'nobody'));

		/* The same link after it is published: an ordinary story, by its number. */
		$this->save('public');
		$this->assertStringContainsString("data-story='" . $this->id . "'", $this->get("/view.php?id=$key", 'classic'));

		foreach (array('none', 'taken down') as $closed) {
			$this->save($closed === 'none' ? 'none' : 'private');
			choosology_db_must($this->db, 'UPDATE advs SET takedown_at = ? WHERE id = ?', array($closed === 'none' ? null : '2026-01-01 00:00:00', $this->id));
			foreach (array("/lite/view.php?key=$key", "/view.php?id=$key") as $path) {
				$this->assertStringNotContainsString('A quiet room.', $this->get($path, 'lite'), "$closed $path");
			}
		}
	}

	public function testItsAuthorFindsTheLinkInTheSettingsAndWhenReadingIt(): void
	{
		$this->get('/lite/login.php', 'testuser', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$pages = array("/vised/advsettings.php?advid={$this->id}", "/lite/story-settings.php?id={$this->id}", "/view.php?id={$this->id}", "/lite/view.php?id={$this->id}");
		foreach ($pages as $path) {
			$this->assertStringNotContainsString('view.php?key=', $this->get($path, 'testuser'), $path);
		}
		$this->save('private');
		foreach ($pages as $path) {
			$this->assertStringContainsString('lite/view.php?key=' . $this->key(), $this->get($path, 'testuser'), $path);
		}
	}

	public function testWhatNeedsOptingInStillDoes(): void
	{
		$this->save('private');
		$_SESSION = array();
		$row = fn(): array => (array) choosology_db_one($this->db, 'SELECT * FROM advs WHERE id = ?', array($this->id));
		$this->assertFalse(choosology_adventure_can_view($row(), ''));
		choosology_private_link_open($this->db, $this->key());
		$this->assertTrue(choosology_adventure_can_view($row(), ''));
		choosology_db_must($this->db, "UPDATE advs SET content_labels = 'explicit' WHERE id = ?", array($this->id));
		$this->assertFalse(choosology_adventure_can_view($row(), ''));
		$this->assertTrue(choosology_labels_heads_up($row(), '')['explicit'], 'and says why');
		choosology_db_must($this->db, "UPDATE advs SET content_labels = '', restricted_mark = 1 WHERE id = ?", array($this->id));
		$this->assertFalse(choosology_adventure_can_view($row(), ''));
		$_SESSION['view_restricted'] = 1;
		$this->assertTrue(choosology_adventure_can_view($row(), ''));
		/* A new key: the old link is worth nothing. */
		choosology_db_must($this->db, 'UPDATE advs SET share_key = ? WHERE id = ?', array(choosology_private_key_new(), $this->id));
		$this->assertFalse(choosology_adventure_can_view($row(), ''));
	}

	public function testANewLinkEndsTheOldOneAtOnce(): void
	{
		$this->save('private');
		$old = $this->key();
		$this->assertStringContainsString('A quiet room.', $this->get("/lite/view.php?key=$old"));
		$this->assertFalse(choosology_private_link_reset($this->db, 'adminuser', $this->id), 'only its author');

		$this->get('/lite/login.php', 'testuser', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$settings = "/lite/story-settings.php?id={$this->id}";
		$page = $this->get($settings, 'testuser');
		$this->assertStringContainsString(th('editor.settings.new_link_sure'), $page);
		preg_match('/name="token" value="([^"]+)"/', $page, $m);
		$page = $this->get($settings, 'testuser', array('op' => 'newlink', 'token' => $m[1], 'title' => 'Half-typed', 'avail' => 'private'));
		$new = $this->key();
		$this->assertNotSame($old, $new);
		$this->assertStringContainsString("view.php?key=$new", $page);
		$this->assertStringContainsString(th('editor.settings.new_link_done'), $page);
		$this->assertStringContainsString('Half-typed', $page, 'what was being typed stays');

		/* Someone who was reading by the old link is out too. */
		foreach (array("key=$old", "id={$this->id}") as $address) {
			$this->assertStringNotContainsString('A quiet room.', $this->get("/lite/view.php?$address"), $address);
		}
		$this->assertStringContainsString('A quiet room.', $this->get("/lite/view.php?key=$new"));
		$this->save('public');
		$this->assertFalse(choosology_private_link_reset($this->db, 'testuser', $this->id), 'nothing to replace');
	}

	public function testAReportedPrivateStoryIsReviewedAndStaysPrivate(): void
	{
		choosology_db_exec($this->db, 'DELETE FROM story_reports');
		choosology_db_exec($this->db, 'DELETE FROM messages');
		$this->save('private');
		$row = fn(): array => (array) choosology_db_one($this->db, 'SELECT * FROM advs WHERE id = ?', array($this->id));
		$news = fn(): array => array_column(choosology_db_all($this->db, "SELECT title FROM messages WHERE to_user = 'testuser' AND message_type = 'system' ORDER BY id"), 'title');
		$decide = fn(string $action, string $note = ''): bool => choosology_adventure_review_moderate($this->db, 'adminuser', $action, $this->id, $note)['ok'];

		/* Only someone who was given the link can report it, and only a report opens it to review. */
		$this->assertSame(0, choosology_story_report_send($this->db, 'ann', $this->id, 'x')['ok']);
		$this->assertNull(choosology_story_review_open($this->db, $this->id));
		$this->assertFalse($decide('unpublish', 'x'));
		choosology_private_link_open($this->db, $this->key());
		$html = choosology_label_suggest_html($this->db, $row(), 'ann', 'classic');
		$this->assertStringContainsString(th('labels.report.send'), $html);
		$this->assertStringNotContainsString('content_labels', $html);
		$this->assertSame('', choosology_label_suggest_html($this->db, $row(), '', 'classic'));
		$this->assertSame(1, choosology_story_report_send($this->db, 'ann', $this->id, 'Look')['ok']);
		$this->assertNotNull(choosology_story_review_open($this->db, $this->id));
		$this->assertContains($this->id, choosology_story_review_queue($this->db));

		/* Hidden while they decide: the link is closed, and saving its settings doesn't open it. */
		$this->assertTrue(choosology_story_report_settle($this->db, 'adminuser', $this->id, 'hold')['ok']);
		$this->assertFalse(choosology_adventure_can_view($row(), 'ann'));
		$saved = $this->save('private');
		$this->assertSame(array(1, ''), array($saved['review_hold'], $saved['private_link']));
		$this->assertSame('editor.settings.review_held_private', choosology_listed_note_key($row()));

		/* Nothing wrong with it: private as before, never published by accepting it. */
		$this->assertFalse($decide('accept_restricted'));
		$this->assertTrue($decide('accept'));
		$this->assertSame('private', $row()['avail']);
		$this->assertTrue(choosology_adventure_can_view($row(), 'ann'));
		$this->assertNull(choosology_story_review_open($this->db, $this->id), 'nobody\'s business again');
		$this->assertSame(array(), $news());

		/* Unpublished for it: sharing it again waits for an administrator, by its link too. */
		choosology_story_report_send($this->db, 'ann', $this->id, 'Again');
		$this->assertTrue($decide('unpublish', 'Please fix this.'));
		$this->assertSame('none', $row()['avail']);
		$this->assertSame(1, $this->save('private')['review_hold']);
		$this->assertContains($this->id, choosology_story_review_queue($this->db));
		$this->assertTrue($decide('accept'));
		$this->assertNotSame('', choosology_private_link_url($this->db, $row()));

		choosology_story_report_send($this->db, 'ann', $this->id, 'And again');
		choosology_story_report_settle($this->db, 'adminuser', $this->id, 'hold');
		$this->assertTrue($decide('reject', 'No.'));
		$this->assertSame(array(t('messages.system.unpublished_subject'), t('messages.system.relinked_subject'), t('messages.system.deleted_subject')), $news());
		choosology_db_exec($this->db, 'DELETE FROM story_reports');
	}
}
