<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/adventure-review-helpers.php';

/**
 * A card's row names the owner `advuser`, but the view check reads
 * `user`. Passing the row as-is hid unpublished experiments from their own
 * (non-admin) authors in My Experiments.
 */
final class BuildAdvFlagOwnerTest extends TestCase
{
	public function testOwnerCanSeeAnUnpublishedExperimentOnlyWhenUserIsSet(): void
	{
		$row = array('advuser' => 'author', 'avail' => 'none', 'review_hold' => 0);
		$this->assertFalse(choosology_adventure_can_view($row, 'author'));
		$this->assertTrue(choosology_adventure_can_view(array_merge($row, array('user' => $row['advuser'])), 'author'));
	}

	public function testBuildAdvFlagPassesTheOwnerAsUser(): void
	{
		$src = file_get_contents(CHOOSOLOGY_ROOT . '/buildadvflag.php');
		$this->assertIsString($src);
		$this->assertStringContainsString("array('user' => (string) (\$r['advuser'] ?? ''))", $src);
	}

	/** Cards come in lists, so what they show is fetched for the whole list (lib/story-cards.php). */
	public function testACardRunsNoQueries(): void
	{
		$src = (string) file_get_contents(CHOOSOLOGY_ROOT . '/buildadvflag.php');
		$this->assertDoesNotMatchRegularExpression('/mysqli_|runquery|choosology_db_|global \$db|\bSELECT\b/', $src);
	}
}
