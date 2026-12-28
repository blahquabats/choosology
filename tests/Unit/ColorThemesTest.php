<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/lib/color-themes.php';

final class ColorThemesTest extends TestCase
{
	protected function tearDown(): void
	{
		choosology_member_forget();
		unset($_SESSION['user']);
	}

	public function testOnlyKnownThemesCount(): void
	{
		$this->assertSame('violet', choosology_color_theme_normalize('violet'));
		foreach (array('', 'nope', '"><b>', null, 3, array('amber')) as $other) {
			$this->assertSame('', choosology_color_theme_normalize($other));
		}
		$this->assertSame(array_merge(array(''), CHOOSOLOGY_COLOR_THEMES), array_keys(choosology_color_theme_names()));
	}

	public function testThePageSaysTheSignedInMembersTheme(): void
	{
		$this->assertSame('', choosology_color_theme_attribute());
		$_SESSION['user'] = 'Ada';
		$GLOBALS['CHOOSOLOGY_MEMBER'] = array('name' => 'Ada', 'color_theme' => 'slate');
		$this->assertSame(' data-theme="slate"', choosology_color_theme_attribute());
		$GLOBALS['CHOOSOLOGY_MEMBER']['color_theme'] = '';
		$this->assertSame('', choosology_color_theme_attribute());
	}

	/** Every theme sets every color that a style asks for, and its text can be read on what it lies on. */
	public function testEveryThemeIsWhole(): void
	{
		$root = dirname(__DIR__, 2);
		$css = (string) file_get_contents($root . '/style/choosology.css');
		preg_match_all('/var\((--th-[a-z-]+), /', $css, $used);
		$used = array_unique($used[1]);
		$this->assertStringNotContainsString('var(--th-accent)', $css, 'A theme color needs the site\'s own color after it');
		$lite = (string) file_get_contents($root . '/lite/style.css');
		foreach (CHOOSOLOGY_COLOR_THEMES as $theme) {
			$this->assertSame(1, preg_match('/^\[data-theme="' . $theme . '"\] \{\s*--th-accent.*?^\}/ms', $css, $block), $theme);
			preg_match_all('/(--th-[a-z-]+): ([^;]+);/', $block[0], $m);
			$set = array_combine($m[1], $m[2]);
			$this->assertSame(array(), array_values(array_diff($used, array_keys($set))), $theme);
			foreach (array('paper', 'tray', 'soft', 'room') as $ground) {
				$this->assertGreaterThanOrEqual(4.5, self::contrast($set['--th-dark'], $set["--th-$ground"]), "$theme: links on $ground");
			}
			$this->assertGreaterThanOrEqual(4.5, self::contrast($set['--th-accent'], '#ffffff'), "$theme: a button's words");
			$this->assertGreaterThanOrEqual(4.5, self::contrast($set['--th-accent'], $set['--th-paper']), "$theme: headings");
			$this->assertGreaterThanOrEqual(4.5, self::contrast($set['--th-bar-ink'], $set['--th-bar']), "$theme: title bars");
			$this->assertStringContainsString('[data-theme="' . $theme . '"] { --lite-navy:', $lite);
		}
	}

	private static function contrast(string $a, string $b): float
	{
		$light = static function (string $hex): float {
			$sum = 0.0;
			foreach (array(0.2126, 0.7152, 0.0722) as $i => $weight) {
				$c = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
				$sum += $weight * ($c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
			}
			return $sum;
		};
		$pair = array($light($a), $light($b));
		return (max($pair) + 0.05) / (min($pair) + 0.05);
	}
}
