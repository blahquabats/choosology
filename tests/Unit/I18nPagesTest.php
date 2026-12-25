<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/lib/i18n-pages.php';
require_once dirname(__DIR__, 2) . '/lib/about-content.php';
require_once dirname(__DIR__, 2) . '/lib/legal-pages.php';

/**
 * lib/i18n-pages.php: the Markdown documents under lang/<locale>/pages/ (Terms, Privacy, the FAQ).
 */
final class I18nPagesTest extends TestCase
{
	public function testInlineEscapesAndFormats(): void
	{
		$this->assertSame('a &lt;b&gt; &amp; &quot;c&quot;', choosology_i18n_page_inline('a <b> & "c"'));
		$this->assertSame('<b>Liability.</b> The site', choosology_i18n_page_inline('**Liability.** The site'));
		$this->assertSame(
			'see <a href="https://www.cyoa.com/">Choose <b>Your</b> Own</a>',
			choosology_i18n_page_inline('see [Choose **Your** Own](https://www.cyoa.com/)')
		);
		$this->assertSame('<a href="#/terms">Terms</a>', choosology_i18n_page_inline('[Terms]({terms_url})', array(), array('terms_url' => '#/terms')));
		$this->assertSame('<a href="/lite/terms.php?a=1&amp;b=2">T</a>', choosology_i18n_page_inline('[T]({terms_url})', array(), array('terms_url' => '/lite/terms.php?a=1&b=2')));
	}

	public function testUnsafeOrUnknownLinksKeepOnlyTheirWords(): void
	{
		$this->assertSame('click', choosology_i18n_page_inline('[click](javascript:void)'));
		$this->assertSame('click', choosology_i18n_page_inline('[click](//evil.example)'));
		$this->assertSame('click', choosology_i18n_page_inline('[click]({nope})'));
	}

	public function testPlaceholdersTakeTheCallersHtml(): void
	{
		$this->assertSame('<b>Age:</b> <em>rule</em>', choosology_i18n_page_inline('**Age:** {rule}', array('rule' => '<em>rule</em>')));
		$this->assertSame('left {unknown}', choosology_i18n_page_inline('left {unknown}'));
	}

	public function testBlocksBecomeParagraphsListsAndSections(): void
	{
		$doc = choosology_i18n_page_parse("<!-- note\nfor editors -->\n# Title\n\nFirst line\nwraps on.\n\n1. One\n\n1. Two\n   continued\n\nAfter.\n\n## Q?\n\nA.\n");
		$this->assertSame('Title', $doc['title']);
		$this->assertSame(
			'<p>First line wraps on.</p><ol class="legal-list"><li>One</li><li>Two continued</li></ol><p>After.</p><h3>Q?</h3><p>A.</p>',
			choosology_i18n_page_blocks_html($doc['blocks'], array(), array(), 'legal-list')
		);
		$this->assertSame('First line wraps on.<br><br>One', choosology_i18n_page_blocks_html(array_slice($doc['blocks'], 0, 2), array(), array(), '', true));
	}

	public function testMissingLocaleFallsBackToEnglish(): void
	{
		$this->assertSame(choosology_i18n_page_path('terms', 'en'), choosology_i18n_page_path('terms', 'xx'));
		$this->assertSame('', choosology_i18n_page_path('../en/terms'));
		$this->assertSame('', choosology_i18n_page_path('nonexistent'));
	}

