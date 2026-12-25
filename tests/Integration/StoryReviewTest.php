<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/experiment-save.php';
require_once CHOOSOLOGY_ROOT . '/lib/story-review.php';

/** The Adventure Review queue with the stories nobody has labelled, and reading one as a document. */
final class StoryReviewTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test database unavailable');
		}
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		$GLOBALS['db'] = $this->db;
		foreach (array('advs', 'advscreens') as $table) {
			choosology_db_exec($this->db, "DELETE FROM $table");
		}
		$_SESSION = array('user' => 'adminuser', 'usertype' => 1);
	}

	protected function tearDown(): void
	{
		$_SESSION = array();
		ChoosologyTestDb::resetFixtures();
	}

	private function story(string $title, string $avail, string $stated, array $more = array()): int
	{
		$id = choosology_experiment_create($this->db, 'testuser', $title)['id'];
		choosology_db_must($this->db, "UPDATE advscreens SET text = 'A quiet room.' WHERE advused = ?", array((string) $id));
		foreach (array('avail' => $avail, 'labels_stated' => $stated) + $more as $column => $value) {
			choosology_db_must($this->db, "UPDATE advs SET `$column` = ? WHERE id = ?", array($value, $id));
		}
		return $id;
	}

	/** @return array<string,mixed> */
	private function row(int $id): array
	{
		return choosology_db_one($this->db, 'SELECT avail, content_labels, labels_stated, labels_by, review_status FROM advs WHERE id = ?', array($id));
	}

	public function testUnlabelledStoriesWaitAfterTheNewOnes(): void
	{
		$quiet = $this->story('Old, seldom played', 'public', '');
		$played = $this->story('Old, much played', 'restricted', '', array('play_starts' => 50));
		$new = $this->story('New', 'public', 'all', array('review_status' => 'pending', 'published' => '2026-01-01 00:00:00'));
		$held = $this->story('Held', 'public', 'all', array('review_status' => 'pending', 'review_hold' => 1, 'published' => '2026-02-01 00:00:00'));
		$this->story('Labelled', 'public', 'all');
		$this->story('Draft', 'none', '');
		$this->story('Private', 'private', '');
		$queue = choosology_story_review_queue($this->db);
		$this->assertSame(array($held, $new, $played, $quiet), $queue);
		$this->assertSame(array($played, $quiet), array_column(choosology_story_review_unlabelled($this->db), 'id'));
		$this->assertSame($new, choosology_story_review_after($queue, $held));
		$this->assertSame($held, choosology_story_review_after($queue, $quiet));
		$this->assertNull(choosology_story_review_after(array(5), 5));
	}

	public function testAModeratorLabelsAnOldStory(): void
	{
		$id = $this->story('Old', 'public', '');
		$this->assertFalse(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id)['ok'], 'not without saying what is in it');
		$this->assertSame('', $this->row($id)['labels_stated']);
		$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id, '', array('suicide', 'made-up'))['ok']);
		$this->assertSame(array('avail' => 'public', 'content_labels' => 'suicide', 'labels_stated' => 'all', 'labels_by' => 'adminuser', 'review_status' => 'cleared'), $this->row($id));
		$this->assertSame(array(), choosology_story_review_queue($this->db));
		$this->assertFalse(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id, '', array())['ok'], 'once');

		/* Its author may know better; from then on the answer is theirs. */
		$this->assertStringContainsString(t('labels.author.by_lab'), choosology_labels_author_fields_html(array(), 'all', array('check' => '', 'hint' => '', 'checks' => ''), true));
		$this->assertSame(1, choosology_experiment_settings_save($this->db, 'testuser', $id, array('content_labels' => array('abuse')), true)['ok']);
		$this->assertSame(array('abuse', ''), array($this->row($id)['content_labels'], $this->row($id)['labels_by']));
	}

	public function testAnAuthorsOwnAnswerIsNeverChanged(): void
	{
		$id = $this->story('New', 'public', 'unsaid', array('review_status' => 'pending', 'content_labels' => 'violence'));
		$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id, '', array('suicide'))['ok']);
		$this->assertSame(array('violence', 'unsaid', ''), array($this->row($id)['content_labels'], $this->row($id)['labels_stated'], $this->row($id)['labels_by']));
	}

	public function testOnlyListedStoriesOpen(): void
	{
		$this->assertNotNull(choosology_story_review_open($this->db, $this->story('A', 'public', '')));
		$this->assertNull(choosology_story_review_open($this->db, $this->story('B', 'private', '')));
		$this->assertNull(choosology_story_review_open($this->db, $this->story('C', 'none', '')));
	}

	public function testFoundWordsAreMarkedWithoutHarmingThePage(): void
	{
		$marks = new ChoosologyStoryReviewMarks(array(
			array('check' => 'labels', 'category' => 'label', 'label' => 'suicide', 'items' => array(array('word' => 'killed himself'))),
			array('check' => 'language', 'category' => 'strong', 'label' => 'language', 'items' => array(array('word' => 'shit'))),
			array('check' => 'empty_screens', 'category' => 'empty', 'items' => array(array('word' => ''))),
		));
		$this->assertSame('<p title="shit">He <mark id="found-suicide-1" title="Suicide">killed  himself</mark> &amp; &lt;b&gt; <mark id="found-language-1" title="Strong language">SHIT</mark>, Matsushita.</p>',
			$marks->in('<p title="shit">He killed  himself &amp; &lt;b&gt; SHIT, Matsushita.</p>'));
		$marks->in('shit');
		$this->assertSame(array('suicide' => 1, 'language' => 2), $marks->count);
		$this->assertSame('<p>x &amp; y</p>', (new ChoosologyStoryReviewMarks(array()))->in('<p>x &amp; y</p>'));
	}

	public function testThePageIsForAdminsAndGoesOnToTheNext(): void
	{
		$first = $this->story('First', 'public', '', array('play_starts' => 9));
		$second = $this->story('Second', 'public', '');
		choosology_db_must($this->db, 'UPDATE advscreens SET text = ? WHERE advused = ?', array('<p>He killed himself.</p>', (string) $first));
		$cookies = array();
		$send = static function (string $path, ?array $form = null) use (&$cookies): array {
			$body = file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
				'method' => $form === null ? 'GET' : 'POST', 'content' => $form === null ? '' : http_build_query($form), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
				'header' => array('Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . implode('; ', array_map(static fn($k, $v) => "$k=$v", array_keys($cookies), $cookies))),
			))));
			$to = '';
			foreach ($http_response_header as $h) {
				if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $h, $m)) {
					$cookies[$m[1]] = $m[2];
				} elseif (preg_match('/^Location: (.*)$/i', $h, $m)) {
					$to = trim($m[1]);
				}
			}
			return array((string) $body, $to);
		};
		$this->assertSame('/index.php', $send('/storyreview.php')[1]);
		$send('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
		$this->assertSame('/index.php', $send("/storyreview.php?id=$first", array('mode' => 'reject', 'note' => 'x'))[1]);
		$cookies = array();
		$send('/lite/login.php', array('logname' => 'adminuser', 'logpass' => 'testpass'));
		$page = $send('/storyreview.php')[0];
		$this->assertStringContainsString('<a href="#found-suicide-1">1</a>', $page);
		$this->assertStringContainsString('1 of 2 in the queue', $page);
		$this->assertSame("/storyreview.php?done=saved&id=$second", $send("/storyreview.php?id=$first", array('mode' => 'accept', 'content_labels' => array('suicide')))[1]);
		$this->assertSame('suicide', $this->row($first)['content_labels']);
		$this->assertStringContainsString('A brief note', $send("/storyreview.php?id=$second", array('mode' => 'reject', 'note' => ' '))[0]);
		$this->assertSame('', $this->row($second)['labels_stated']);
	}
}
