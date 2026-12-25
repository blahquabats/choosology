<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * lib/i18n.php: message formatting, locale choice, and the catalogs under lang/.
 */
final class I18nTest extends TestCase
{
	protected function tearDown(): void
	{
		choosology_i18n_set_locale('');
	}

	private static function cases(): array
	{
		return json_decode((string) file_get_contents(CHOOSOLOGY_ROOT . '/tests/fixtures/i18n-cases.json'), true);
	}

	public function testPlainFormattingMatchesSharedCases(): void
	{
		$id = function (string $s): string {
			return $s;
		};
		foreach (self::cases()['plain'] as $c) {
			$this->assertSame($c['out'], choosology_i18n_format($c['msg'], $c['params'], $c['locale'], $id, $id), $c['msg']);
		}
	}

	public function testHtmlFormattingMatchesSharedCases(): void
	{
		$esc = function (string $s): string {
			return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
		};
		foreach (self::cases()['html'] as $c) {
			$this->assertSame($c['out'], choosology_i18n_format($c['msg'], $c['params'], $c['locale'], 'choosology_i18n_escape_text', $esc, $c['html']), $c['msg']);
		}
	}

	public function testTranslatesFromTheEnglishCatalog(): void
	{
		$this->assertSame('← Start over', t('reader.nav.start_over'));
		$this->assertSame('More by Ada', t('reader.suggest.more_by', array('author' => 'Ada')));
		$this->assertSame('You have cataloged <strong>1</strong> end screen in this experiment.', th('reader.ending.found', array('count' => 1)));
		$this->assertSame('You have cataloged <strong>3</strong> end screens in this experiment.', th('reader.ending.found', array('count' => 3)));
		$this->assertSame('Your read-throughs aren&#039;t counted.', ta('reader.preview.not_counted'));
	}

	public function testMissingKeyReturnsTheKey(): void
	{
		$this->assertSame('reader.no_such_key', t('reader.no_such_key'));
		$this->assertSame('nonamespace', t('nonamespace'));
	}

	public function testUnknownLocaleFallsBackToEnglish(): void
	{
		choosology_i18n_set_locale('xx');
		$this->assertSame('Theater mode', t('reader.theater.enter'));
	}

	public function testAcceptLanguageMatching(): void
	{
		$sup = array('en', 'es', 'pt-BR');
		$this->assertSame('es', choosology_i18n_match_accept('es-MX,es;q=0.9,en;q=0.8', $sup));
		$this->assertSame('pt-BR', choosology_i18n_match_accept('pt', $sup));
		$this->assertSame('en', choosology_i18n_match_accept('fr;q=0.9, en;q=0.5', $sup));
		$this->assertSame('es', choosology_i18n_match_accept('en;q=0.2, es', $sup));
		$this->assertSame('', choosology_i18n_match_accept('de', $sup));
		$this->assertSame('', choosology_i18n_match_accept('', $sup));
	}

	public function testScriptPayloadHasTheNamespace(): void
	{
		$html = choosology_i18n_script_html(array('reader'));
		$this->assertStringContainsString('"reader.theater.enter":"Theater mode"', $html);
		$this->assertStringNotContainsString('</script><', substr($html, 0, -9));
	}

	/* ---------------------------------------------------------------- catalog checks */

	/** @return array<string, array<string, mixed>> locale/ns => decoded file */
	private static function catalogFiles(): array
	{
		$out = array();
		foreach (glob(CHOOSOLOGY_ROOT . '/lang/*/*.json') as $path) {
			$out[basename(dirname($path)) . '/' . basename($path, '.json')] = $path;
		}
		return $out;
	}

	private static function placeholders(string $msg): array
	{
		preg_match_all('/\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*[,}]/', $msg, $m);
		$names = array_values(array_unique($m[1]));
		sort($names);
		return $names;
	}

	private static function balanced(string $msg): bool
	{
		$depth = 0;
		for ($i = 0, $n = strlen($msg); $i < $n; $i++) {
			if ($msg[$i] === '{') {
				$depth++;
			} elseif ($msg[$i] === '}' && --$depth < 0) {
				return false;
			}
		}
		return $depth === 0;
	}

	public function testCatalogsAreWellFormed(): void
	{
		$files = self::catalogFiles();
		$this->assertNotEmpty($files);
		foreach ($files as $id => $path) {
			[$locale, $ns] = explode('/', $id);
			$data = json_decode((string) file_get_contents($path), true);
			$this->assertIsArray($data, "$id is valid JSON");
			foreach ($data as $key => $val) {
				if ($key[0] === '_') {
					continue;
				}
				$this->assertStringStartsWith($ns . '.', $key, "$id: key $key belongs to namespace $ns");
				$msg = is_array($val) ? ($val['message'] ?? null) : $val;
				$this->assertIsString($msg, "$id: $key has a message");
				$this->assertTrue(self::balanced($msg), "$id: $key has balanced braces");
				$this->assertDoesNotMatchRegularExpression('#<(?=[A-Za-z/])(?!/?(strong|em|b|i)>|br\s*/?>)#', $msg, "$id: $key uses only <strong>/<em>/<b>/<i>/<br>");
				if ($locale === 'en') {
					$this->assertTrue(is_array($val) && trim((string) ($val['context'] ?? '')) !== '', "en/$ns: $key has a context note for translators");
				}
			}
		}
	}

