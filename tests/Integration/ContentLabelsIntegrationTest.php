<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/experiment-save.php';
require_once CHOOSOLOGY_ROOT . '/lib/home-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/daily-adventure.php';
require_once CHOOSOLOGY_ROOT . '/lib/follow-helpers.php';
require_once CHOOSOLOGY_ROOT . '/lib/story-suggestions.php';

/** Content labels against choosology_test: publishing with them, and lists that keep to what a reader chose. */
final class ContentLabelsIntegrationTest extends TestCase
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
		foreach (array('advs', 'advscreens', 'daily_adventures', 'ratings') as $table) {
			choosology_db_exec($this->db, "DELETE FROM $table");
		}
		choosology_db_exec($this->db, 'UPDATE users SET label_prefs = NULL, view_restricted = 0');
		$_SESSION = array();
		$_COOKIE = array();
	}

	protected function tearDown(): void
	{
		$_SESSION = array();
		$_COOKIE = array();
	}

	private function story(string $text, string $labels = '', string $stated = '', string $avail = 'none'): int
	{
		$id = choosology_experiment_create($this->db, 'testuser', 'Tide')['id'];
		choosology_db_must($this->db, 'UPDATE advscreens SET text = ? WHERE advused = ?', array($text, (string) $id));
		choosology_db_must($this->db, 'UPDATE advs SET content_labels = ?, labels_stated = ?, avail = ? WHERE id = ?', array($labels, $stated, $avail, $id));
		return $id;
	}

	private function save(int $id, array $data): array
	{
		return choosology_experiment_settings_save($this->db, 'testuser', $id, $data, true);
	}

	private function row(int $id): array
	{
		return choosology_db_one($this->db, 'SELECT avail, content_labels, labels_stated, review_status, review_hold FROM advs WHERE id = ?', array($id));
	}

	/** @return list<int> */
	private function browse(): array
	{
		return array_map('intval', array_column(choosology_db_all($this->db, 'SELECT id FROM advs a WHERE ' . choosology_adventure_discovery_sql('a') . choosology_label_reader_sql('a') . ' ORDER BY id'), 'id'));
	}

	public function testAPublicStoryNeedsAnAnswerAndAPrivateOneDoesNot(): void
	{
		$id = $this->story('A quiet room.');
		$this->assertSame('labels', $this->save($id, array('avail' => 'public'))['field']);
		$this->assertSame(1, $this->save($id, array('avail' => 'private'))['ok']);
		$this->assertSame(1, $this->save($id, array('avail' => 'public', 'labels_stated' => 'all'))['ok']);
		$this->assertSame(array('avail' => 'public', 'content_labels' => '', 'labels_stated' => 'all', 'review_status' => 'pending', 'review_hold' => 0), array_replace($this->row($id), array('review_hold' => (int) $this->row($id)['review_hold'])));
		$old = $this->story('A quiet room.', '', '', 'public');
		$this->assertSame(1, $this->save($old, array('title' => 'High Tide'))['ok'], 'an old story can still be renamed');
	}

	public function testALabelledStoryIsNeverHeldAndAnUnlabelledExplicitOneIs(): void
	{
		$text = 'An orgasm. A blowjob. Your erection.';
		$id = $this->story($text);
		$honest = $this->save($id, array('avail' => 'public', 'labels_stated' => 'all', 'content_labels' => array('explicit')));
		$this->assertSame(array(1, 0), array($honest['ok'], $honest['review_hold']));

		$id = $this->story($text);
		$form = array('avail' => 'public', 'labels_stated' => 'unsaid', 'content_labels' => array());
		$asked = $this->save($id, $form);
		$this->assertSame(array('explicit'), array_column($asked['check']['findings'], 'label'));
		$this->assertSame('none', $this->row($id)['avail'], 'nothing is saved until they have seen it');
		$this->assertSame(1, $this->save($id, $form + array('check_ack' => $asked['check']['fingerprint']))['review_hold']);
		$this->assertSame(array('unlabelled_explicit'), array_column(choosology_adventure_review_pending($this->db), 'hold_reasons', 'id')[$id]);
		$this->assertNotContains($id, $this->browse());
		$this->assertSame(0, $this->save($id, array('content_labels' => array('explicit')))['review_hold'], 'labelling it lets it through');

		/* Cleared, and then the label taken off: back to a person, once the author has been told. */
		choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id);
		$this->assertSame(1, $this->save($id, array('title' => 'Neap'))['ok']);
		$this->assertSame('cleared', $this->row($id)['review_status']);
		$off = $this->save($id, array('content_labels' => array()));
		$this->assertArrayHasKey('check', $off);
		$this->assertSame(1, $this->save($id, array('content_labels' => array(), 'check_ack' => $off['check']['fingerprint']))['review_hold']);
	}

	public function testExplicitWithSomeoneUnder18WaitsWhateverItsLabels(): void
	{
		$id = $this->story('An orgasm. A blowjob. She is only fifteen.');
		$form = array('avail' => 'public', 'labels_stated' => 'all', 'content_labels' => array('explicit'));
		$asked = $this->save($id, $form);
		$this->assertSame(array('minor'), array_column($asked['check']['findings'], 'category'));
		$this->assertSame(1, $this->save($id, $form + array('check_ack' => $asked['check']['fingerprint']))['review_hold']);
		/* A person decided: saving it again doesn't send it back. */
		choosology_adventure_review_moderate($this->db, 'adminuser', 'accept', $id);
		$this->assertSame(0, $this->save($id, array('title' => 'Neap'))['review_hold']);
	}

	public function testAnOldListedStoryIsNotHeldBehindItsAuthorsBack(): void
	{
		$id = $this->story('An orgasm. A blowjob. Your erection.', '', '', 'public');
		choosology_db_exec($this->db, "UPDATE advs SET review_status = 'pending' WHERE id = ?", array($id));
		$this->assertArrayHasKey('check', $this->save($id, array('title' => 'Neap')));
		$this->assertContains($id, $this->browse());
	}

	public function testListsKeepToWhatAReaderChose(): void
	{
		$clean = $this->story('x', '', 'all', 'public');
		$sad = $this->story('x', 'suicide', 'all', 'public');
		$unsaid = $this->story('x', '', 'unsaid', 'public');
		$old = $this->story('x', '', '', 'public');
		$explicit = $this->story('x', 'explicit', 'all', 'public');
		$this->assertSame(array($clean, $sad, $unsaid, $old), $this->browse());
		$this->assertSame(0, choosology_labels_hidden_count($this->db));

		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:hide';
		$this->assertSame(array($clean), $this->browse());
		$this->assertSame(3, choosology_labels_hidden_count($this->db));
		$this->assertSame(1, choosology_home_story_count($this->db));
		$this->assertSame(array($clean), array_column(choosology_story_suggestions($this->db, array(), 6), 'id'));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:hide,unsaid:show';
		$this->assertSame(array($clean, $unsaid, $old), $this->browse());

		$_SESSION = array('user' => 'testuser', 'view_restricted' => 0, 'label_prefs' => 'suicide:hide');
		$this->assertSame(array($clean, $sad, $unsaid, $old), $this->browse(), 'your own stories always show');
		$_SESSION = array('user' => 'adminuser', 'view_restricted' => 1, 'label_prefs' => '');
		$this->assertContains($explicit, $this->browse());

		/* Home offers only stories with nothing to label. */
		$_SESSION = $_COOKIE = array();
		$home = array_map('intval', array_column(choosology_home_reading($this->db, 9), 'aid'));
		$this->assertNotContains($sad, $home);
		$this->assertContains($clean, $home);
	}

	public function testTheAdventureOfTheDayStepsAsideForSomeoneAvoidingIt(): void
	{
		$sad = $this->story('x', 'suicide', 'all', 'public');
		$clean = $this->story('x', '', 'all', 'public');
		choosology_daily_approve($this->db, $sad, true);
		$ready = choosology_daily_ready($this->db);
		$this->assertSame($sad, choosology_daily_for_reader($this->db, $ready));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:warn';
		$this->assertNull(choosology_daily_for_reader($this->db, $ready));
		choosology_daily_approve($this->db, $clean, true);
		$ready = choosology_daily_ready($this->db);
		$this->assertSame($clean, choosology_daily_for_reader($this->db, $ready));
		$this->assertNull(choosology_daily_after($this->db, $clean));
		choosology_db_exec($this->db, "UPDATE advs SET content_labels = 'explicit' WHERE id = ?", array($clean));
		$this->assertNotContains($clean, choosology_daily_ready($this->db));
	}

	public function testAVisitorsChoicesGoWithThemAndAnAccountsAreItsOwn(): void
	{
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:hide';
		choosology_label_prefs_sign_in($this->db, 'testuser');
		$_SESSION['user'] = 'testuser';
		$this->assertSame('hide', choosology_label_prefs()['labels']['suicide']);
		$this->assertSame('suicide:hide', choosology_db_value($this->db, "SELECT label_prefs FROM users WHERE name = 'testuser'"));
		choosology_label_settings_save($this->db, array('label_suicide' => 'show', 'explicit' => '1'));
		$this->assertSame('', choosology_db_value($this->db, "SELECT label_prefs FROM users WHERE name = 'testuser'"));
		$this->assertSame(1, $_SESSION['view_restricted']);
		choosology_label_prefs_sign_in($this->db, 'testuser');
		$this->assertSame(array(), choosology_label_prefs()['labels'], 'showing everything is a choice too');
	}

	public function testFollowersWhoAvoidItAreNotTold(): void
	{
		choosology_db_exec($this->db, 'DELETE FROM career_follows');
		choosology_db_must($this->db, "INSERT INTO career_follows (follower, followed, created_at) VALUES ('adminuser', 'testuser', NOW())");
		choosology_db_exec($this->db, "UPDATE users SET label_prefs = 'suicide:hide' WHERE name = 'adminuser'");
		$this->assertSame(0, choosology_follow_notify_published($this->db, $this->story('x', 'suicide', 'all', 'public')));
		$this->assertSame(0, choosology_follow_notify_published($this->db, $this->story('x', '', 'unsaid', 'public')));
		$this->assertSame(1, choosology_follow_notify_published($this->db, $this->story('x', 'language', 'all', 'public')));
	}
}
