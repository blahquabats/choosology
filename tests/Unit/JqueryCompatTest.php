<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The site runs jQuery 3 (with Migrate as a safety net for the older plugins).
 * Our own scripts stay off APIs that jQuery 3 removed or deprecated, so a later
 * move to jQuery 4 does not depend on Migrate.
 */
final class JqueryCompatTest extends TestCase
{
	private const BANNED = array(
		'/\.(success|error|complete)\(\s*function/' => 'jqXHR .success/.error/.complete (use .done/.fail/.always)',
		'/\$\.parseJSON\(|jQuery\.parseJSON\(/' => '$.parseJSON (use JSON.parse)',
		'/\$\.trim\(|jQuery\.trim\(/' => '$.trim (use String#trim)',
		'/\.(live|die|andSelf)\(/' => 'removed .live/.die/.andSelf',
		'/\.size\(\)/' => 'removed .size() (use .length)',
		'/\$\.browser|jQuery\.browser/' => 'removed $.browser',
		'/\.(load|unload)\(\s*function/' => 'removed .load(fn)/.unload(fn) event shorthands',
		'/\$\(window\)\.(scroll|resize)\(\s*function/' => 'event shorthand on window (use .on)',
		'/attr\(\s*["\']hidden["\']\s*,\s*(true|false)\s*\)/' => 'attr("hidden", bool) (use .prop)',
	);

	/** @return list<string> */
	private function appFiles(): array
	{
		$files = array_merge(glob(CHOOSOLOGY_ROOT . '/scripts/*.js'), glob(CHOOSOLOGY_ROOT . '/scripts/lib/*.js'), glob(CHOOSOLOGY_ROOT . '/vised/*.js'));
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CHOOSOLOGY_ROOT, FilesystemIterator::SKIP_DOTS));
		foreach ($it as $f) {
			$rel = substr($f->getPathname(), strlen(CHOOSOLOGY_ROOT) + 1);
			if ($f->getExtension() === 'php' && !preg_match('#^(oldstuff|vendor|tests|node_modules|scripts/vendor)/#', $rel)) {
				$files[] = $f->getPathname();
			}
		}
		return $files;
	}

	public function testOwnScriptsAvoidRemovedJqueryApis(): void
	{
		$hits = array();
		foreach ($this->appFiles() as $file) {
			$src = (string) file_get_contents($file);
			foreach (self::BANNED as $re => $why) {
				if (preg_match_all($re, $src, $m, PREG_OFFSET_CAPTURE)) {
					foreach ($m[0] as $hit) {
						$line = substr_count(substr($src, 0, $hit[1]), "\n") + 1;
						$hits[] = substr($file, strlen(CHOOSOLOGY_ROOT) + 1) . ":$line $why";
					}
				}
			}
		}
		$this->assertSame(array(), $hits);
	}
}
