<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PicListHelpersTest extends TestCase
{
	public function testTagsFromCat(): void
	{
		$this->assertSame(array('lab', 'icon'), choosology_listuserpics_tags_from_cat('lab, icon'));
		$this->assertSame(array('solo'), choosology_listuserpics_tags_from_cat('solo'));
		$this->assertSame(array(), choosology_listuserpics_tags_from_cat(''));
	}

	public function testRowMatchesQAndTag(): void
	{
		$pic = array('imagename' => 'Beaker', 'filename' => 'beaker.png', 'cat' => 'lab,glass');
		$this->assertTrue(choosology_listuserpics_row_matches_q($pic, 'beak'));
		$this->assertFalse(choosology_listuserpics_row_matches_q($pic, 'zzz'));
		$this->assertTrue(choosology_listuserpics_row_matches_tag($pic, 'lab'));
		$this->assertFalse(choosology_listuserpics_row_matches_tag($pic, 'missing'));
	}

	public function testCatalogResolveStaysInsideAllowedDirs(): void
	{
		$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'choosology-pic-test-' . getmypid();
		$pics = $root . DIRECTORY_SEPARATOR . 'pics';
		$about = $root . DIRECTORY_SEPARATOR . 'about';
		mkdir($pics . DIRECTORY_SEPARATOR . 'tz', 0775, true);
		mkdir($about, 0775, true);
		file_put_contents($pics . DIRECTORY_SEPARATOR . 'tz' . DIRECTORY_SEPARATOR . 'lantern.jpg', 'jpeg');
		file_put_contents($about . DIRECTORY_SEPARATOR . 'story-bg.jpg', 'jpeg');
		$hit = choosology_catalog_resolve_file('catalog:pics/tz/lantern.jpg', $pics, $about);
		$story = choosology_catalog_resolve_file('catalog:about/story-bg.jpg', $pics, $about);
		$this->assertNotNull($hit);
		$this->assertNotNull($story);
		$this->assertNull(choosology_catalog_resolve_file('catalog:pics/../../secret.jpg', $pics, $about));
		$this->assertNull(choosology_catalog_resolve_file('catalog:elsewhere/a.jpg', $pics, $about));
		@unlink($pics . DIRECTORY_SEPARATOR . 'tz' . DIRECTORY_SEPARATOR . 'lantern.jpg');
		@unlink($about . DIRECTORY_SEPARATOR . 'story-bg.jpg');
		@rmdir($pics . DIRECTORY_SEPARATOR . 'tz');
		@rmdir($pics);
		@rmdir($about);
		@rmdir($root);
	}

	public function testAccountPicTags(): void
	{
		$this->assertSame(array('a', 'b'), choosology_account_pic_tags('a, b'));
	}

	/** The shared list once offered every member's own pictures to everyone. */
	public function testOnlyTheUniversalFolderIsShared(): void
	{
		foreach (array('universal/moon.jpg' => true, 'universal/old/moon.jpg' => true, 'jn/mara/moon.jpg' => false,
			'universal/thumbs/moon.jpg' => false, 'universal/visitors/moon.jpg' => false, 'office/moon.png' => false) as $file => $shared) {
			$this->assertSame($shared, choosology_pic_path_is_shared($file), $file);
		}
	}

	public function testFindsOurPicturesInAuthorText(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/visitor-pictures.php';
		$html = '<img src="ajax/pic.php?id=5" alt=""><img src="/ajax/pic.php?thumb=1&amp;id=7"><img src="ajax/pic.php?id=5"><img src="https://example.com/a.png?id=9">';
		$this->assertSame(array(5, 7), choosology_picture_ids_in($html));
	}
}
