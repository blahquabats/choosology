<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/choosology-core.php';
require_once CHOOSOLOGY_ROOT . '/lib/html-sanitizer.php';

/** Story titles on small cards (Browse, My Experiments): words only, as typed. */
final class TitleTextTest extends TestCase
{
	public function testOldEncodedMarkupIsDroppedNotShown(): void
	{
		$this->assertSame('StarQuest', choosology_title_text('&lt;font size=&quot;5&quot;&gt;StarQuest&lt;/font&gt;'));
		$this->assertSame('StarQuest', choosology_title_text('<font size="5">StarQuest</font>'));
		$this->assertSame('StarQuest', choosology_title_text('&amp;lt;font size=&amp;quot;5&amp;quot;&amp;gt;StarQuest&amp;lt;/font&amp;gt;'));
		$this->assertSame('Death Note (Unfinished)', choosology_title_text('Death Note (&lt;span class=&quot;x&quot; id=&quot;x_5&quot;&gt;Unfinished&lt;/span&gt;)'));
	}

	public function testPlainTitlesKeepTheirWordsAndCase(): void
	{
		$this->assertSame('the only thing that could save them', choosology_title_text('the only thing that could save them'));
		$this->assertSame("Wilson's Cat & Dog", choosology_title_text('Wilson&#039;s Cat &amp; Dog'));
		$this->assertSame('', choosology_title_text('&lt;b&gt;&lt;/b&gt;'));
	}

	public function testSmallCardsUseItEscapedAndWithoutCapitals(): void
	{
		$card = (string) file_get_contents(CHOOSOLOGY_ROOT . '/buildadvflag.php');
		$this->assertStringContainsString("choosology_title_text(\$r['advtitle'])", $card);
		$this->assertStringContainsString("\$title = htmlspecialchars(\$titleText !== ''", $card);
		$css = str_replace("\r\n", "\n", (string) file_get_contents(CHOOSOLOGY_ROOT . '/style/choosology.css'));
		$this->assertMatchesRegularExpression('/\n\.miniflag-title\n\{[^}]*text-transform: none;/', $css);
	}
}
