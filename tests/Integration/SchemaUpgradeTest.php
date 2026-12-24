<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/schema-upgrade.php';

/** The one step that brings a database up to date (lib/schema-upgrade.php). */
final class SchemaUpgradeTest extends TestCase
{
	private mysqli $db;

	protected function setUp(): void
	{
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
	}

	protected function tearDown(): void
	{
		ChoosologyTestDb::resetFixtures();
		choosology_db_exec($this->db, "DELETE FROM site_state WHERE name = 'schema_failed'");
		choosology_schema_upgrade($this->db, choosology_schema_fingerprint(), true);
	}

	private function alters(): int
	{
		$n = 0;
		$r = mysqli_query($this->db, "SHOW SESSION STATUS WHERE Variable_name IN ('Com_alter_table', 'Com_create_table', 'Com_insert', 'Com_update')");
		while ($row = mysqli_fetch_row($r)) {
			$n += (int) $row[1];
		}
		return $n;
	}

	/** @return array<string,int> index => 1 when it allows duplicates */
	private function indexes(string $table): array
	{
		$out = array();
		$r = mysqli_query($this->db, "SHOW INDEX FROM `$table`");
		while ($row = mysqli_fetch_assoc($r)) {
			$out[(string) $row['Key_name']] = (int) $row['Non_unique'];
		}
		return $out;
	}

	public function testWhatIsMissingComesBackAndThenNothingIsTouched(): void
	{
		mysqli_query($this->db, 'ALTER TABLE advs DROP COLUMN shelf_color, DROP COLUMN choice_blind, DROP INDEX idx_advs_featured');
		mysqli_query($this->db, 'DROP TABLE guide_seen');
		choosology_schema_remember($this->db, 'schema', 'an older version');
		choosology_schema_check($this->db);
		$advs = choosology_db_columns($this->db, 'advs');
		$this->assertArrayHasKey('shelf_color', $advs);
		$this->assertArrayHasKey('choice_blind', $advs);
		$this->assertArrayHasKey('idx_advs_featured', $this->indexes('advs'));
		$this->assertNotNull(choosology_db_columns($this->db, 'guide_seen'));

		$before = $this->alters();
		choosology_schema_check($this->db);
		$this->assertSame($before, $this->alters());
		$this->assertSame(array(), choosology_schema_upgrade($this->db, choosology_schema_fingerprint(), true)['log'], 'nothing left to do, even when it looks again');
	}

