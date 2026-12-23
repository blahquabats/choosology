<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** The Ledger pages (mystuff/ledger.php, lite/ledger.php) and their shared helpers. */
final class LedgerPageTest extends TestCase
{
	protected function setUp(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/datascrip-helpers.php';
	}

	public function testPageBounds(): void
	{
		$this->assertSame(array(1, 1), choosology_datascrip_page_bounds(1, 0));
		$this->assertSame(array(1, 1), choosology_datascrip_page_bounds(5, 25));
		$this->assertSame(array(2, 2), choosology_datascrip_page_bounds(5, 26));
		$this->assertSame(array(1, 4), choosology_datascrip_page_bounds(-1, 100));
	}

	public function testMovementsShowTheirSign(): void
	{
		$this->assertStringStartsWith('+<span', choosology_datascrip_movement_html(5));
		$this->assertStringStartsWith('−<span', choosology_datascrip_movement_html(-1200));
		$this->assertStringContainsString('1,200', choosology_datascrip_movement_html(-1200));
	}

	public function testThePanelDoesTheScrolling(): void
	{
		$page = (string) file_get_contents(CHOOSOLOGY_ROOT . '/mystuff/ledger.php');
		$this->assertDoesNotMatchRegularExpression('/class=["\'][^"\']*\bintabs\b/', $page);
		$css = (string) file_get_contents(CHOOSOLOGY_ROOT . '/style/choosology.css');
		$this->assertSame(1, preg_match('/\n\.ms-ledger-page\r?\n\{([^}]*)\}/', $css, $m));
		$this->assertDoesNotMatchRegularExpression('/height|overflow/', $m[1]);
	}
}
