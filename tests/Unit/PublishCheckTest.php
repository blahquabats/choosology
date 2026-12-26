<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/publish-check.php';

/** The check an experiment gets on its way to being listed: warn, never block. */
final class PublishCheckTest extends TestCase
{
	/** @return array<string,list<string>> category => words */
	private static function words(string $text): array
	{
		$out = array();
		foreach (choosology_publish_check_run(choosology_publish_check_story($text, '', '', array())) as $f) {
			$out[$f['category'] === 'label' ? $f['label'] : $f['category']] = array_column($f['items'], 'word');
		}
		return $out;
	}

	private static function src(string $rel): string
	{
		return str_replace("\r\n", "\n", (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $rel));
	}

	public function testFindsWordsByCategory(): void
	{
		$this->assertSame(array('strong' => array('motherfucking', 'shit', 'bastards')), self::words('That motherfucking SHIT, you bastards!'));
		$this->assertSame(array('slur' => array('retard')), self::words('Retard Adventures'));
		$this->assertSame(array('sexual' => array('blowjob')), self::words('a blow&shy;job joke'));
		$this->assertSame(array('strong' => array('fuck')), self::words('f<b>u</b>ck'));
		$this->assertSame(array('strong' => array('fuuuck')), self::words('&lt;i&gt;Fuuuck&lt;/i&gt;'));
	}

	public function testEverydayWordsAreLeftAlone(): void
	{
		foreach (array(
			'She sniggered in Scunthorpe over shiitake and a jelly donut.',
			'Dick found a chink in the armour. The raccoon left the cockpit.',
			'Magna cum laude; pussy willow; spick and span; spices; a pansy.',
			'He was collared by the guard. Damn, what the hell? Oh, crap.',
			'An enby hero, a lesbian queen and her gay brother.',
			'A cock-a-doodle-do. She cocks her head; his ears prick up. Strap on your boots!',
			'Leeroy in villa dormivit cum fessus sit. Omnes dicunt: goddamned!',
			'Class assignment: assess the assassin. Swastika flags in 1940.',
		) as $text) {
			$this->assertSame(array(), self::words($text), $text);
		}
	}

	public function testLocalWordFileMatchesTheList(): void
	{
		$raw = (string) file_get_contents(CHOOSOLOGY_ROOT . '/lib/wordlists/profanity-en.json');
		$this->assertStringContainsString(hash('sha256', $raw), self::src('lib/wordlists/README.md'));
		$ids = array_column(json_decode($raw, true), 'id');
		$local = require CHOOSOLOGY_ROOT . '/lib/publish-check-words.php';
		foreach (array($local['ignore'], $local['keep'], $local['inside_words'], $local['names'], array_keys($local['category']), array_values(array_filter(array_keys($local['unless_next']), static fn ($id) => strncmp((string) $id, 'x-', 2) !== 0)), array_keys($local['exceptions'])) as $used) {
			$this->assertSame(array(), array_values(array_diff($used, $ids)));
		}
	}

	public function testReportsEachPlaceOnceWithTheTotalCount(): void
	{
		$d = choosology_choice_delimiter();
		$story = choosology_publish_check_story('Shit', 'fine', 'ok,shit', array(
			array('id' => 5, 'name' => 'Cellar', 'text' => 'shit shit', 'choice1' => 'Oh shit' . $d . '6'),
			array('id' => 6, 'name' => '', 'text' => 'quiet', 'choice1' => 'Go' . $d . '5'),
		));
		$item = choosology_publish_check_run($story)[0]['items'][0];
		$this->assertSame(5, $item['count']);
		$this->assertSame(array(
			array('field' => 'title'),
			array('field' => 'tags'),
			array('field' => 'screen', 'id' => 5, 'name' => 'Cellar'),
		), $item['places']);
	}

	public function testAcknowledgementCoversOnlyWhatWasShown(): void
	{
		$run = static function (string $t): array {
			return choosology_publish_check_run(choosology_publish_check_story($t, '', '', array()));
		};
		$one = $run('shit');
		$ack = choosology_publish_check_fingerprint($one);
		$this->assertFalse(choosology_publish_check_acknowledged($one, ''));
		$this->assertTrue(choosology_publish_check_acknowledged($one, $ack));
		$this->assertTrue(choosology_publish_check_acknowledged($run('shit shit'), $ack));
		$more = $run('shit retard');
		$this->assertFalse(choosology_publish_check_acknowledged($more, $ack));
		$this->assertTrue(choosology_publish_check_acknowledged(array(), ''));
		/* Adding a label inside the warning doesn't bring the rest up again. */
		$left = choosology_publish_check_to_warn($more, array('language'));
		$this->assertSame(array('slur'), array_column($left, 'category'));
		$this->assertTrue(choosology_publish_check_acknowledged($left, choosology_publish_check_fingerprint($more)));
	}