	public function testLastLoginChangesOnlyAtSignIn(): void
	{
		choosology_db_exec($this->db, 'UPDATE users SET lastlogin = NOW()');
		mysqli_query($this->db, "ALTER TABLE users MODIFY lastlogin TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
		choosology_schema_upgrade($this->db, 'x', true);
		choosology_db_exec($this->db, "UPDATE users SET lastlogin = '2020-05-05 05:05:05' WHERE name = 'testuser'");
		choosology_db_exec($this->db, "UPDATE users SET bulletin_last_sent = NOW() WHERE name = 'testuser'");
		$this->assertSame('2020-05-05 05:05:05', choosology_db_value($this->db, "SELECT lastlogin FROM users WHERE name = 'testuser'"));
	}

	public function testTwoAccountsWithOneNameAreReportedNotLost(): void
	{
		mysqli_query($this->db, 'ALTER TABLE users DROP INDEX users_name');
		choosology_db_exec($this->db, "INSERT INTO users (name, pass, email, authent, joined) VALUES ('TestUser', 'x', 'other@example.com', '', NOW())");
		$r = choosology_schema_upgrade($this->db, 'x', true);
		$this->assertTrue($r['ok'], $r['error']);
		$this->assertStringContainsString('WARNING users: index users_name is not unique', implode("\n", $r['log']));
		$this->assertSame(1, $this->indexes('users')['users_name']);
		$this->assertSame(3, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM users'));
		choosology_db_exec($this->db, "DELETE FROM users WHERE name = 'TestUser'");
		mysqli_query($this->db, 'ALTER TABLE users DROP INDEX users_name');
		choosology_schema_upgrade($this->db, 'x', true);
		$this->assertSame(0, $this->indexes('users')['users_name']);
	}

	/** Leftovers of accounts removed by earlier versions go; nobody else's writing does. */
	public function testLeftoversOfRemovedAccountsAreErasedOnce(): void
	{
		$add = function (string $user, string $pass, string $title, string $avail): int {
			choosology_db_exec($this->db, "INSERT IGNORE INTO users (name, pass, email, authent, joined) VALUES (?, ?, '', '', NOW())", array($user, $pass));
			choosology_db_exec($this->db, "INSERT INTO clipboard_pad (uname, body, updated_at) VALUES (?, 'words', NOW()) ON DUPLICATE KEY UPDATE body = 'words'", array($user));
			choosology_db_exec($this->db, "INSERT INTO clipboard_todos (uname, body, created_at) VALUES (?, 'words', NOW())", array($user));
			if ($title === '') {
				return 0;
			}
			choosology_db_exec($this->db, "INSERT INTO advs (user, created, edited, title, tags, avail, totalwordcount) VALUES (?, NOW(), NOW(), ?, 'words', ?, 0)", array($user, $title, $avail));
			$id = choosology_db_insert_id();
			foreach (array((string) $id, ":$id:") as $story) {
				choosology_db_exec($this->db, "INSERT INTO advscreens (user, name, text, choice1, advused) VALUES (?, 'x', 'words', 'words|Q-D-|1', ?)", array($user, $story));
			}
			return $id;
		};
		$add('gone-first', bin2hex(random_bytes(16)), '[deleted]', 'removed');
		$add('gone-later', '!removed-' . bin2hex(random_bytes(16)), '', '');
		/* A real member with no email, a story someone titled "[deleted]", and one hidden long ago under another meaning. */
		$add('testuser', '', '[deleted]', 'none');
		$add('old-member', bin2hex(random_bytes(16)), 'An old story', 'removed');

		$r = choosology_schema_upgrade($this->db, 'x', true);
		$this->assertTrue($r['ok'], $r['error']);
		$this->assertStringContainsString('leftover writing erased', implode("\n", $r['log']));
		$left = array();
		foreach (array('gone-first', 'gone-later', 'testuser', 'old-member') as $who) {
			$left[$who] = (int) choosology_db_value($this->db, "SELECT (SELECT COUNT(*) FROM clipboard_pad WHERE uname = ?) + (SELECT COUNT(*) FROM clipboard_todos WHERE uname = ?)
				+ (SELECT COUNT(*) FROM advs WHERE user = ? AND tags = 'words') + (SELECT COUNT(*) FROM advscreens WHERE user = ? AND (text <> '' OR choice1 <> ''))", array($who, $who, $who, $who));
		}
		$this->assertSame(array('gone-first' => 0, 'gone-later' => 0, 'testuser' => 5, 'old-member' => 5), $left);
		$this->assertSame(1, (int) choosology_db_value($this->db, "SELECT COUNT(*) FROM advs WHERE user = 'gone-first'"), 'the empty row stays');
		$this->assertSame(array(), choosology_schema_upgrade($this->db, 'x', true)['log'], 'nothing left the second time');
	}

	public function testAFailedUpgradeIsNotRetriedOnEveryRequest(): void
	{
		$want = choosology_schema_fingerprint();
		choosology_schema_remember($this->db, 'schema', 'older');
		choosology_schema_remember($this->db, 'schema_failed', $want . '|' . time() . '|disk full');
		$r = choosology_schema_upgrade($this->db, $want);
		$this->assertSame(array(false, false, 'disk full'), array($r['ok'], $r['ran'], $r['error']));
		choosology_schema_remember($this->db, 'schema_failed', $want . '|' . (time() - CHOOSOLOGY_SCHEMA_RETRY - 1) . '|disk full');
		$this->assertTrue(choosology_schema_upgrade($this->db, $want)['ran']);
		$this->assertSame($want, choosology_schema_state($this->db, 'schema'));
	}

	public function testDefinitionLines(): void
	{
		$this->assertSame(array(
			'columns' => array('by' => "`by` varchar(9) NOT NULL DEFAULT 'a, b'"),
			'keys' => array('PRIMARY' => 'PRIMARY KEY (by)', 'k' => 'UNIQUE KEY k (by, x)'),
		), choosology_schema_lines("\n\t\tby varchar(9) NOT NULL DEFAULT 'a, b'\r\n\tPRIMARY KEY (by)\n\tUNIQUE KEY k (by, x)"));
	}
}
