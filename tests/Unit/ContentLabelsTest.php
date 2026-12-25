<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/publish-check.php';

/** What authors say is in a story, what readers choose, and what the check asks about. */
final class ContentLabelsTest extends TestCase
{
	protected function setUp(): void
	{
		$_SESSION = array();
		$_COOKIE = array();
	}

	protected function tearDown(): void
	{
		$this->setUp();
	}

	private static function findings(string ...$screens): array
	{
		$rows = array();
		foreach ($screens as $i => $text) {
			$rows[] = array('id' => $i + 1, 'name' => 's' . $i, 'text' => $text);
		}
		return choosology_publish_check_labels(choosology_publish_check_story('T', '', '', $rows));
	}

	/** @return list<string> */
	private static function asked(string ...$screens): array
	{
		return array_map(static fn(array $f): string => $f['label'] ?? $f['category'], self::findings(...$screens));
	}

	public function testEveryLabelHasItsWords(): void
	{
		foreach (CHOOSOLOGY_CONTENT_LABELS as $id) {
			[$name, $about] = choosology_label_text($id);
			$this->assertNotSame('', $name);
			$this->assertStringNotContainsString('labels.', $name . $about);
		}
		foreach (array_keys(choosology_label_check_patterns()) as $id) {
			$this->assertContains($id, array_merge(CHOOSOLOGY_CONTENT_LABELS, array('minor')));
		}
	}

	public function testOnlyKnownLabelsAreKeptInTheListsOrder(): void
	{
		$this->assertSame(array('violence', 'suicide'), choosology_labels_list(array('suicide', 'nonsense', "violence", array('x'))));
		$this->assertSame(array('violence', 'suicide'), choosology_labels_list('suicide,violence,,'));
		$this->assertSame('', choosology_labels_stated('yes'));
		$this->assertSame('unsaid', choosology_labels_stated('unsaid'));
	}

	public function testAReadersChoicesSurviveBeingStored(): void
	{
		$prefs = choosology_label_prefs_from_form(array('label_suicide' => 'hide', 'label_abuse' => 'warn', 'label_violence' => 'show', 'label_explicit' => 'hide', 'label_x' => 'hide', 'unsaid' => '1'));
		$this->assertSame(array('labels' => array('abuse' => 'warn', 'suicide' => 'hide'), 'unsaid' => true), array('labels' => array_replace(array('abuse' => '', 'suicide' => ''), $prefs['labels']), 'unsaid' => $prefs['unsaid']));
		$this->assertSame('abuse:warn,suicide:hide', choosology_label_prefs_store($prefs));
		$this->assertSame($prefs['labels'], choosology_label_prefs_parse(choosology_label_prefs_store($prefs))['labels'] + array());
		$this->assertSame('suicide:hide,unsaid:show', choosology_label_prefs_store(choosology_label_prefs_from_form(array('label_suicide' => 'hide'))));
		$this->assertSame('', choosology_label_prefs_store(choosology_label_prefs_from_form(array())), 'nothing chosen, nothing kept');
		$this->assertSame(array(), choosology_label_prefs_parse("suicide:hide' OR 1,abuse:drop")['labels']);
	}

	public function testHidingALabelHidesStoriesThatMightHaveIt(): void
	{
		$this->assertSame('', choosology_label_reader_sql('a'));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'abuse:warn,suicide:hide';
		$sql = choosology_label_reader_sql('a');
		$this->assertStringContainsString("FIND_IN_SET('suicide', a.content_labels) = 0", $sql);
		$this->assertStringContainsString("a.labels_stated = 'all'", $sql);
		$this->assertStringNotContainsString('abuse', $sql, 'a warning hides nothing');
		$this->assertStringContainsString('abuse', choosology_label_reader_sql('a', true), 'but Home opens stories unasked');
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:hide,unsaid:show';
		$this->assertStringNotContainsString('labels_stated', choosology_label_reader_sql('a'));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'abuse:warn';
		$this->assertSame('', choosology_label_reader_sql('a'));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = array('suicide:hide');
		$this->assertSame('', choosology_label_reader_sql('a'));
	}

	public function testAStoryOpenedByItsLinkGetsAHeadsUpFirst(): void
	{
		$adv = array('id' => 7, 'user' => 'author', 'avail' => 'public', 'review_hold' => 0, 'content_labels' => 'suicide,language', 'labels_stated' => 'all');
		$this->assertNull(choosology_labels_heads_up($adv, ''));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:warn';
		$this->assertSame(array('explicit' => false, 'labels' => array('suicide'), 'unsaid' => false), choosology_labels_heads_up($adv, 'reader'));
		$this->assertNull(choosology_labels_heads_up($adv, 'author'));
		$_SESSION['labels_seen'][7] = choosology_labels_seen_mark($adv);
		$this->assertNull(choosology_labels_heads_up($adv, ''), 'once a visit');
		$this->assertNotNull(choosology_labels_heads_up(array('content_labels' => 'suicide,abuse') + $adv, ''), 'its labels have changed since');
		$old = array('id' => 8, 'content_labels' => '', 'labels_stated' => '') + $adv;
		$this->assertNull(choosology_labels_heads_up($old, ''));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:hide';
		$this->assertSame(array('explicit' => false, 'labels' => array(), 'unsaid' => true), choosology_labels_heads_up($old, ''));
	}

