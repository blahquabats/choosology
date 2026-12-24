<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * lib/html-sanitizer.php: author HTML keeps the editor's formatting, never
 * runs script, and always comes out as balanced markup that cannot break
 * the page around it.
 */
final class HtmlSanitizerTest extends TestCase
{
	/** @return array<string, array{string}> */
	public static function attacks(): array
	{
		return array(
			'script' => array('<script>alert(1)</script>after'),
			'img onerror' => array('<img src=x onerror=alert(1)>'),
			'slash attribute' => array('<b/onmouseover=alert(1)>b</b>'),
			'svg onload' => array('<svg onload=alert(1)><circle/></svg>'),
			'javascript link' => array('<a href="javascript:alert(1)">x</a>'),
			'entity-hidden scheme' => array('<a href="jav&#x09;ascript:alert(1)">x</a>'),
			'spaced scheme' => array('<a href=" JaVaScRiPt:alert(1)">x</a>'),
			'data link' => array('<a href="data:text/html,<script>alert(1)</script>">x</a>'),
			'vbscript img' => array('<img src="vbscript:x.png">'),
			'iframe' => array('<iframe src="//evil"></iframe>'),
			'object' => array('<object data="x.swf"></object><embed src="x.swf">'),
			'form' => array('<form action="//evil"><input name="p" type="password"><button>go</button></form>'),
			'style tag' => array('<style>body{display:none}</style>'),
			'css url' => array('<p style="background:url(javascript:alert(1))">x</p>'),
			'css expression' => array('<p style="width:expression(alert(1))">x</p>'),
			'css escape' => array('<p style="background:u\\72l(x)">x</p>'),
			'meta refresh' => array('<meta http-equiv="refresh" content="0;url=//evil">'),
			'base' => array('<base href="//evil/">'),
			'details ontoggle' => array('<details open ontoggle=alert(1)>d</details>'),
			'math mutation' => array('<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>'),
			'noscript mutation' => array('<noscript><p title="</noscript><img src=x onerror=alert(1)>">'),
			'cdata' => array('<svg><![CDATA[><img src=x onerror=alert(1)>]]></svg>'),
			'form mutation' => array('<form><math><mtext></form><form><mglyph><style></math><img src onerror=alert(1)>'),
			'xmp' => array('<xmp><script>alert(1)</script></xmp>'),
			'conditional comment' => array('<!--[if IE]><script>alert(1)</script><![endif]-->x'),
			'link stylesheet' => array('<link rel="stylesheet" href="//evil/x.css">'),
			'srcdoc' => array('<iframe srcdoc="<script>alert(1)</script>"></iframe>'),
			'formaction' => array('<button formaction="javascript:alert(1)">x</button>'),
			'id clobbering' => array('<div id="loginbox" name="screenid" class="choice" data-x="1">x</div>'),
		);
	}

