<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class GuideIntegrationTest extends TestCase
{
	protected function setUp(): void
	{
		if (!ChoosologyTestDb::available()) {
			$this->markTestSkipped('choosology_test DB unavailable');
		}
		$db = ChoosologyTestDb::mysqli();
		ChoosologyTestDb::resetFixtures();
		$_SESSION['user'] = 'testuser';
		unset($_COOKIE[CHOOSOLOGY_GUIDE_COOKIE]);
	}

	public function testFirstGraphEditorOfferThenRepeatIsSilent(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$offer = choosology_guide_signal($db, 'graph_editor', 'classic');
		$this->assertIsArray($offer);
		$this->assertSame('lab_guide', $offer['mascot']['key']);
		$this->assertStringContainsString('graph editor', $offer['beat']['text']);
		$this->assertSame('#c4a35a', $offer['mascot']['theme']['accent']);
		$this->assertNotSame('', $offer['mascot']['portrait_url']);

		$advanced = choosology_guide_respond($db, 'first_graph_editor', 'accept');
		$this->assertTrue($advanced['ok']);
		$this->assertIsArray($advanced['offer']);
		$this->assertStringContainsString('Each box is a screen', $advanced['offer']['beat']['text']);

		$this->assertSame('grow', choosology_guide_respond($db, 'first_graph_editor', 'next')['offer']['beat']['id']);
		$this->assertSame('settings', choosology_guide_respond($db, 'first_graph_editor', 'next')['offer']['beat']['id']);
		$done = choosology_guide_respond($db, 'first_graph_editor', 'done');
		$this->assertTrue($done['ok']);
		$this->assertNull($done['offer']);

		$this->assertNull(choosology_guide_signal($db, 'graph_editor', 'classic'));
	}

	public function testSnoozeHidesUntilItExpires(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertIsArray(choosology_guide_signal($db, 'graph_editor', 'classic'));
		$snoozed = choosology_guide_respond($db, 'first_graph_editor', 'later');
		$this->assertTrue($snoozed['ok']);
		$this->assertNull($snoozed['offer']);
		$this->assertNull(choosology_guide_signal($db, 'graph_editor', 'classic'));

		$subject = mysqli_real_escape_string($db, choosology_guide_subject_key());
		mysqli_query(
			$db,
			"UPDATE guide_progress SET snooze_until = '2000-01-01 00:00:00' WHERE subject_key = '$subject'"
		);
		$again = choosology_guide_signal($db, 'graph_editor', 'classic');
		$this->assertIsArray($again);
		$this->assertStringContainsString('graph editor', $again['beat']['text']);
	}

	public function testOtherFeaturesDoNotBurnFirstSeenOrShowTheGraphTour(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertNull(choosology_guide_signal($db, 'ledger', 'classic'));
		$this->assertNull(choosology_guide_signal($db, 'clipboard', 'classic'));
		$this->assertNull(choosology_guide_signal($db, 'view', 'lite'));
		$this->assertNull(choosology_guide_signal($db, 'graph_editor', 'lite'));

		$subject = mysqli_real_escape_string($db, choosology_guide_subject_key());
		$r = mysqli_query($db, "SELECT COUNT(*) AS n FROM guide_seen WHERE subject_key = '$subject'");
		$row = $r ? mysqli_fetch_assoc($r) : null;
		$this->assertSame('0', (string) ($row['n'] ?? '0'));

		$this->assertIsArray(choosology_guide_signal($db, 'graph_editor', 'classic'));
	}

	public function testOptOutSuppressesTheOffer(): void
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_guide_set_enabled($db, false);
		$this->assertNull(choosology_guide_signal($db, 'graph_editor', 'classic'));
		$subject = mysqli_real_escape_string($db, choosology_guide_subject_key());
		$r = mysqli_query($db, "SELECT COUNT(*) AS n FROM guide_seen WHERE subject_key = '$subject'");
		$row = $r ? mysqli_fetch_assoc($r) : null;
		$this->assertSame('0', (string) ($row['n'] ?? '0'));

		choosology_guide_set_enabled($db, true);
		$this->assertIsArray(choosology_guide_signal($db, 'graph_editor', 'classic'));
	}

	public function testDismissedChoiceCannotBeReplayed(): void
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_guide_signal($db, 'graph_editor', 'classic');
		$dismissed = choosology_guide_respond($db, 'first_graph_editor', 'decline');
		$this->assertTrue($dismissed['ok']);
		$this->assertNull($dismissed['offer']);
		$again = choosology_guide_respond($db, 'first_graph_editor', 'accept');
		$this->assertTrue($again['ok']);
		$this->assertNull($again['offer']);
		$this->assertNull(choosology_guide_signal($db, 'graph_editor', 'classic'));
	}

	public function testTheUpgradeRewordsStoredLinesButKeepsAnAdminsOwn(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$kept = (string) choosology_db_value($db, "SELECT beats_json FROM guide_interactions WHERE interaction_key = 'first_login_tour'");
		try {
			$lines = choosology_guide_reworded_lines();
			$old = (string) array_key_first($lines);
			$beats = json_decode($kept, true);
			$beats[0]['body'] = $old;
			$beats[1]['body'] = 'Our own words for News.';
			choosology_db_exec($db, "UPDATE guide_interactions SET beats_json = ? WHERE interaction_key = 'first_login_tour'", array(json_encode($beats)));
			$this->assertSame(1, choosology_guide_refresh_lines($db));
			$after = json_decode((string) choosology_db_value($db, "SELECT beats_json FROM guide_interactions WHERE interaction_key = 'first_login_tour'"), true);
			$this->assertSame($lines[$old], $after[0]['body']);
			$this->assertSame('Our own words for News.', $after[1]['body']);
			$this->assertSame(0, choosology_guide_refresh_lines($db));
		} finally {
			choosology_db_exec($db, "UPDATE guide_interactions SET beats_json = ? WHERE interaction_key = 'first_login_tour'", array($kept));
		}
	}

	public function testAnUneditedTourGetsItsNewStepsAndAnEditedOneKeepsItsOwn(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$get = static fn(): string => (string) choosology_db_value($db, "SELECT beats_json FROM guide_interactions WHERE interaction_key = 'first_graph_editor'");
		$set = static fn(string $json) => choosology_db_exec($db, "UPDATE guide_interactions SET beats_json = ? WHERE interaction_key = 'first_graph_editor'", array($json));
		$kept = $get();
		try {
			$before = choosology_guide_former_beats()['first_graph_editor'];
			$set(json_encode($before));
			$this->assertSame(1, choosology_guide_refresh_lines($db));
			$this->assertSame(array('offer', 'explain', 'grow', 'settings'), array_column(json_decode($get(), true), 'id'));
			$before[1]['body'] = 'Our own words.';
			$set(json_encode($before));
			$this->assertSame(0, choosology_guide_refresh_lines($db));
		} finally {
			$set($kept);
		}
	}

	public function testVisitorsGetTheTryWritingTourAndTipsOnlyIfTheyWantThem(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertNull(choosology_guide_signal($db, 'try_writing', 'classic'), 'members have the editor\'s own tour');
		$_SESSION['user'] = '';
		$offer = choosology_guide_signal($db, 'try_writing', 'classic');
		$this->assertIsArray($offer);
		$this->assertStringContainsString('the editor', $offer['beat']['text']);
		$step = choosology_guide_respond($db, 'first_try_writing', 'accept')['offer'];
		$this->assertSame('start_card', $step['beat']['highlight']);
		$tip = choosology_guide_signal($db, 'screen_editor', 'classic');
		$this->assertIsArray($tip);
		$this->assertStringContainsString('A screen with no choices is an ending', $tip['beat']['text']);
		$this->assertSame('explain', choosology_guide_signal($db, 'try_writing', 'classic')['beat']['id'], 'the tour goes on where it was');

		choosology_db_exec($db, 'DELETE FROM guide_seen');
		choosology_db_exec($db, 'DELETE FROM guide_progress');
		choosology_guide_signal($db, 'try_writing', 'classic');
		choosology_guide_respond($db, 'first_try_writing', 'decline');
		$this->assertNull(choosology_guide_signal($db, 'screen_editor', 'classic'), 'turned down: no tips either');
	}

	/** @return array{status:string,beat_id:string}|null how the editor's own tour stands for a new member */
	private function editorTourAfterSignup(?string $status, string $beat): ?array
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_db_exec($db, 'DELETE FROM guide_seen');
		choosology_db_exec($db, 'DELETE FROM guide_progress');
		if ($status !== null) {
			choosology_guide_mark_seen($db, 's:abc', 'try_writing', 'classic');
			choosology_guide_mark_seen($db, 's:abc', 'screen_editor', 'classic');
			choosology_guide_save_progress($db, 's:abc', 'first_try_writing', $status, $beat, null);
		}
		choosology_guide_carry_over($db, 's:abc', 'testuser');
		$this->assertSame(0, (int) choosology_db_value($db, "SELECT COUNT(*) FROM guide_progress WHERE subject_key = 's:abc'"));
		return choosology_guide_load_progress($db, 'u:testuser')['first_graph_editor'] ?? null;
	}

	public function testWhatAVisitorWasToldGoesWithTheirNewAccount(): void
	{
		$db = ChoosologyTestDb::mysqli();
		foreach (array('offered' => 'offer', 'completed' => 'keep', 'dismissed' => 'offer') as $status => $beat) {
			$this->assertNotNull($this->editorTourAfterSignup($status, $beat));
			$this->assertNull(choosology_guide_signal($db, 'graph_editor', 'classic'), $status . ': not offered again');
		}
		$this->editorTourAfterSignup('in_progress', 'keep');
		$this->assertSame('settings', choosology_guide_signal($db, 'graph_editor', 'classic')['beat']['id'], 'only the step a visitor has no use for');
		$this->editorTourAfterSignup('in_progress', 'explain');
		$this->assertSame('explain', choosology_guide_signal($db, 'graph_editor', 'classic')['beat']['id']);
		$this->assertTrue(choosology_guide_has_seen($db, 'u:testuser', 'screen_editor', 'classic'));
		$this->assertNull($this->editorTourAfterSignup(null, ''));
		$this->assertSame('offer', choosology_guide_signal($db, 'graph_editor', 'classic')['beat']['id'], 'never tried writing: the whole tour');
	}

	public function testTheDollAMemberEquipsIsWhoGuidesThem(): void
	{
		$db = ChoosologyTestDb::mysqli();
		$this->assertSame('', choosology_guide_member_mascot($db, 'testuser'));
		$this->assertSame('lab_guide', choosology_guide_signal($db, 'graph_editor', 'classic')['mascot']['key']);
		choosology_db_exec($db, "REPLACE INTO office_loadout (uname, slot, item_key) VALUES ('testuser', 'mascot', 'mascot__specimen_scout')");
		$offer = choosology_guide_signal($db, 'graph_editor', 'classic');
		$this->assertSame('specimen_scout', $offer['mascot']['key']);
		$this->assertStringContainsString('images/mascots/specimen_scout/', $offer['mascot']['portrait_url']);
		$this->assertSame('specimen_scout', choosology_guide_respond($db, 'first_graph_editor', 'accept')['offer']['mascot']['key'], 'and stays so');
		choosology_db_exec($db, "UPDATE office_loadout SET item_key = 'mascot__long_gone' WHERE uname = 'testuser' AND slot = 'mascot'");
		$this->assertSame('lab_guide', choosology_guide_signal($db, 'graph_editor', 'classic')['mascot']['key'], 'a pack that has gone: the default');
		choosology_db_exec($db, "DELETE FROM office_loadout WHERE uname = 'testuser' AND slot = 'mascot'");
	}

	public function testAFirstExperimentIsSpokenOfAsItGrows(): void
	{
		$db = ChoosologyTestDb::mysqli();
		choosology_db_exec($db, "INSERT INTO users (name, pass, email, joined, hint, newsletter, lastlogin, usertype, view_restricted, pic, fbshow, authent) VALUES ('firsttimer', 'x', 'f@example.com', NOW(), '', 0, NOW(), 0, 0, 0, 0, '')");
		$screen = static function (int $adv, string $text, string $choice = '') use ($db): int {
			choosology_db_exec($db, "INSERT INTO advscreens (user, name, text, advused, choice1, created) VALUES ('firsttimer', 's', ?, ?, ?, NOW())", array($text, (string) $adv, $choice));
			return (int) mysqli_insert_id($db);
		};
		choosology_db_exec($db, "INSERT INTO advs (user, title, avail, created, edited, totalwordcount) VALUES ('firsttimer', 'Mine', 'none', NOW(), NOW(), 0)");
		$adv = (int) mysqli_insert_id($db);
		$start = $screen($adv, '');
		choosology_db_exec($db, 'UPDATE advs SET begin = ? WHERE id = ?', array($start, $adv));
		$at = static fn(): string => choosology_guide_story_feature($db, 'firsttimer', $adv);
		try {
			$this->assertSame('', $at(), 'nothing written');
			choosology_db_exec($db, "UPDATE advscreens SET text = '<p>A dark room.</p>' WHERE id = ?", array($start));
			$this->assertSame('story_first_screen', $at());
			$end = $screen($adv, '');
			choosology_db_exec($db, 'UPDATE advscreens SET choice1 = ? WHERE id = ?', array('Go on|Q-D-|' . $end, $start));
			$this->assertSame('', $at(), 'the next screen is empty');
			choosology_db_exec($db, "UPDATE advscreens SET text = '<p>Daylight.</p>' WHERE id = ?", array($end));
			$this->assertSame('story_ready', $at());
			$this->assertSame('', choosology_guide_story_feature($db, 'testuser', $adv), 'not theirs');
			$_SESSION['user'] = 'firsttimer';
			$this->assertStringContainsString('make sure to Preview', choosology_guide_signal($db, 'story_ready', 'lite')['beat']['text']);
			choosology_db_exec($db, "UPDATE advs SET avail = 'all', published = NOW() WHERE id = ?", array($adv));
			$this->assertSame('', $at(), 'published');
		} finally {
			choosology_db_exec($db, "DELETE FROM advscreens WHERE user = 'firsttimer'");
			choosology_db_exec($db, "DELETE FROM advs WHERE user = 'firsttimer'");
			choosology_db_exec($db, "DELETE FROM users WHERE name = 'firsttimer'");
		}
	}
}
