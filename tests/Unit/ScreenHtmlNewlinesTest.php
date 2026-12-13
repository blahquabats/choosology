<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/choosology-core.php';

final class ScreenHtmlNewlinesTest extends TestCase
{
	public function testNewlinesBetweenTagsAreDropped(): void
	{
		$this->assertSame('<p>One.</p><p>Two.</p>', choosology_screen_html_trim_tag_newlines("<p>One.</p>\n<p>Two.</p>"));
		$this->assertSame('<ul><li>a</li></ul>', choosology_screen_html_trim_tag_newlines("<ul>\r\n  <li>a</li>\n</ul>"));
	}

	public function testNewlinesInsideTextStay(): void
	{
		$this->assertSame("Line one\nLine two", choosology_screen_html_trim_tag_newlines("Line one\nLine two"));
		$this->assertSame("<p>a\nb</p>", choosology_screen_html_trim_tag_newlines("<p>a\nb</p>"));
	}
}
