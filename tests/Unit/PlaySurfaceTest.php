<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/play-surface.php';

use PHPUnit\Framework\TestCase;

final class PlaySurfaceTest extends TestCase
{
	public function testStartOverIsHiddenOnTheOpeningScreen(): void
	{
		$this->assertFalse(choosology_play_show_start_over('10', '10'));
		$this->assertFalse(choosology_play_show_start_over(10, '10'));
		$this->assertFalse(choosology_play_show_start_over('', '10'));
		$this->assertTrue(choosology_play_show_start_over('11', '10'));
	}

	public function testAuthorHrefIsAPublicRoute(): void
	{
		$this->assertSame('#/author/Jack%20fern', choosology_author_profile_href('Jack fern', 'classic'));
		$lite = choosology_author_profile_href('Jack fern', 'lite');
		$this->assertStringContainsString('author.php?user=Jack%20fern', $lite);
		$this->assertStringNotContainsString('account.php', $lite);
	}

	/** Profiles are for members: signed-out visitors see names, not links. */
	public function testOnlyMembersGetNamesAsLinks(): void
	{
		foreach (array('classic', 'lite') as $surface) {
			$this->assertSame('Ada &amp; Bo', choosology_author_byline_html('Ada & Bo', $surface));
		}
		$_SESSION['user'] = 'reader';
		$this->assertSame('guest', choosology_author_byline_html('guest', 'classic'));
		$this->assertStringContainsString('href="#/author/Ada"', choosology_author_byline_html('Ada', 'classic'));
		unset($_SESSION['user']);
	}

	public function testBadgeNumberAndBarcodeAreStablePerResearcher(): void
	{
		$this->assertSame('CL-00042', choosology_author_badge_number(42));
		$this->assertSame('CL-123456', choosology_author_badge_number(123456));
		$a = choosology_author_barcode_widths('Ada');
		$this->assertSame($a, choosology_author_barcode_widths('Ada'));
		$this->assertNotSame($a, choosology_author_barcode_widths('Grace'));
		$this->assertCount(68, $a);
		foreach ($a as $w) {
			$this->assertContains($w, array(1, 2, 3));
		}
	}

	public function testBadgeCarriesTheProfileAndEscapesIt(): void
	{
		$profile = array(
			'name' => 'Ada <b>', 'id' => 7, 'staff' => false, 'degrees' => 3, 'joined' => 'Jun 22, 2009',
			'published_count' => 2, 'play_starts' => 40, 'rating_avg' => 4.25, 'rating_count' => 12,
		);
		$classic = choosology_author_badge_html($profile, '', 'classic');
		$this->assertStringContainsString('author-badge--classic', $classic);
		$this->assertStringContainsString('author-badge-clip', $classic);
		$this->assertStringContainsString('Ada &lt;b&gt;', $classic);
		$this->assertStringNotContainsString('Ada <b>', $classic);
		$this->assertStringContainsString('ID CL-00007', $classic);
		$this->assertStringContainsString('Since Jun 22, 2009', $classic);
		$this->assertStringContainsString('<dt>Rating</dt><dd>4.3<small>', $classic);
		$this->assertStringContainsString('<dt>Degrees</dt><dd>3</dd>', $classic);
		$this->assertStringContainsString('>Researcher<', $classic);
		$this->assertStringContainsString(th('browse.badge.no_photo'), $classic);

		$lite = choosology_author_badge_html(array('staff' => true, 'rating_count' => 0) + $profile, 'pic.png', 'lite');
		$this->assertStringContainsString('author-badge--lite', $lite);
		$this->assertStringNotContainsString('author-badge-clip', $lite);
		$this->assertStringContainsString('>' . t('browse.badge.staff') . '<', $lite);
		$this->assertStringContainsString('<dt>Rating</dt><dd>—<small>no ratings yet</small>', $lite);
		$this->assertStringContainsString('<img src="pic.png"', $lite);
	}

	public function testBothProfilePagesUseTheBadge(): void
	{
		foreach (array('author.php', 'lite/author.php') as $page) {
			$src = (string) file_get_contents(dirname(__DIR__, 2) . '/' . $page);
			$this->assertStringContainsString('choosology_author_badge_html($profile, $picUrl,', $src, $page);
			$this->assertStringContainsString("th('browse.author.notes')", $src, $page);
		}
	}

	public function testExperimentCardsShowEmptyNotesAndNoSelfRatingForTheAuthor(): void
	{
		$root = dirname(__DIR__, 2);
		$flag = (string) file_get_contents($root . '/buildadvflag.php');
		$this->assertStringContainsString("<em class='expnotes-none'>\" . th('browse.card.notes_none') . \"</em>", $flag);
		$this->assertSame('None provided', choosology_i18n_message('browse.card.notes_none', 'en'));
		$aux = str_replace("\r\n", "\n", (string) file_get_contents($root . '/lib/rating-helpers.php'));
		$this->assertStringContainsString('$mine = $isAuthor ? 0 : (', $aux);
	}
}