	public function testTranslationsUseTheSamePlaceholdersAsEnglish(): void
	{
		$this->addToAssertionCount(1); // nothing to compare until a second language exists
		foreach (self::catalogFiles() as $id => $path) {
			[$locale, $ns] = explode('/', $id);
			if ($locale === 'en') {
				continue;
			}
			$en = choosology_i18n_catalog('en', $ns);
			foreach (choosology_i18n_catalog($locale, $ns) as $key => $msg) {
				$this->assertArrayHasKey($key, $en, "$id: $key also exists in English");
				$this->assertSame(self::placeholders($en[$key]), self::placeholders($msg), "$id: $key placeholders");
			}
		}
	}

	/** Message keys written as literals in PHP (t/th/ta) and JS (i18n.t/th). */
	private static function keysUsedInCode(): array
	{
		$used = array();
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CHOOSOLOGY_ROOT, FilesystemIterator::SKIP_DOTS));
		foreach ($it as $file) {
			$p = str_replace('\\', '/', $file->getPathname());
			if (!preg_match('/\.(php|js)$/', $p) || preg_match('#/(vendor|node_modules|oldstuff|tests|\.git|lang)/|/(lib|scripts)/i18n\.(php|js)$#', $p)) {
				continue;
			}
			preg_match_all('/[\'"]([a-z][a-z0-9_]*\.[a-z0-9_.]+)[\'"]/', (string) file_get_contents($p), $m);
			foreach ($m[1] as $k) {
				$used[$k][] = substr($p, strlen(CHOOSOLOGY_ROOT) + 1);
			}
		}
		return $used;
	}

	public function testEveryKeyUsedInCodeExistsAndEveryEnglishKeyIsUsed(): void
	{
		$used = self::keysUsedInCode();
		$namespaces = array();
		foreach (self::catalogFiles() as $id => $_) {
			$namespaces[explode('/', $id)[1]] = true;
		}
		foreach ($used as $key => $where) {
			$ns = strstr($key, '.', true);
			if (!isset($namespaces[$ns]) || substr($key, -1) === '.' || preg_match('/\.(php|js|css|json|png|gif|jpe?g|svg|html?|md|txt|sql)$/', $key)) {
				continue; // not a message key (file names, css classes…)
			}
			$this->assertNotNull(choosology_i18n_message($key, 'en'), "$key is used in " . implode(', ', array_unique($where)) . ' but missing from lang/en/' . $ns . '.json');
		}
		foreach (array_keys($namespaces) as $ns) {
			/* Keys built in code from data (e.g. office.item.<item_key>.label) are listed in _meta.dynamic_prefixes. */
			$meta = json_decode((string) file_get_contents(CHOOSOLOGY_ROOT . "/lang/en/$ns.json"), true)['_meta'] ?? array();
			$dynamic = (array) ($meta['dynamic_prefixes'] ?? array());
			foreach (array_keys(choosology_i18n_catalog('en', $ns)) as $key) {
				foreach ($dynamic as $prefix) {
					if (strpos($key, $prefix) === 0) {
						continue 2;
					}
				}
				$this->assertArrayHasKey($key, $used, "lang/en/$ns.json: $key is not used anywhere");
			}
		}
	}

	/** The owner's choice for everything the site shows (AGENTS.md "User-facing text"). */
	public function testSpellingIsAmerican(): void
	{
		$british = '/colour|labell(?:ed|ing)|cancell(?:ed|ing)|travell|favour|behaviour|honour|humour|neighbour|rumour|flavour|\bcentre|theatre|\bgrey|catalogu(?:ed|ing)|analyse|licence|defence|offence\b|practise|judgement|whilst|amongst|learnt|\bcarer|artefact|sceptic|\btick(?:s|ed|ing)?\b|untick'
			. '|(?:organ|real|recogn|apolog|custom|summar|categor|final|initial|personal|special|author|critic|emphas|optim|memor|priorit|visual|general|character)is(?:e|es|ed|ing|ation)\b/iu';
		$text = array();
		foreach (self::catalogFiles() as $id => $path) {
			if (strpos($id, 'en/') === 0) {
				foreach (choosology_i18n_catalog('en', explode('/', $id)[1]) as $key => $message) {
					$text[$key] = $message;
				}
			}
		}
		foreach (glob(CHOOSOLOGY_ROOT . '/lang/en/pages/*.md') as $path) {
			$text[basename($path)] = (string) file_get_contents($path);
		}
		require_once CHOOSOLOGY_ROOT . '/lib/guide-helpers.php';
		foreach (choosology_guide_interaction_seed() as $talk) {
			$text['lab guide: ' . $talk['key']] = implode(' ', array_column($talk['beats'], 'body')) . ' ' . implode(' ', array_column($talk['beats'], 'body_lite'));
		}
		foreach ($text as $where => $words) {
			$this->assertDoesNotMatchRegularExpression($british, $words, $where);
		}
	}

	/** Built-in office items are named in office.json; the English there must match the seed. */
	public function testBuiltInOfficeItemsHaveMatchingMessages(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/office-helpers.php';
		$defs = choosology_office_catalog_defs();
		$this->assertNotEmpty($defs);
		$itemKeys = array();
		foreach ($defs as $def) {
			$itemKeys['office.item.' . $def['item_key'] . '.label'] = true;
			$itemKeys['office.item.' . $def['item_key'] . '.blurb'] = true;
			$this->assertSame($def['label'], choosology_i18n_message('office.item.' . $def['item_key'] . '.label', 'en'), $def['item_key']);
			$this->assertSame($def['blurb'], choosology_i18n_message('office.item.' . $def['item_key'] . '.blurb', 'en'), $def['item_key']);
		}
		foreach (array_keys(choosology_i18n_catalog('en', 'office')) as $key) {
			if (strpos($key, 'office.item.') === 0) {
				$this->assertArrayHasKey($key, $itemKeys, "$key names no built-in item");
			}
		}
	}
}