	public function testTermsAndPrivacyRender(): void
	{
		$terms = choosology_terms_page();
		$this->assertSame('Terms and Conditions', $terms['title']);
		$this->assertStringStartsWith('<ol class="legal-list"><li>' . htmlspecialchars(choosology_signup_under13_policy(), ENT_QUOTES, 'UTF-8') . '</li>', $terms['html']);
		$this->assertSame(12, substr_count($terms['html'], '<li>'));
		$this->assertStringContainsString('<b>Governing law.</b> These terms are governed by California law.', $terms['html']);

		$privacy = choosology_privacy_page('/lite/terms.php');
		$this->assertSame('Privacy Policy', $privacy['title']);
		$this->assertSame(9, substr_count($privacy['html'], '<p>'));
		$this->assertStringContainsString('<b>Age:</b> ' . htmlspecialchars(choosology_signup_under13_policy(), ENT_QUOTES, 'UTF-8'), $privacy['html']);
		$this->assertStringContainsString('violates the <a href="/lite/terms.php">Terms and Conditions</a> agreed', $privacy['html']);
	}

	public function testFaqComesFromItsDocument(): void
	{
		$this->assertSame('FAQ (Frequently Assumed Questions)', choosology_about_faq_heading());
		$faq = choosology_about_faq('#/terms');
		$this->assertCount(6, $faq);
		$this->assertSame('What is Choosology?', $faq[0]['q']);
		$this->assertStringContainsString('&quot;<a href="https://www.cyoa.com/">Choose Your Own Adventure</a>&quot; series', $faq[0]['a_html']);
		$this->assertSame('Nothing. Choosology is now and will always be completely free.', $faq[1]['a_html']);
		$this->assertStringContainsString('<a href="#/terms">See our Terms and Conditions for more details.</a>', $faq[5]['a_html']);
		$lite = choosology_about_faq('/lite/terms.php');
		$this->assertStringContainsString('<a href="/lite/terms.php">', $lite[5]['a_html']);
	}

	/** Every translated document must have an English original, the same placeholders, and no HTML. */
	public function testEveryDocumentMatchesItsEnglishOriginal(): void
	{
		$root = dirname(__DIR__, 2) . '/lang';
		$docs = glob($root . '/*/pages/*.md');
		$this->assertNotEmpty($docs);
		$names = function (string $src): array {
			$src = (string) preg_replace('/<!--.*?-->/s', '', $src);
			preg_match_all('/\{([a-z0-9_]+)\}/', $src, $m);
			$list = array_values(array_unique($m[1]));
			sort($list);
			return $list;
		};
		foreach ($docs as $path) {
			$rel = substr($path, strlen($root) + 1);
			$en = $root . '/en/pages/' . basename($path);
			$this->assertFileExists($en, "$rel has no English original");
			$src = (string) file_get_contents($path);
			$doc = choosology_i18n_page_parse($src);
			$this->assertNotSame('', $doc['title'], "$rel needs a '# ' title line");
			$this->assertSame($names((string) file_get_contents($en)), $names($src), "$rel placeholders differ from English");
			$body = (string) preg_replace('/<!--.*?-->/s', '', $src);
			$this->assertDoesNotMatchRegularExpression('/<\/?[a-z]/i', $body, "$rel: HTML isn't supported (use **bold** and [words](address))");
		}
	}

	/** Each document the code loads exists in English. */
	public function testDocumentsUsedByTheCodeExist(): void
	{
		foreach (array('terms', 'privacy', 'faq') as $name) {
			$this->assertFileExists(dirname(__DIR__, 2) . "/lang/en/pages/$name.md");
		}
	}

	/** Helpers that format catalog text load lib/i18n.php themselves, so any page can include them. */
	public function testHelpersThatUseTheCatalogLoadIt(): void
	{
		$root = dirname(__DIR__, 2);
		foreach (glob($root . '/lib/*.php') as $path) {
			$src = (string) file_get_contents($path);
			if (basename($path) === 'i18n.php' || !preg_match('/(?<![\w>$:])(t|th|ta)\(\s*[\'"]/', $src)) {
				continue;
			}
			$this->assertMatchesRegularExpression(
				'#require(_once)?\s*\(?\s*__DIR__\s*\.\s*[\'"]/(i18n|i18n-pages|choosology-core)\.php#',
				$src,
				'lib/' . basename($path) . " calls t()/th()/ta() but doesn't load lib/i18n.php"
			);
		}
	}
}
