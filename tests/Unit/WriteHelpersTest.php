<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/write-helpers.php';

/** Writing in Lite (lib/write-helpers.php): the order of a story's screens, and what a save keeps. */
final class WriteHelpersTest extends TestCase
{
	/** @param array<int,array{0:string,1?:array<int,array{0:string,1:int}>}> $screens id => text, choices by slot */
	private static function story(array $screens, int $begin = 1): array
	{
		$rows = array();
		foreach ($screens as $id => $s) {
			$rows[$id] = array('id' => $id, 'name' => 'S' . $id, 'text' => $s[0]);
			foreach ($s[1] ?? array() as $slot => [$label, $target]) {
				$rows[$id]['choice' . $slot] = $label . '|Q-D-|' . $target;
			}
		}
		return array('id' => 7, 'user' => 'u', 'title' => 'T', 'begin' => $begin, 'avail' => 'none', 'adv' => array(), 'screens' => $rows);
	}

	public function testScreensAreListedOnceInReadingOrder(): void
	{
		$story = self::story(array(
			1 => array('a', array(1 => array('left', 2), 3 => array('right', 3))),
			2 => array('b', array(1 => array('on', 4), 2 => array('back', 1))),
			3 => array('c', array(1 => array('shortcut', 4), 2 => array('gone', 99))),
			4 => array('', array()),
			5 => array('d', array(1 => array('in', 2))),
		));
		$o = choosology_write_outline($story);
		$this->assertSame(array(1, 2, 4, 3), $o['order']);
		$this->assertSame(array(5), $o['loose']);
		$html = choosology_write_tree_html($story, $o, 2, true);
		foreach (array(1, 2, 3, 4) as $id) {
			$this->assertSame(1, substr_count($html, 'id="s' . $id . '"'));
		}
		$this->assertStringContainsString('returns to S1', $html);
		$this->assertStringContainsString('goes to S4', $html, 'another way to a screen listed elsewhere');
		$this->assertSame(1, substr_count($html, 'aria-current="page"'));
		$this->assertStringNotContainsString('gone', $html, 'a choice to a removed screen');
		$this->assertStringContainsString('Start · 1 word<', $html);
		$this->assertSame(array(array('from' => 2, 'slot' => 1, 'text' => 'on'), array('from' => 3, 'slot' => 1, 'text' => 'shortcut')), choosology_write_ways_in($story, 4));
	}

	public function testAVeryLongStoryStillLists(): void
	{
		$screens = array();
		for ($i = 1; $i <= 400; $i++) {
			$screens[$i] = array('x', $i < 400 ? array(1 => array('on', $i + 1)) : array());
		}
		$story = self::story($screens);
		$o = choosology_write_outline($story);
		$this->assertCount(400, $o['order']);
		$this->assertSame(8, substr_count(choosology_write_tree_html($story, $o), 'class="write-kids"'), 'the indent stops where a phone runs out of room');
	}

	public function testCarryOnFindsAnEmptyScreen(): void
	{
		$story = self::story(array(1 => array('a', array(1 => array('x', 3))), 2 => array(''), 3 => array('<p><br></p>')));
		$o = choosology_write_outline($story);
		$_SESSION['write_at'][7] = 0;
		$this->assertSame(3, choosology_write_carry_on($story, $o));
		$_SESSION['write_at'][7] = 2;
		$this->assertSame(2, choosology_write_carry_on($story, $o), 'the one opened last');
		unset($_SESSION['write_at']);
		$story['screens'][2]['text'] = $story['screens'][3]['text'] = 'done';
		$this->assertSame(0, choosology_write_carry_on($story, $o));
	}

	public function testPlainTextIsOnlyOfferedWhenNothingWouldBeLost(): void
	{
		$this->assertSame("One\ntwo\n\nThree & 4", choosology_write_as_plain("<p>One<br>two</p>\n<p>Three &amp; 4</p>"));
		$this->assertSame('Old', choosology_write_as_plain('&lt;p&gt;Old&lt;/p&gt;'));
		$this->assertNull(choosology_write_as_plain('<p>A <b>bold</b> one</p>'));
		$this->assertNull(choosology_write_as_plain('<p style="color:red">Red</p>'));
		$this->assertSame('<p>One<br>two</p><p>&lt;b&gt; &amp; "x"</p>', choosology_write_from_plain("One\r\ntwo\r\n\r\n\r\n<b> & \"x\"\r\n"));
		$this->assertSame('', choosology_write_from_plain("  \n "));
	}

	public function testTheVersionFollowsNameAndText(): void
	{
		$v = choosology_write_version(array('name' => 'a', 'text' => 'b'));
		$this->assertSame($v, choosology_write_version(array('name' => 'a', 'text' => 'b', 'choice1' => 'x')));
		$this->assertNotSame($v, choosology_write_version(array('name' => 'ab', 'text' => '')));
	}
}
