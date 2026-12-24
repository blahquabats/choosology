<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ScreenHtmlSanitizeTest extends TestCase
{
	public function testAllowsAjaxPicAndImageUrls(): void
	{
		$this->assertTrue(choosology_screen_html_img_src_allowed('/ajax/pic.php?id=12'));
		$this->assertTrue(choosology_screen_html_img_src_allowed('https://cdn.example.com/a.png'));
		$this->assertTrue(choosology_screen_html_img_src_allowed('images/foo.jpg'));
	}

	public function testBlocksDangerousSources(): void
	{
		$this->assertFalse(choosology_screen_html_img_src_allowed('javascript:alert(1)'));
		$this->assertFalse(choosology_screen_html_img_src_allowed('data:image/png;base64,xxx'));
		$this->assertFalse(choosology_screen_html_img_src_allowed('/ajax/pic.php'));
		$this->assertFalse(choosology_screen_html_img_src_allowed('https://evil.example/page'));
	}

	public function testSanitizeRemovesBadImages(): void
	{
		$html = '<p>Hi</p><img src="javascript:x"><img src="/ajax/pic.php?id=3">';
		$out = choosology_sanitize_screen_html_images($html);
		$this->assertStringNotContainsString('javascript', $out);
		$this->assertStringContainsString('ajax/pic.php?id=3', $out);
	}

	public function testTextIsCutByCharactersNotBytes(): void
	{
		$this->assertSame(str_repeat('é', 5), choosology_text_clip(str_repeat('é', 9), 5));
		$this->assertSame('🧪ab', choosology_text_clip('🧪abc', 3));
		$this->assertSame('short', choosology_text_clip('short', 75));
		$this->assertSame(1, preg_match('//u', choosology_text_clip("broken \xC3", 75)), 'always valid for the database');
	}

	public function testDecode(): void
	{
		$this->assertSame('A & B', choosology_plain_text('A &amp; B'));
		$this->assertSame('plain', choosology_plain_text('<b>plain</b>'));
	}
}