	public function testExplicitStoriesNeedTurningOn(): void
	{
		$adv = array('id' => 7, 'user' => 'author', 'avail' => 'public', 'review_hold' => 0, 'content_labels' => 'explicit', 'labels_stated' => 'all');
		$_SESSION['labels_seen'][7] = choosology_labels_seen_mark($adv);
		$this->assertTrue(choosology_labels_heads_up($adv, '')['explicit']);
		$this->assertFalse(choosology_adventure_can_view($adv, 'reader'));
		$this->assertStringNotContainsString('data-labels-read', choosology_labels_heads_up_html(choosology_labels_heads_up($adv, ''), 7, 'T', 'classic'));
		$this->assertNull(choosology_labels_heads_up(array('review_hold' => 1) + $adv, ''), 'a held story says nothing about itself');
		$this->assertTrue(choosology_adventure_can_view(array('avail' => 'private') + $adv, 'reader') === false);
		$_SESSION['view_restricted'] = 1;
		$this->assertNull(choosology_labels_heads_up($adv, 'reader'));
		$this->assertTrue(choosology_adventure_can_view($adv, 'reader'));
	}

	public function testAStorySaysWhatItsAuthorSaid(): void
	{
		$html = static fn(string $labels, string $stated, bool $card = false): string => strip_tags(choosology_story_labels_html(array('content_labels' => $labels, 'labels_stated' => $stated), $card));
		$this->assertSame(t('labels.story.unanswered'), $html('', '', true));
		$this->assertSame(t('labels.story.unsaid'), $html('', 'unsaid'));
		$this->assertSame(t('labels.story.none'), $html('', 'all'));
		$this->assertSame('', $html('', 'all', true));
		$this->assertStringContainsString(t('labels.story.unsaid_more'), $html('suicide', 'unsaid'));
		$this->assertStringNotContainsString('story-labels-asked', choosology_story_labels_html(array('content_labels' => 'suicide', 'labels_stated' => 'all')));
		$_COOKIE[CHOOSOLOGY_LABEL_PREFS_COOKIE] = 'suicide:warn';
		$this->assertStringContainsString('story-labels-asked', choosology_story_labels_html(array('content_labels' => 'suicide', 'labels_stated' => 'all'), true));
	}

	public function testTheCheckAsksAboutSubjects(): void
	{
		$this->assertSame(array('suicide'), self::asked('She said he’d killed himself.'));
		$this->assertSame(array('violence'), self::asked('A pool of your own blood.'));
		$this->assertSame(array('sexual_violence'), self::asked('the rapist'));
		$this->assertSame(array('self_harm'), self::asked('You keep cutting yourself.'));
		foreach (array('You cut yourself some cake and shot the ball.', 'Al Gore drank an alcoholic drink.', 'Grape therapist.', 'The surgeon waved. A child is lost.', 'You kill the dragon with your dog.') as $plain) {
			$this->assertSame(array(), self::asked($plain), $plain);
		}
	}

	public function testOnlyPlentyOfExplicitWordsHoldsAStory(): void
	{
		$this->assertSame(array('sexual'), self::asked('A joke about masturbation.'));
		$some = self::findings('An orgasm. A blowjob.');
		$this->assertSame('explicit', $some[0]['label']);
		$this->assertSame(array(), choosology_label_check_hold($some, array()), 'asks, and leaves it there');
		$plenty = self::findings('An orgasm. A blowjob.', 'Your erection.');
		$this->assertSame(array('unlabelled_explicit'), choosology_label_check_hold($plenty, array('sexual')));
		$this->assertSame(array(), choosology_label_check_hold($plenty, array('explicit')), 'an honest label is never held');
		$this->assertSame(array(), choosology_label_check_hold(self::findings('He killed himself. She was raped. Heroin.'), array()));
	}

	public function testExplicitWithSomeoneUnder18IsAlwaysHeld(): void
	{
		foreach (array('I’m only 15.', 'She is sixteen.', 'a 17-year-old', 'He goes to middle school.') as $age) {
			$found = self::findings('An orgasm. A blowjob.', $age);
			$this->assertContains('minor', array_column($found, 'category'), $age);
			$this->assertContains('minor', choosology_label_check_hold($found, array('explicit')), $age);
			$this->assertNotEmpty(choosology_publish_check_to_warn($found, CHOOSOLOGY_CONTENT_LABELS, 'unsaid'), 'no label answers it');
			$this->assertSame(array(), self::asked($age), 'an age alone is nothing');
		}
		foreach (array('It is 15 miles.', 'You are 17 minutes late.', 'She is 16.5 stone; it was 10:30.', 'I am 25 years old.', 'We are 10 people.') as $plain) {
			$this->assertNotContains('minor', array_column(self::findings('An orgasm. A blowjob.', $plain), 'category'), $plain);
		}
	}

	public function testLabelsAnswerTheCheck(): void
	{
		$found = choosology_publish_check_run(choosology_publish_check_story('Shit', '', '', array(array('id' => 1, 'name' => '', 'text' => 'He killed himself. An orgasm. A blowjob.'))));
		$left = static fn(array $labels, string $stated = 'all'): array => array_column(choosology_publish_check_to_warn($found, $labels, $stated), 'label');
		$this->assertSame(array('language', 'suicide', 'explicit'), $left(array()));
		$this->assertSame(array('suicide'), $left(array('language', 'explicit')));
		$this->assertSame(array('explicit'), $left(array(), 'unsaid'), 'readers have to be told about that one');
		$this->assertSame(array('explicit'), $left(array('sexual'), 'unsaid'));
	}
}
