<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class LiteViewOwnerTest extends TestCase
{
	public function testLiteViewDefinesOwnerFromAdventureUserBeforeByline(): void
	{
		$src = file_get_contents(CHOOSOLOGY_ROOT . '/lite/view.php');
		$this->assertIsString($src);
		$assign = strpos($src, "\$owner = (string) (\$adv['user'] ?? '');");
		$byline = strpos($src, "choosology_author_byline_html(\$owner, 'lite')");
		$this->assertNotFalse($assign);
		$this->assertNotFalse($byline);
		$this->assertLessThan($byline, $assign);
	}

	public function testScreenAjaxCastsNullScreenTextBeforeDecode(): void
	{
		/* screenajax.php hands the stored text to choosology_screen_body_html(), which casts null. */
		$src = file_get_contents(CHOOSOLOGY_ROOT . '/ajax/screenajax.php');
		$this->assertIsString($src);
		$this->assertStringContainsString("choosology_screen_body_html(\$screen['text'] ?? '')", $src);
		$this->assertSame('', choosology_screen_body_html(null));
	}
}
