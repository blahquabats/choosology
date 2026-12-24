<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/story-preview.php';

final class StoryPreviewTest extends TestCase
{
	private function adv(string $avail, int $hold = 0): array
	{
		return array('user' => 'Ada', 'avail' => $avail, 'review_hold' => $hold);
	}

	public function testOnlyTheAuthorGetsAPreviewState(): void
	{
		$this->assertNull(choosology_story_preview_state($this->adv('public'), ''));
		$this->assertNull(choosology_story_preview_state($this->adv('public'), 'Bob'));
		$this->assertNull(choosology_story_preview_state(array('avail' => 'none'), 'Ada'));
		$this->assertSame('', choosology_story_preview_html($this->adv('none'), 'Bob', '#/edit/1'));
	}

	public function testStatesDescribeWhoCanSeeTheStory(): void
	{
		$this->assertSame(array('state' => 'Unpublished', 'note' => 'only you can see it'), choosology_story_preview_state($this->adv('none'), 'Ada'));
		$this->assertSame('Private', choosology_story_preview_state($this->adv('private'), 'Ada')['state']);
		$this->assertSame(array('state' => 'Public', 'note' => 'listed in Browse'), choosology_story_preview_state($this->adv('public'), 'Ada'));
		$this->assertSame('listed for opt-in readers', choosology_story_preview_state($this->adv('restricted'), 'Ada')['note']);
		$this->assertSame(array('state' => 'Public', 'note' => 'held for lab review; not listed yet'), choosology_story_preview_state($this->adv('public', 1), 'Ada'));
	}

	public function testClassicStampLinksBackToTheEditor(): void
	{
		$html = choosology_story_preview_html($this->adv('none'), 'Ada', '#/edit/42', 'classic');
		$this->assertStringContainsString('class="view-preview" role="status"', $html);
		$this->assertStringContainsString('>Preview</span>', $html);
		$this->assertStringContainsString('<strong>Unpublished</strong> · only you can see it', $html);
		$this->assertStringContainsString('href="#/edit/42">← Back to editor</a>', $html);
	}

	public function testLiteStampEscapesTheEditUrl(): void
	{
		$html = choosology_story_preview_html($this->adv('public'), 'Ada', '/index.php#/edit/42?a=1&b=2', 'lite');
		$this->assertStringContainsString('class="lite-preview"', $html);
		$this->assertStringContainsString('href="/index.php#/edit/42?a=1&amp;b=2">Write on this screen</a>', $html);
	}

	public function testAuthorPreviewIsTheAuthorOnly(): void
	{
		$this->assertTrue(choosology_story_is_author_preview($this->adv('public'), 'Ada'));
		$this->assertFalse(choosology_story_is_author_preview($this->adv('public'), 'Bob'));
		$this->assertFalse(choosology_story_is_author_preview($this->adv('public'), ''));
	}

	public function testStampSaysReadThroughsArentCounted(): void
	{
		$this->assertStringContainsString("Your read-throughs aren't counted.", choosology_story_preview_html($this->adv('none'), 'Ada', '#/edit/1'));
	}

	public function testRatingCountsLeaveOutTheAuthor(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/choosology-core.php';
		$this->assertSame('(SELECT COUNT(*) FROM ratings rc WHERE rc.adv = a.id AND rc.who <> a.user)', choosology_rating_count_sql('a'));
		$this->assertStringContainsString("rc.who <> '' AND rc.who <> x.user) >= ", choosology_top_rated_min_sql('x'));
		$this->assertSame('NOT EXISTS (SELECT 1 FROM advs au WHERE au.id = r.adv AND au.user = r.who)', choosology_not_author_sql('r', 'who'));
	}
}
