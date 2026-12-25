<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/messagesfunc.php';
require_once CHOOSOLOGY_ROOT . '/lib/experiment-save.php';
require_once CHOOSOLOGY_ROOT . '/lib/label-reports.php';
require_once CHOOSOLOGY_ROOT . '/lib/experiment-delete.php';
require_once CHOOSOLOGY_ROOT . '/lib/story-review.php';

/** Readers suggesting a missing label: the author first, a second reader, then a moderator. */
final class LabelReportsTest extends TestCase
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
		foreach (array('advs', 'advscreens', 'label_reports', 'story_reports', 'messages') as $table) {
			choosology_db_exec($this->db, "DELETE FROM $table");
		}
		$_SESSION = $_COOKIE = array();
	}

	protected function tearDown(): void
	{
		$_SESSION = $_COOKIE = array();
		choosology_db_exec($this->db, 'DELETE FROM label_reports');
		choosology_db_exec($this->db, 'DELETE FROM story_reports');
		ChoosologyTestDb::resetFixtures();
	}

	private function story(string $labels = '', string $stated = 'all', string $avail = 'public'): int
	{
		$id = choosology_experiment_create($this->db, 'testuser', 'Tide & Co')['id'];
		choosology_db_must($this->db, "UPDATE advscreens SET text = 'A quiet room.', name = 'Cellar' WHERE advused = ?", array((string) $id));
		choosology_db_must($this->db, 'UPDATE advs SET content_labels = ?, labels_stated = ?, avail = ? WHERE id = ?', array($labels, $stated, $avail, $id));
		return $id;
	}

	private function suggest(string $reader, int $id, string ...$labels): array
	{
		return choosology_label_report_send($this->db, $reader, $id, $labels);
	}

	private function state(int $id, string $label): string
	{
		return choosology_label_reports($this->db, $id)[$label]['state'] ?? 'none';
	}

	private function adv(int $id): array
	{
		return choosology_db_one($this->db, 'SELECT * FROM advs WHERE id = ?', array($id));
	}

	/** @return list<array<string,mixed>> */
	private function inbox(): array
	{
		return choosology_db_all($this->db, "SELECT from_user, title, body FROM messages WHERE to_user = 'testuser' ORDER BY id");
	}

	private function listed(int $id): bool
	{
		return choosology_db_value($this->db, 'SELECT id FROM advs a WHERE a.id = ?' . choosology_label_reader_sql('a'), array($id)) !== null;
	}

	public function testTheAuthorHearsFirstAndPrivately(): void
	{
		$id = $this->story('violence');
		$screen = (int) $this->adv($id)['begin'];
		$this->assertSame(1, choosology_label_report_send($this->db, 'ann', $id, array('suicide', 'violence', 'made-up'), $screen)['ok']);
		$inbox = $this->inbox();
		$this->assertCount(1, $inbox);
		$this->assertStringContainsString('<strong>Suicide</strong>', $inbox[0]['body']);
		$this->assertStringContainsString('Tide &amp; Co', $inbox[0]['body']);
		$this->assertStringNotContainsString('ann', $inbox[0]['body'] . $inbox[0]['from_user']);
		$html = choosology_label_suggestions_html(choosology_label_reports($this->db, $id), array($screen => 'Cellar'), 'classic');
		$this->assertStringContainsString('“Cellar”', $html);
		$this->assertStringNotContainsString('ann', str_replace('Cancel', '', strip_tags($html)));
		$this->assertStringNotContainsString(t('labels.story.mentioned', array('n' => 1)), choosology_label_suggest_html($this->db, $this->adv($id), '', 'classic'), 'nobody else is told');

		/* Meanwhile it's kept from people who avoid it, and from Home. */
		$this->assertTrue($this->listed($id));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:hide';
		$this->assertFalse($this->listed($id));
		$this->assertSame(array('explicit' => false, 'labels' => array(), 'unsaid' => true), choosology_labels_heads_up($this->adv($id), ''));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'abuse:hide';
		$this->assertTrue($this->listed($id));

		/* A second voice doesn't send a second notice. */
		$this->suggest('bob', $id, 'suicide');
		$this->assertCount(1, $this->inbox());
		$this->assertSame(2, choosology_label_reports($this->db, $id)['suicide']['readers']);
	}

	public function testWhoCanSuggestWhat(): void
	{
		$id = $this->story('violence');
		$this->assertSame(0, $this->suggest('testuser', $id, 'suicide')['ok'], 'not the author');
		$this->assertSame(0, $this->suggest('', $id, 'suicide')['ok'], 'not a visitor');
		$this->assertSame(0, $this->suggest('ann', $id, 'violence')['ok'], 'it has that one');
		$this->assertSame(1, $this->suggest('ann', $id, 'suicide')['ok']);
		$this->assertSame(t('labels.suggest.error_none'), $this->suggest('ann', $id, 'suicide')['error'], 'once each');
		$this->assertSame(0, $this->suggest('ann', $this->story('', 'all', 'private'), 'suicide')['ok']);
		$unsaid = $this->story('', 'unsaid');
		$this->assertSame(array('explicit'), choosology_label_report_offered($this->adv($unsaid), array(), 'ann'), 'they have declined to say about the others');
		for ($i = 0; $i < 3; $i++) {
			$last = $this->suggest('bob', $this->story(), 'violence', 'abuse', 'eating', 'addiction', 'language', 'hate', 'self_harm');
		}
		$this->assertSame(t('labels.suggest.error_limit'), $last['error']);
	}

	public function testTheAuthorAddsIt(): void
	{
		$id = $this->story();
		$this->suggest('ann', $id, 'suicide');
		$this->assertSame(1, choosology_experiment_settings_save($this->db, 'testuser', $id, array('content_labels' => array('suicide')), true)['ok']);
		$this->assertSame('added', $this->state($id, 'suicide'));
		$this->assertSame('', $this->adv($id)['labels_suggested']);
		/* Taken off again, it counts as a no: the next reader brings it to the lab. */
		choosology_experiment_settings_save($this->db, 'testuser', $id, array('content_labels' => array()), true);
		$this->assertSame('declined', $this->state($id, 'suicide'));
		$this->suggest('bob', $id, 'suicide');
		$this->assertSame('disputed', $this->state($id, 'suicide'));
	}

	public function testTheAuthorSaysNoAndTheLabDecides(): void
	{
		$id = $this->story();
		$this->suggest('ann', $id, 'suicide');
		$this->assertFalse(choosology_label_report_decline($this->db, 'ann', $id, 'suicide'), 'only the author');
		$this->assertFalse(choosology_label_reports_waiting($this->db)[0]['needs_lab']);
		$this->assertTrue(choosology_label_report_decline($this->db, 'testuser', $id, 'suicide'));
		$this->assertSame('', $this->adv($id)['labels_suggested']);
		$this->assertSame(array(), choosology_label_reports_waiting($this->db));

		$this->suggest('bob', $id, 'suicide');
		$this->assertCount(1, $this->inbox());
		$this->assertTrue(choosology_label_reports_waiting($this->db)[0]['needs_lab']);
		$this->assertFalse(choosology_label_report_decline($this->db, 'testuser', $id, 'suicide'), 'not theirs to decide now');
		$this->assertTrue(choosology_label_report_settle($this->db, 'adminuser', $id, 'suicide', true)['ok']);
		$this->assertSame('suicide', $this->adv($id)['content_labels']);
		$this->assertSame('adminuser', $this->inbox()[1]['from_user'], 'they can answer it');
		/* It stays on whatever the form says, and the form says why. */
		$this->assertSame(1, choosology_experiment_settings_save($this->db, 'testuser', $id, array('content_labels' => array('language')), true)['ok']);
		$this->assertSame('suicide,language', $this->adv($id)['content_labels']);
		$this->assertSame(array('suicide'), choosology_label_reports_upheld($this->db, $id));
		$this->assertMatchesRegularExpression('/value="suicide" checked disabled/', choosology_labels_author_fields_html(array('suicide'), 'all', array('check' => '', 'hint' => '', 'checks' => ''), false, array('suicide')));
	}

	public function testTurnedDownByTheLabItCantBeSuggestedAgain(): void
	{
		$id = $this->story();
		$this->suggest('ann', $id, 'explicit');
		$this->assertTrue(choosology_label_reports_waiting($this->db)[0]['needs_lab'], 'the explicit label always is');
		$this->assertFalse(choosology_label_report_decline($this->db, 'testuser', $id, 'explicit'));
		choosology_label_report_settle($this->db, 'adminuser', $id, 'explicit', false);
		$this->assertSame(0, $this->suggest('bob', $id, 'explicit')['ok']);
		$this->assertSame('', $this->adv($id)['labels_suggested'] . $this->adv($id)['content_labels']);
		$this->assertFalse(choosology_label_report_settle($this->db, 'adminuser', $id, 'explicit', true)['ok'], 'decided once');
	}

	public function testReadersSeeAMentionAfterAWeekAndASecondVoice(): void
	{
		$id = $this->story();
		$seen = fn(): array => choosology_label_report_mentioned($this->adv($id), choosology_label_reports($this->db, $id), time());
		$this->suggest('ann', $id, 'suicide', 'explicit');
		choosology_db_exec($this->db, 'UPDATE label_reports SET created_at = DATE_SUB(NOW(), INTERVAL 8 DAY)');
		$this->assertSame(array(), $seen(), 'one reader is not enough');
		$this->suggest('bob', $id, 'suicide', 'explicit');
		$this->assertSame(array('suicide'), $seen(), 'the explicit one waits for the lab');
		$this->assertStringContainsString(t('labels.story.mentioned', array('n' => 1)), choosology_label_suggest_html($this->db, $this->adv($id), '', 'classic'));
		choosology_db_exec($this->db, 'UPDATE label_reports SET created_at = NOW()');
		$this->assertSame(array(), $seen(), 'the author gets a week');
		choosology_db_exec($this->db, 'UPDATE label_reports SET created_at = DATE_SUB(NOW(), INTERVAL 8 DAY)');
		choosology_label_report_decline($this->db, 'testuser', $id, 'suicide');
		$this->assertSame(array(), $seen());
	}

	public function testAModeratorLabelingAnOldStoryAnswersThem(): void
	{
		$id = $this->story('', '');
		$this->suggest('ann', $id, 'suicide', 'abuse');
		$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id, '', array('suicide'))['ok']);
		$this->assertSame(array('added', 'dismissed', ''), array($this->state($id, 'suicide'), $this->state($id, 'abuse'), $this->adv($id)['labels_suggested']));
	}

	public function testNothingIsLeftBehind(): void
	{
		$id = $this->story();
		$this->suggest('ann', $id, 'suicide');
		$this->suggest('bob', $id, 'abuse');
		choosology_label_reports_remove_account($this->db, 'ann');
		$this->assertSame('abuse', $this->adv($id)['labels_suggested']);
		choosology_experiment_delete($this->db, $id, 'testuser');
		$this->assertSame(0, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM label_reports'));
	}

	/** @return list<string> */
	private function reports(int $id): array
	{
		return array_column(choosology_db_all($this->db, 'SELECT status FROM story_reports WHERE adv = ? ORDER BY id', array($id)), 'status');
	}

	public function testAReportGoesToTheAdminsAndNotTheAuthor(): void
	{
		$id = $this->story();
		$this->assertSame(1, choosology_story_report_send($this->db, 'ann', $id, " Look <b>here</b>\n", (int) $this->adv($id)['begin'])['ok']);
		$this->assertSame(array(), $this->inbox());
		$told = choosology_db_all($this->db, "SELECT to_user, from_user, title, body FROM messages");
		$this->assertSame(array('adminuser'), array_column($told, 'to_user'));
		$this->assertStringContainsString('Look &lt;b&gt;here&lt;/b&gt;', $told[0]['body']);
		$this->assertStringContainsString("storyreview.php?id=$id", $told[0]['body']);
		$this->assertSame('none', $this->adv($id)['review_status'], 'one report changes nothing by itself');
		$this->assertTrue($this->listed($id));

		$this->assertSame(0, choosology_story_report_send($this->db, 'ann', $id, '')['ok'], 'once at a time');
		$this->assertSame(0, choosology_story_report_send($this->db, 'testuser', $id, '')['ok'], 'not your own');
		$this->assertSame(0, choosology_story_report_send($this->db, '', $id, '')['ok'], 'not a visitor');
		$this->assertSame(1, choosology_story_report_send($this->db, 'bob', $id, '')['ok']);
		$this->assertSame(1, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM messages'), 'one message a story');
		$other = $this->story('', '');
		$this->assertSame(array($id, $other), choosology_story_review_queue($this->db), 'reported ones first');

		$this->assertTrue(choosology_story_report_settle($this->db, 'adminuser', $id, 'close')['ok']);
		$this->assertSame(array('closed', 'closed'), $this->reports($id));
		$this->assertSame(array($other), choosology_story_review_queue($this->db));
		$this->assertSame(1, choosology_story_report_send($this->db, 'ann', $id, 'again')['ok']);
	}

	public function testHidingAReportedStoryLastsUntilAnAdminDecides(): void
	{
		$id = $this->story();
		choosology_story_report_send($this->db, 'ann', $id, '');
		$this->assertTrue(choosology_story_report_settle($this->db, 'adminuser', $id, 'hold')['ok']);
		$this->assertSame(1, (int) $this->adv($id)['review_hold']);
		$this->assertFalse(choosology_story_report_settle($this->db, 'adminuser', $id, 'close')['ok'], 'it is decided in the queue');
		/* Its author saving it, or taking it down and putting it back, doesn't bring it back. */
		foreach (array(array('title' => 'Neap'), array('avail' => 'none'), array('avail' => 'public')) as $save) {
			$this->assertSame(1, choosology_experiment_settings_save($this->db, 'testuser', $id, $save, true)['ok']);
		}
		$this->assertSame(array('public', 1), array($this->adv($id)['avail'], (int) $this->adv($id)['review_hold']));
		$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id)['ok']);
		$this->assertSame(0, (int) $this->adv($id)['review_hold']);
		$this->assertSame(array('closed'), $this->reports($id));
	}

	public function testReportsOutliveTheStory(): void
	{
		$id = $this->story();
		choosology_story_report_send($this->db, 'ann', $id, '');
		choosology_story_report_settle($this->db, 'adminuser', $id, 'hold');
		$this->assertTrue(choosology_adventure_review_moderate($this->db, 'adminuser', 'reject', $id, 'Not allowed here.')['ok']);
		$this->assertSame(array('removed'), $this->reports($id));
		$own = $this->story();
		choosology_story_report_send($this->db, 'ann', $own, '');
		choosology_experiment_delete($this->db, $own, 'testuser');
		$this->assertSame(array('gone'), $this->reports($own));
		choosology_story_reports_remove_account($this->db, 'ann');
		$this->assertSame(array('[deleted user]'), array_column(choosology_db_all($this->db, 'SELECT DISTINCT reader FROM story_reports'), 'reader'));

		/* Labeling an old story isn't an answer to a report about it. */
		$old = $this->story('', '');
		choosology_story_report_send($this->db, 'bob', $old, '');
		choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $old, '', array());
		$this->assertSame(array('open'), $this->reports($old));
	}
}