	/** @dataProvider attacks */
	public function testNothingCanRunScript(string $html): void
	{
		foreach (array('block', 'inline', 'bio', 'title') as $profile) {
			$out = choosology_html_sanitize($html, $profile);
			$this->assertDoesNotMatchRegularExpression('/<(script|iframe|object|embed|form|input|button|style|meta|base|link|svg|math)\b/i', $out, $profile);
			$this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $out, $profile);
			$this->assertDoesNotMatchRegularExpression('/(javascript|vbscript|data)\s*:/i', $out, $profile);
			$this->assertDoesNotMatchRegularExpression('/url\s*\(|expression\s*\(/i', $out, $profile);
			$this->assertDoesNotMatchRegularExpression('/\s(id|class|name|data-[a-z-]+|srcdoc|formaction)\s*=/i', $out, $profile);
			$this->assertSame($out, choosology_html_sanitize($out, $profile), "$profile: cleaning twice changes nothing");
		}
	}

	/** @return array<string, array{string, string}> */
	public static function pageBreakers(): array
	{
		return array(
			'stray closing divs' => array('</div></div></div><p>after</p>', '<p>after</p>'),
			'document tags' => array('</body></html><p>z</p>', '<p>z</p>'),
			'open table' => array('<table><tr><td>open cell', '<table><tr><td>open cell</td></tr></table>'),
			'textarea end' => array('</textarea><b>x</b>', '<b>x</b>'),
			'mismatched' => array('<p>a<p>b</div>c', '<p>a</p><p>bc</p>'),
			'unclosed link' => array('<a href="https://x.example">open', '<a href="https://x.example" rel="nofollow">open</a>'),
			'list soup' => array('<ul><li>one<li>two</ul></li></ul>', '<ul><li>one</li><li>two</li></ul>'),
		);
	}

	/** @dataProvider pageBreakers */
	public function testOutputIsAlwaysBalanced(string $html, string $expected): void
	{
		$this->assertSame($expected, choosology_html_sanitize($html));
	}

	public function testNoStyleCanLeaveTheStory(): void
	{
		$css = choosology_css_sanitize('position:fixed; top:0; z-index:99999; margin-top:-500px; width:99999px; color:red; display:none');
		$this->assertSame('color: red; display: none', $css);
		$this->assertSame('', choosology_css_sanitize('behavior:url(x.htc)'));
		$this->assertSame('', choosology_css_sanitize('color:red /* hidden */'));
	}

	public function testEditorFormattingSurvives(): void
	{
		$cases = array(
			'<p style="text-align: center"><span style="color: #e03e2d; font-family: \'comic sans ms\', sans-serif; font-size: 24px">Hello <strong>world</strong></span></p>',
			'<table border="1" style="border-collapse: collapse; width: 100%"><tbody><tr><td style="width: 50%">a</td><td>b</td></tr></tbody></table>',
			'<ul><li>one</li><li><em>two</em></li></ul><ol start="3"><li>three</li></ol>',
			'<h2>Heading</h2><blockquote>quote</blockquote><hr><p><a href="https://example.com" target="_blank" rel="noopener noreferrer nofollow">link</a></p>',
			'<p><img src="ajax/pic.php?id=5" alt="lab" width="120"></p>',
			'<font color="red" face="Arial" size="4">legacy</font><center>centered</center>',
			'<p>Ünïcödé 🙂 — “quotes” &amp; ampersands &lt;not a tag&gt;</p>',
		);
		foreach ($cases as $html) {
			$this->assertSame($html, choosology_html_sanitize($html), $html);
		}
	}

	public function testWordPasteKeepsTheText(): void
	{
		$word = '<!--[if gte mso 9]><xml><w:WordDocument></w:WordDocument></xml><![endif]--><p class="MsoNormal"><o:p>Word</o:p> para</p>';
		$this->assertSame('<p>Word para</p>', choosology_html_sanitize($word));
	}

	public function testProfiles(): void
	{
		$this->assertSame('<p>Go <b>left</b></p>xy', choosology_html_sanitize('<p>Go <b>left</b></p><h1>x</h1><a href="https://x">y</a>', 'inline'));
		$this->assertSame('<b>Big</b> title', choosology_html_sanitize('<b>Big</b> <img src="a.png">title', 'title'));
		$this->assertSame('Tom &amp; &lt;Jerry&gt;', choosology_plain_text_html('Tom & <b>&lt;Jerry&gt;</b>'));
	}

	public function testEditorConfigMirrorsTheServer(): void
	{
		$cfg = choosology_html_editor_config('block');
		$this->assertStringContainsString('a[style|title|dir|lang|href|target|rel]', $cfg['valid_elements']);
		$this->assertStringNotContainsString('script', $cfg['valid_elements']);
		$this->assertStringContainsString('script', $cfg['invalid_elements']);
		$this->assertStringContainsString('font-family', $cfg['valid_styles']['*']);
		$this->assertDoesNotMatchRegularExpression('/(^|,)(position|z-index)(,|$)/', $cfg['valid_styles']['*']);
		$this->assertTrue($cfg['xss_sanitization']);
	}

	public function testStoredStylesAreSafeInAnyAttribute(): void
	{
		$css = choosology_css_decl_safe("color:#000;font-family:'Trebuchet MS', sans-serif\"><svg onload=alert(1)>");
		$this->assertStringNotContainsString('"', $css);
		$this->assertStringNotContainsString("'", $css);
		$this->assertStringNotContainsString('<', $css);
		$this->assertSame('', choosology_css_color_or("red'><svg onload=alert(1)>", ''));
		$this->assertSame('#abc', choosology_css_color_or('#abc', ''));
	}

	/** What an author typed reads back as typed, in every kind of field, however often it is saved. */
	public function testTypedAngleBracketsAreKept(): void
	{
		foreach (array('I <3 you', 'The <door> opens', '5<6 and 7>2', '<-- left', '<b>not bold</b>', 'Type &lt; or &amp;lt;', 'Tom & "Jerry"', "it's a<b", '</p>', '&#60;') as $typed) {
			$html = '<p>' . htmlspecialchars($typed, ENT_NOQUOTES) . ' <b>x</b></p>';
			foreach (array('block' => 'choosology_screen_body_html', 'inline' => 'choosology_choice_label_html') as $profile => $read) {
				foreach (array($html, htmlspecialchars($typed, ENT_NOQUOTES)) as $sent) {
					$stored = choosology_author_html($sent, $profile);
					$this->assertStringNotContainsString('&lt;', $stored);
					$shown = $read($stored);
					$this->assertStringStartsWith($typed, html_entity_decode(strip_tags($shown), ENT_QUOTES, 'UTF-8'), "$profile: $typed");
					$this->assertSame($stored, choosology_author_html($shown, $profile), 'saved again from the editor');
					$this->assertSame($stored, choosology_author_html($stored, $profile), 'saved again as stored');
				}
			}
			$stored = choosology_plain_store($typed, 255);
			$this->assertSame($typed, choosology_plain_text($stored));
			$this->assertSame(htmlspecialchars($typed, ENT_QUOTES), choosology_plain_text_html($stored));
			$this->assertSame($typed, choosology_title_text($stored));
			$this->assertSame($typed, html_entity_decode(strip_tags(choosology_description_html($stored)), ENT_QUOTES, 'UTF-8'));
			$this->assertStringNotContainsString('<', $stored, 'nothing in it can become a tag');
		}
		$this->assertSame(60, mb_strlen(choosology_plain_store(str_repeat('é', 70), 60)));
		$this->assertSame(str_repeat('a', 55) . '&#60;', choosology_plain_store(str_repeat('a', 55) . '<bcd', 60));
		$this->assertSame(str_repeat('a', 58), choosology_plain_store(str_repeat('a', 58) . '<b', 60), 'never half of a stored "<"');
	}

	/** Stories from the site's first years are stored encoded, once or twice; they read as they always did. */
	public function testOldEncodedStoriesStillRead(): void
	{
		$html = '<div style="text-align: center"><b>Bold</b> &amp; <font color="red">red</font>, 1 &lt; 2</div>';
		foreach (array($html, htmlspecialchars($html), htmlspecialchars(htmlspecialchars($html))) as $stored) {
			$this->assertSame($html, choosology_screen_body_html($stored));
		}
		foreach (array('<i>Go</i> &amp; see', htmlspecialchars('<i>Go</i> &amp; see'), htmlspecialchars(htmlspecialchars('<i>Go</i> &amp; see'))) as $stored) {
			$this->assertSame('<i>Go</i> &amp; see', choosology_choice_label_html($stored));
		}
		$title = "<font size='5'>Bob's & Co</font>";
		foreach (array($title, htmlspecialchars($title, ENT_QUOTES), htmlspecialchars(htmlspecialchars($title, ENT_QUOTES), ENT_QUOTES)) as $stored) {
			$this->assertSame("Bob's & Co", choosology_plain_text($stored));
			$this->assertSame("Bob's & Co", choosology_title_text($stored));
		}
		$this->assertSame('<p>Said &lt;quietly&gt;.</p>', choosology_screen_body_html('<p>Said &lt;quietly&gt;.</p>'), 'saved this year, before "<" was stored as a number');
		$bad = htmlspecialchars(htmlspecialchars('<p onclick="x()">a<script>alert(1)</script></p>'));
		$this->assertSame('<p>a</p>', choosology_screen_body_html($bad));
	}

	public function testEveryAuthorWritePathCleans(): void
	{
		$checks = array(
			'vised/saveadvscreen.php' => array('choosology_screen_save('),
			'lib/screen-save.php' => array("choosology_author_html(choosology_screen_html_trim_tag_newlines(\$html), 'block')", "'inline')", 'choosology_plain_store('),
			'lib/write-helpers.php' => array('choosology_screen_save(', 'choosology_try_save_screen(', 'choosology_add_choice_clean('),
			'lib/try-draft.php' => array("'block')", "'inline')"),
			'lib/try-draft-save.php' => array("choosology_author_html("),
			'lib/account-helpers.php' => array("choosology_html_sanitize(\$html, 'bio')"),
			'lib/experiment-save.php' => array('choosology_plain_store($title, 255)', "choosology_plain_store((string) (\$data['description']", 'choosology_css_color_safe(', 'choosology_css_sanitize('),
			'view.php' => array('choosology_screen_body_html(', 'choosology_choice_label_html(', 'choosology_title_html('),
			'ajax/screenajax.php' => array('choosology_screen_body_html(', 'choosology_choice_label_html('),
			'lite/view.php' => array('choosology_screen_body_html(', 'choosology_choice_label_html('),
			'vised/screeneditor.php' => array('choosology_screen_body_html(', 'choosology_html_editor_config('),
		);
		foreach ($checks as $file => $needles) {
			$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $file);
			foreach ($needles as $n) {
				$this->assertStringContainsString($n, $src, $file);
			}
		}
	}
}
