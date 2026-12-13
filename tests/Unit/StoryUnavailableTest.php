<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/story-unavailable.php';

final class StoryUnavailableTest extends TestCase
{
	private function picks(): array
	{
		return array(
			array('id' => 12, 'title' => 'Maze <of> the Phoenix', 'user' => 'alex'),
			array('id' => 40, 'title' => 'StarQuest', 'user' => ''),
		);
	}

	public function testClassicNoticeLinksSuggestionsByHash(): void
	{
		$html = choosology_story_unavailable_html('classic', $this->picks(), false);
		$this->assertStringContainsString("That experiment isn't available.", $html);
		$this->assertStringContainsString('href="#/view/12"', $html);
		$this->assertStringContainsString('Maze &lt;of&gt; the Phoenix', $html);
		$this->assertStringContainsString('by alex', $html);
		$this->assertStringContainsString('href="#/browse"', $html);
		$this->assertStringContainsString('sign in', $html);
	}

	public function testSignedInVisitorIsNotAskedToSignIn(): void
	{
		$html = choosology_story_unavailable_html('classic', array(), true);
		$this->assertStringNotContainsString('sign in', $html);
		$this->assertStringNotContainsString('Try one of these', $html);
	}

	public function testTheNoticeNeverSaysWhyTheStoryIsUnavailable(): void
	{
		$a = choosology_story_unavailable_html('classic', array(), true);
		foreach (array('private experiment', 'not found', 'deleted', 'held') as $word) {
			$this->assertStringNotContainsString($word, strtolower($a));
		}
	}
}
