<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class RatingCountTest extends TestCase
{
	public function testRoundedLabels(): void
	{
		$this->assertSame('', choosology_rating_count_label(0));
		$this->assertSame('< 10 ratings', choosology_rating_count_label(1));
		$this->assertSame('< 10 ratings', choosology_rating_count_label(9));
		$this->assertSame('10–50 ratings', choosology_rating_count_label(10));
		$this->assertSame('10–50 ratings', choosology_rating_count_label(49));
		$this->assertSame('50–100 ratings', choosology_rating_count_label(50));
		$this->assertSame('50–100 ratings', choosology_rating_count_label(99));
		$this->assertSame('100+ ratings', choosology_rating_count_label(100));
		$this->assertSame('100+ ratings', choosology_rating_count_label(2500));
	}

	public function testTopRatedNeedsFiveRatings(): void
	{
		$this->assertSame(5, CHOOSOLOGY_TOP_RATED_MIN_RATINGS);
		$this->assertSame("(SELECT COUNT(*) FROM ratings rc WHERE rc.adv = a.id AND rc.who <> '' AND rc.who <> a.user) >= 5", choosology_top_rated_min_sql('a'));
	}

	public function testAuthorLineUsesRoundedCount(): void
	{
		require_once dirname(__DIR__, 2) . '/lib/play-surface.php';
		$line = choosology_author_stats_line(array('published_count' => 2, 'play_starts' => 40, 'rating_count' => 12, 'rating_avg' => 4.25));
		$this->assertStringContainsString('average rating 4.3 (10–50 ratings)', $line);
		$this->assertStringNotContainsString('12', $line);
	}
}
