<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ShareHelpersTest extends TestCase
{
	use RestoresEnvironment;

	protected function setUp(): void
	{
		require_once dirname(__DIR__, 2) . '/lib/share-helpers.php';
		$_SERVER['HTTP_HOST'] = 'choosology.example';
		$_SERVER['HTTPS'] = 'on';
		putenv('CHOOSOLOGY_WEB_BASE=');
		$_SERVER['SCRIPT_NAME'] = '/lite/view.php';
		choosology_web_base_reset();
	}

	protected function tearDown(): void
	{
		unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS'], $_SERVER['SCRIPT_NAME']);
		choosology_web_base_reset();
	}

	public function testShareUrlIsAbsoluteLiteUrl(): void
	{
		$this->assertSame('https://choosology.example/lite/view.php?id=42', choosology_story_share_url(42));
	}

	public function testShareableOnlyWhenListedAndNotHeld(): void
	{
		$this->assertTrue(choosology_story_is_shareable(array('avail' => 'public')));
		$this->assertTrue(choosology_story_is_shareable(array('avail' => 'restricted')));
		$this->assertFalse(choosology_story_is_shareable(array('avail' => 'none')));
		$this->assertFalse(choosology_story_is_shareable(array('avail' => 'public', 'review_hold' => 1)));
	}

	public function testPreviewMetaOnlyForPublicStories(): void
	{
		$this->assertSame(array(), choosology_story_preview_meta(array('avail' => 'restricted', 'title' => 'X'), 1));
		$this->assertSame(array(), choosology_story_preview_meta(array('avail' => 'none', 'title' => 'X'), 1));
		$this->assertSame(array(), choosology_story_preview_meta(array('avail' => 'public', 'review_hold' => 1, 'title' => 'X'), 1));
	}

	public function testPreviewMetaContent(): void
	{
		$meta = choosology_story_preview_meta(array(
			'avail' => 'public',
			'title' => 'Tom &amp; Jerry',
			'user' => 'Grass',
			'description' => '<p>Chase   scene</p>',
		), 7);
		$this->assertSame('Tom & Jerry by Grass', $meta['og:title']);
		$this->assertSame('Chase scene', $meta['og:description']);
		$this->assertSame('https://choosology.example/lite/view.php?id=7', $meta['og:url']);
		$html = choosology_preview_meta_html($meta);
		$this->assertStringContainsString('<meta property="og:title" content="Tom &amp; Jerry by Grass">', $html);
		$this->assertStringContainsString('<meta name="description" content="Chase scene">', $html);
	}

	public function testLongDescriptionIsTrimmed(): void
	{
		$d = choosology_story_preview_description(array('description' => str_repeat('word ', 100)), 50);
		$this->assertLessThanOrEqual(50, mb_strlen($d, 'UTF-8'));
		$this->assertStringEndsWith('…', $d);
	}
}
