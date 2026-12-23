<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * AGENTS.md and the notes per area in .claude/rules/: short enough to be read, shown for files that
 * exist, and naming only files and functions that are still there.
 */
final class AgentNotesTest extends TestCase
{
	/** @var list<string>|null */
	private static ?array $files = null;

	/** @return list<string> every file of the project, from its root, without installed packages and uploads */
	private static function files(): array
	{
		if (self::$files === null) {
			$skip = array('vendor', 'node_modules', '.git', 'storage', 'pics');
			$dir = new RecursiveDirectoryIterator(CHOOSOLOGY_ROOT, FilesystemIterator::SKIP_DOTS);
			$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator($dir, static fn($f, $k, $it): bool =>
				$it instanceof RecursiveDirectoryIterator && !($it->getSubPath() === '' && in_array($f->getFilename(), $skip, true))));
			self::$files = array();
			foreach ($walk as $f) {
				self::$files[] = str_replace('\\', '/', substr((string) $f->getPathname(), strlen(CHOOSOLOGY_ROOT) + 1));
			}
		}
		return self::$files;
	}

	private static function read(string $path): string
	{
		return str_replace("\r\n", "\n", (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $path));
	}

	/** @return array<string,string> note name => text */
	private static function notes(): array
	{
		$notes = array();
		foreach (glob(CHOOSOLOGY_ROOT . '/.claude/rules/*.md') as $f) {
			$notes[basename($f)] = self::read('.claude/rules/' . basename($f));
		}
		return $notes;
	}

	/** A `paths` pattern as a regular expression: `{a,b}`, `*` within a folder, `**` across folders. */
	private static function pattern(string $glob): string
	{
		$re = strtr(preg_quote($glob, '#'), array('\\*\\*' => '.*', '\\*' => '[^/]*', '\\{' => '(?:', '\\}' => ')', ',' => '|'));
		return '#^' . $re . '$#';
	}

	public function testAgentsMdStaysShortAndListsEveryNote(): void
	{
		$main = self::read('AGENTS.md');
		$this->assertLessThan(200, substr_count($main, "\n"), 'move notes about one area to .claude/rules/');
		$this->assertLessThan(20000, strlen($main), 'move notes about one area to .claude/rules/');
		preg_match_all('/^\| `([\w-]+\.md)` \|/m', $main, $m);
		$this->assertSame(array_keys(self::notes()), $m[1], 'the table in AGENTS.md lists the notes, in order');
	}

	public function testEveryNoteIsShownForFilesThatExist(): void
	{
		foreach (self::notes() as $name => $text) {
			$this->assertLessThan(40000, strlen($text), "$name: Claude Code cuts longer notes off");
			$this->assertSame(1, preg_match('/\A---\npaths:\n((?:  - "[^"\n]+"\n)+)---\n\n# /', $text, $m), "$name starts with its paths and a title");
			preg_match_all('/"([^"]+)"/', $m[1], $globs);
			foreach ($globs[1] as $glob) {
				/* Each choice in {a,b} must match on its own, so a file that is gone is noticed. */
				$each = preg_match('/^(.*)\{([^}]+)\}(.*)$/', $glob, $b)
					? array_map(static fn(string $one): string => $b[1] . $one . $b[3], explode(',', $b[2]))
					: array($glob);
				foreach ($each as $one) {
					$this->assertNotEmpty(preg_grep(self::pattern($one), self::files()), "$name: nothing matches $one");
				}
			}
		}
	}

	/** Files and functions named in `code` are still there. */
	public function testNotesNameThingsThatExist(): void
	{
		$code = '';
		foreach (preg_grep('#^(?!tests/|tools/|scripts/vendor/).*\.(php|js)$|^tests/Support/|^tools/#', self::files()) as $f) {
			$code .= self::read($f) . "\n";
		}
		foreach (self::notes() + array('AGENTS.md' => self::read('AGENTS.md')) as $name => $text) {
			preg_match_all('/`([^`\n]+)`/', $text, $m);
			foreach (array_unique($m[1]) as $said) {
				if (preg_match('#^[\w.-]+(?:/[\w.-]+)+\.(?:php|js|css|json|md|sh|cmd|sql|py|yml|png)$#', $said)) {
					$this->assertContains($said, self::files(), "$name names $said");
				}
				if (preg_match('/^([a-zA-Z]\w+)\(/', $said, $f)) {
					$this->assertMatchesRegularExpression('/\b' . $f[1] . '\b/', $code, "$name names $f[1]()");
				}
			}
		}
	}
}
