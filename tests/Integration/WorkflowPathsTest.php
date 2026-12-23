<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Multi-step Classic/Lite workflow integration tests with experiential metrics.
 *
 * Runs against a copy of the site on the test database, with its own small story.
 * Metrics (clicks / elapsed_ms / steps) are attached to each result and printed on failure.
 */
final class WorkflowPathsTest extends TestCase
{
	private string $base;
	private mysqli $db;
	/** @var array{id:int,begin:int,middle:int,ending:int,title:string}|null */
	private ?array $fixture = null;

	protected function setUp(): void
	{
		$this->base = ChoosologyTestServer::base();
		$this->db = ChoosologyTestDb::mysqli();
		ChoosologyTestDb::resetFixtures();
		$this->seedStory();
		$this->fixture = ChoosologyWorkflows::resolvePlayFixture($this->db);
		$this->assertNotNull($this->fixture);
		$this->ensureWorkflowUser($this->db, 'labtester', 'labpass');
	}

	public function testLiteLoginBrowsePlayEnding(): void
	{
		$result = ChoosologyWorkflows::run('lite_login_browse_play_ending', array(
			'base' => $this->base,
			'fixture' => $this->fixture,
		));
		$this->assertWorkflowOk($result);
		$this->assertSame('lite', $result['mode']);
		$this->assertGreaterThanOrEqual(5, (int) $result['clicks']);
	}

	public function testClassicLoginPlayEnding(): void
	{
		$result = ChoosologyWorkflows::run('classic_login_play_ending', array(
			'base' => $this->base,
			'fixture' => $this->fixture,
		));
		$this->assertWorkflowOk($result);
		$this->assertSame('classic', $result['mode']);
		$this->assertGreaterThanOrEqual(5, (int) $result['clicks']);
	}

	public function testLiteLoginLedger(): void
	{
		$result = ChoosologyWorkflows::run('lite_login_ledger', array('base' => $this->base));
		$this->assertWorkflowOk($result);
		$this->assertTrue($result['assertions']['glyph_img']);
	}

	public function testClassicLoginLedger(): void
	{
		$result = ChoosologyWorkflows::run('classic_login_ledger', array('base' => $this->base));
		$this->assertWorkflowOk($result);
		$this->assertTrue($result['assertions']['glyph_img']);
	}

	public function testModeSwitchRoundtrip(): void
	{
		$result = ChoosologyWorkflows::run('mode_switch_roundtrip', array('base' => $this->base));
		$this->assertWorkflowOk($result);
		$this->assertSame('both', $result['mode']);
	}

	public function testLiteStructureInspect(): void
	{
		$result = ChoosologyWorkflows::run('lite_structure_inspect', array(
			'base' => $this->base,
			'fixture' => $this->fixture,
		));
		$this->assertWorkflowOk($result);
	}

	public function testPlayWorkflowsExposeComparableMetrics(): void
	{
		$lite = ChoosologyWorkflows::run('lite_login_browse_play_ending', array(
			'base' => $this->base,
			'fixture' => $this->fixture,
		));
		$classic = ChoosologyWorkflows::run('classic_login_play_ending', array(
			'base' => $this->base,
			'fixture' => $this->fixture,
		));
		$this->assertWorkflowOk($lite);
		$this->assertWorkflowOk($classic);
		$this->assertArrayHasKey('elapsed_ms', $lite);
		$this->assertArrayHasKey('elapsed_ms', $classic);
		$this->assertNotEmpty($lite['steps']);
		$this->assertNotEmpty($classic['steps']);
		// Experiential comparison snapshot (not pass/fail on which is faster).
		$comparison = array(
			'lite_clicks' => $lite['clicks'],
			'classic_clicks' => $classic['clicks'],
			'lite_elapsed_ms' => $lite['elapsed_ms'],
			'classic_elapsed_ms' => $classic['elapsed_ms'],
		);
		$this->assertGreaterThan(0, $comparison['lite_clicks']);
		$this->assertGreaterThan(0, $comparison['classic_clicks']);
	}

	/**
	 * @param array<string,mixed> $result
	 */
	private function assertWorkflowOk(array $result): void
	{
		if (empty($result['ok'])) {
			$msg = 'Workflow failed: ' . ($result['workflow'] ?? '?')
				. ' error=' . ($result['error'] ?? 'n/a')
				. ' assertions=' . json_encode($result['assertions'] ?? array())
				. ' metrics=' . json_encode(array(
					'clicks' => $result['clicks'] ?? null,
					'elapsed_ms' => $result['elapsed_ms'] ?? null,
					'steps' => $result['steps'] ?? array(),
				));
			$this->fail($msg);
		}
		$this->assertTrue(true);
	}

	/** A public story of three screens in a row, with a side exit from the first. */
	private function seedStory(): void
	{
		choosology_db_exec($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount, review_status) VALUES ('testuser', NOW(), 'Midnight Beaker', '0', NOW(), 'public', '', 0, 'cleared')");
		$adv = choosology_db_insert_id();
		$ids = array();
		foreach (array('Start', 'Middle', 'Ending') as $name) {
			choosology_db_exec($this->db, 'INSERT INTO advscreens (user, name, text, advused) VALUES (?, ?, ?, ?)', array('testuser', $name, "<p>$name of the story.</p>", (string) $adv));
			$ids[] = choosology_db_insert_id();
		}
		choosology_db_exec($this->db, 'UPDATE advscreens SET choice1 = ?, choice2 = ? WHERE id = ?', array("Go on|Q-D-|$ids[1]", "Leave|Q-D-|$ids[2]", $ids[0]));
		choosology_db_exec($this->db, 'UPDATE advscreens SET choice1 = ? WHERE id = ?', array("Finish|Q-D-|$ids[2]", $ids[1]));
		choosology_db_exec($this->db, 'UPDATE advs SET `begin` = ? WHERE id = ?', array($ids[0], $adv));
	}

	protected function tearDown(): void
	{
		if (isset($this->db)) {
			ChoosologyTestDb::resetFixtures();
		}
	}

	private function ensureWorkflowUser(mysqli $db, string $name, string $pass): void
	{
		$hash = choosology_legacy_password_hash($pass);
		$esc = mysqli_real_escape_string($db, $name);
		$escHash = mysqli_real_escape_string($db, $hash);
		$r = mysqli_query($db, "SELECT id FROM users WHERE name='$esc' LIMIT 1");
		if ($r && mysqli_num_rows($r) > 0) {
			mysqli_query($db, "UPDATE users SET pass='$escHash' WHERE name='$esc' LIMIT 1");
			return;
		}
		mysqli_query(
			$db,
			"INSERT INTO users (name, pass, email, authent, usertype, joined, view_restricted, fbshow)
			 VALUES ('$esc', '$escHash', '{$esc}@example.com', '', 0, NOW(), 0, 1)"
		);
	}
}