	public function testEmptyScreensAreFound(): void
	{
		foreach (array('', '<p>&nbsp;</p>', '&lt;p&gt;&lt;br&gt;&lt;/p&gt;', "<p> \u{200B}</p>") as $html) {
			$this->assertTrue(choosology_publish_check_screen_empty($html), $html);
		}
		foreach (array('<p>Hi</p>', '<p><img src="a.png"></p>', '&lt;img src="a.png"&gt;', '0') as $html) {
			$this->assertFalse(choosology_publish_check_screen_empty($html), $html);
		}
		$d = choosology_choice_delimiter();
		$run = static function (array $rows): array {
			return choosology_publish_check_run(choosology_publish_check_story('T', '', '', $rows));
		};
		$one = array('id' => 5, 'name' => 'Cellar', 'text' => '', 'choice1' => 'Go' . $d . '6');
		$found = $run(array($one, array('id' => 6, 'name' => 'Roof', 'text' => 'Windy.')));
		$this->assertSame(array('empty'), array_column($found, 'category'));
		$this->assertSame(array(array('field' => 'screen', 'id' => 5, 'name' => 'Cellar')), $found[0]['items'][0]['places']);
		/* Another empty screen since the warning asks again; no label answers it. */
		$more = $run(array($one, array('id' => 6, 'name' => 'Roof', 'text' => '')));
		$this->assertFalse(choosology_publish_check_acknowledged($more, choosology_publish_check_fingerprint($found)));
		$this->assertCount(1, choosology_publish_check_to_warn($more, CHOOSOLOGY_CONTENT_LABELS, 'unsaid'));
	}

	public function testChoicesBackToTheStartAreFound(): void
	{
		$d = choosology_choice_delimiter();
		$rows = array(
			array('id' => 5, 'name' => 'Cellar', 'text' => 'Dark.', 'choice1' => 'Up' . $d . '6'),
			array('id' => 6, 'name' => 'Roof', 'text' => 'Windy.', 'choice2' => 'Again' . $d . '5', 'choice3' => 'Once more' . $d . '5'),
		);
		$found = choosology_publish_check_run(choosology_publish_check_story('T', '', '', $rows, 5));
		$this->assertSame(array('back'), array_column($found, 'category'));
		$this->assertSame(array(array('field' => 'screen', 'id' => 6, 'name' => 'Roof')), $found[0]['items'][0]['places']);
		$this->assertSame(array(), choosology_publish_check_run(choosology_publish_check_story('T', '', '', $rows)), 'no first screen known');
	}

	public function testABrokenCheckIsSkipped(): void
	{
		$old = ini_set('error_log', '/dev/null');
		$out = choosology_publish_check_run(array(), array(
			'broken' => static function (): array { throw new RuntimeException('no'); },
			'fine' => static function (): array { return array(array('check' => 'fine', 'category' => 'x', 'items' => array())); },
		));
		ini_set('error_log', (string) $old);
		$this->assertSame(array('fine'), array_column($out, 'check'));
	}

	public function testLongResultsAreCut(): void
	{
		$items = array();
		for ($i = 0; $i < 20; $i++) {
			$items[] = array('word' => 'w' . $i, 'count' => 1, 'places' => array_fill(0, 6, array('field' => 'title')));
		}
		$f = choosology_publish_check_trim(array(array('check' => 'x', 'category' => 'x', 'items' => $items)))[0];
		$this->assertCount(CHOOSOLOGY_PUBLISH_CHECK_MAX_ITEMS, $f['items']);
		$this->assertSame(8, $f['more']);
		$this->assertSame(2, $f['items'][0]['more_places']);
	}

	public function testSavingAsksBeforeListingAndTellsReviewers(): void
	{
		$save = self::src('lib/experiment-save.php');
		$ask = strpos($save, 'choosology_publish_check_acknowledged(');
		$this->assertNotFalse($ask);
		$this->assertLessThan(strrpos($save, 'UPDATE advs SET'), $ask);
		$this->assertStringContainsString('if ($listingNow && (!$wasListing || $answered || $newHold)) {', $save);
		$this->assertStringContainsString('choosology_publish_check_store($db, $advid, $checkFindings ?: null, $holdWhy);', $save);
		$review = self::src('lib/adventure-review-helpers.php');
		$this->assertStringContainsString("'publish_check' => \$check['findings']", $review);
		$this->assertStringContainsString('Require all denied', self::src('lib/wordlists/.htaccess'));
	}
}
