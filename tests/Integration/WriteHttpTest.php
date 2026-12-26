<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Writing in Lite through the site itself: members' experiments and a visitor's draft. */
final class WriteHttpTest extends TestCase
{
	/** @var array<string,array<string,string>> */
	private array $cookies = array();
	private mysqli $db;

	protected function setUp(): void
	{
		ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		choosology_db_exec($this->db, 'DELETE FROM signin_failures');
		$this->post('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass'));
	}

	protected function tearDown(): void
	{
		ChoosologyTestDb::resetFixtures();
	}

	/** @return array{int,string,string} status, body, where it leads */
	private function send(string $path, ?array $fields, string $who): array
	{
		$headers = array('Content-Type: application/x-www-form-urlencoded');
		if (!empty($this->cookies[$who])) {
			$headers[] = 'Cookie: ' . implode('; ', array_map(static fn($k, $v) => "$k=$v", array_keys($this->cookies[$who]), $this->cookies[$who]));
		}
		$body = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, stream_context_create(array('http' => array(
			'method' => $fields === null ? 'GET' : 'POST', 'header' => $headers, 'content' => http_build_query($fields ?? array()),
			'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
		))));
		$to = '';
		foreach ($http_response_header as $h) {
			if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $h, $m)) {
				$this->cookies[$who][$m[1]] = $m[2];
			} elseif (preg_match('/^Location: (.*)$/i', $h, $m)) {
				$to = trim($m[1]);
			}
		}
		preg_match('/ (\d{3})/', $http_response_header[0], $m);
		return array((int) $m[1], $body, $to);
	}

	private function get(string $path, string $who = 'testuser'): string
	{
		return $this->send($path, null, $who)[1];
	}

	/** Posts with the token (and, on a screen, the version) the page itself would send. */
	private function post(string $path, array $fields, string $who = 'testuser'): array
	{
		$page = $this->get($path, $who);
		foreach (array('token', 'seen') as $f) {
			if (!isset($fields[$f]) && preg_match('/name="' . $f . '" value="([^"]+)"/', $page, $m)) {
				$fields[$f] = $m[1];
			}
		}
		return $this->send($path, $fields, $who);
	}

	private function screen(int $id): array
	{
		return (array) choosology_db_one($this->db, 'SELECT * FROM advscreens WHERE id = ?', array($id));
	}

	/** @return array{int,int} */
	private function story(string $title = 'Tide', string $structure = ''): array
	{
		[$code] = $this->post('/lite/write.php', array('title' => $title, 'structure' => $structure));
		$this->assertSame(303, $code);
		$adv = choosology_db_one($this->db, 'SELECT id, `begin` FROM advs WHERE title = ? ORDER BY id DESC LIMIT 1', array($title));
		return array((int) $adv['id'], (int) $adv['begin']);
	}

	public function testWritingAScreenAndWhatFollowsIt(): void
	{
		[$adv, $start] = $this->story();
		$at = "/lite/screen.php?id=$adv&screen=$start";
		[$code, , $to] = $this->post($at, array('name' => 'The "boat"', 'text' => '<p>Wet <b>oars</b>.<script>x()</script></p>', 'op' => 'save'));
		$this->assertSame(303, $code);
		$this->assertStringEndsWith('&saved=1', $to);
		$this->assertSame(array('The "boat"', '<p>Wet <b>oars</b>.</p>'), array($this->screen($start)['name'], $this->screen($start)['text']));

		/* A new name alone leaves the text exactly as it was stored. */
		choosology_db_exec($this->db, 'UPDATE advscreens SET text = ? WHERE id = ?', array('&lt;p&gt;Old  way&lt;/p&gt;', $start));
		$this->post($at, array('name' => 'Boat', 'op' => 'save'));
		$this->assertSame(array('Boat', '&lt;p&gt;Old  way&lt;/p&gt;'), array($this->screen($start)['name'], $this->screen($start)['text']));

		$this->post("$at&choice=new", array('words' => 'Row <fast> & far', 'to' => 'new', 'newname' => 'Harbour', 'op' => 'put'));
		[$label, $harbour] = explode('|Q-D-|', $this->screen($start)['choice1']);
		$this->assertSame('Row &#60;fast&#62; &amp; far', $label);
		$this->assertSame('Harbour', $this->screen((int) $harbour)['name']);
		$list = $this->get("/lite/write.php?id=$adv");
		$this->assertStringContainsString('“Harbour” is still empty', $list);
	}

	public function testChangingAChoiceKeepsItsFormattingAndItsPlace(): void
	{
		[$adv, $start] = $this->story('Tide', 'quick');
		$was = $this->screen($start);
		$first = (int) explode('|Q-D-|', $was['choice1'])[1];
		$second = (int) explode('|Q-D-|', $was['choice2'])[1];
		choosology_db_exec($this->db, 'UPDATE advscreens SET choice2 = ? WHERE id = ?', array('<i>Lean</i> in|Q-D-|' . $second, $start));
		$at = "/lite/screen.php?id=$adv&screen=$start&choice=2";
		$this->post($at, array('words' => 'Lean in', 'to' => 'old', 'target' => $first, 'op' => 'put'));
		$this->assertSame('<i>Lean</i> in|Q-D-|' . $first, $this->screen($start)['choice2'], 'same words: the italics stay');

		/* A new screen for the second choice, with a gap before it. */
		choosology_db_exec($this->db, "UPDATE advscreens SET choice1 = '' WHERE id = ?", array($start));
		$this->post($at, array('words' => 'Lean out', 'to' => 'new', 'newname' => '', 'op' => 'put'));
		$now = $this->screen($start);
		$this->assertSame('', $now['choice1']);
		$this->assertStringStartsWith('Lean out|Q-D-|', $now['choice2']);

		choosology_db_exec($this->db, 'UPDATE advscreens SET choice1 = ? WHERE id = ?', array('One|Q-D-|' . $first, $start));
		$this->post($at, array('op' => 'up'));
		$this->assertStringStartsWith('Lean out', $this->screen($start)['choice1']);
		$this->assertSame('One|Q-D-|' . $first, $this->screen($start)['choice2']);
		$this->post($at, array('op' => 'drop'));
		$this->assertSame('', $this->screen($start)['choice2']);
	}

	public function testASaveNeverOverwritesOneMadeElsewhere(): void
	{
		[$adv, $start] = $this->story();
		$at = "/lite/screen.php?id=$adv&screen=$start";
		preg_match('/name="seen" value="([^"]+)"/', $this->get($at), $m);
		choosology_db_exec($this->db, "UPDATE advscreens SET text = '<p>Theirs</p>' WHERE id = ?", array($start));
		[$code, $page] = $this->post($at, array('seen' => $m[1], 'name' => 'Tide', 'text' => '<p>Mine</p>', 'op' => 'save'));
		$this->assertSame(200, $code);
		$this->assertStringContainsString('<p>Mine</p>', $page);
		$this->assertSame('<p>Theirs</p>', $this->screen($start)['text']);
		$this->post($at, array('name' => 'Tide', 'text' => '<p>Mine</p>', 'keep' => 'both'));
		$this->assertSame('<p>Theirs</p><p>Mine</p>', $this->screen($start)['text']);
	}

	public function testRenamingRemovingAndUndo(): void
	{
		[$adv, $start] = $this->story('Tide', 'quick');
		$list = "/lite/write.php?id=$adv";
		$choice = $this->screen($start)['choice1'];
		$end = (int) explode('|Q-D-|', $choice)[1];
		[, , $to] = $this->post($list, array('op' => 'rename', 'screen' => $end, 'name' => ' The  far shore '));
		$this->assertStringEndsWith("#s$end", $to);
		$this->assertSame('The far shore', $this->screen($end)['name']);
		$this->assertStringContainsString('needs a name', $this->post($list, array('op' => 'rename', 'screen' => $end, 'name' => ' '))[1]);

		$this->assertStringContainsString('can’t be removed', $this->post("/lite/screen.php?id=$adv&screen=$start", array('name' => 'x', 'op' => 'remove'))[1]);
		$this->post("/lite/screen.php?id=$adv&screen=$end", array('name' => 'The far shore', 'text' => '<p>Late words</p>', 'op' => 'remove'));
		$this->assertSame(array('1', ''), array((string) $this->screen($end)['deleted'], $this->screen($start)['choice1']));
		$this->assertStringContainsString('Removed “The far shore”.', $this->get("$list&removed=1"));
		$this->post($list, array('op' => 'undo'));
		$this->assertSame(array('0', $choice, '<p>Late words</p>'), array((string) $this->screen($end)['deleted'], $this->screen($start)['choice1'], $this->screen($end)['text']));
	}

	public function testOnlyTheAuthorAndOnlyWithTheToken(): void
	{
		[$adv, $start] = $this->story();
		$this->post('/lite/login.php', array('logname' => 'adminuser', 'logpass' => 'testpass'), 'adminuser');
		$this->assertSame(404, $this->send("/lite/write.php?id=$adv", null, 'adminuser')[0]);
		$this->assertSame(404, $this->send("/lite/screen.php?id=$adv&screen=$start", array('op' => 'save', 'name' => 'Taken', 'text' => 'x'), 'adminuser')[0]);
		$this->assertStringContainsString('login.php?next=', $this->send("/lite/screen.php?id=$adv&screen=$start", null, 'nobody')[2]);

		$page = $this->post("/lite/screen.php?id=$adv&screen=$start", array('token' => 'wrong', 'name' => 'Tide', 'text' => '<p>Kept on the page</p>', 'op' => 'save'))[1];
		$this->assertStringContainsString('<p>Kept on the page</p>', $page);
		$this->assertSame('', $this->screen($start)['text']);
	}

	public function testSettingsChangeOnlyWhatThePageShows(): void
	{
		[$adv] = $this->story('Tide', 'quick');
		choosology_db_exec($this->db, "UPDATE advs SET bg = '#123456', font = 'Georgia', tags = 'sea,fog', choice_blind = 0, digest_notify = 'weekly', textstyle = 'color:#111' WHERE id = ?", array($adv));
		$kept = 'SELECT bg, font, tags, choice_blind, digest_notify, textstyle, `begin` FROM advs WHERE id = ?';
		$before = choosology_db_one($this->db, $kept, array($adv));
		$at = "/lite/story-settings.php?id=$adv";
		$form = array('title' => 'High Tide', 'description' => 'Row & hope', 'avail' => 'public', 'labels_stated' => 'unsaid', 'op' => 'save');
		$page = $this->post($at, $form)[1];
		$this->assertStringContainsString('3 screens:', $page, 'the publish check asks first');
		$this->assertSame('none', choosology_db_value($this->db, 'SELECT avail FROM advs WHERE id = ?', array($adv)));
		preg_match('/name="check_ack" value="([^"]+)"/', $page, $m);
		$this->post($at, array('check_ack' => $m[1], 'content_labels' => array('suicide', 'made-up')) + $form);
		$this->assertSame(array('content_labels' => 'suicide', 'labels_stated' => 'unsaid'), choosology_db_one($this->db, 'SELECT content_labels, labels_stated FROM advs WHERE id = ?', array($adv)));
		$this->assertSame(array('title' => 'High Tide', 'description' => 'Row & hope', 'avail' => 'public'), choosology_db_one($this->db, 'SELECT title, description, avail FROM advs WHERE id = ?', array($adv)));
		$this->assertSame($before, choosology_db_one($this->db, $kept, array($adv)));
	}

	public function testAStorysToDosAreInsideItsWritingPages(): void
	{
		[$adv, $start] = $this->story('Tide', 'quick');
		$at = "/lite/story-todos.php?id=$adv";
		$page = $this->get($at);
		$this->assertMatchesRegularExpression('/story-todos\.php\?id=' . $adv . '" aria-current="page">To-dos \(0\)/', $page);
		$this->assertStringContainsString("write.php?id=$adv\">", $page);
		$this->assertStringNotContainsString('browse.php', $page);
		$this->assertStringContainsString("story-todos.php?id=$adv", $this->get("/lite/write.php?id=$adv"));

		$preview = $this->get("/lite/view.php?id=$adv");
		$this->assertStringContainsString("story-todos.php?id=$adv", $preview);
		$this->assertDoesNotMatchRegularExpression('/browse\.php"[^>]*aria-current/', $preview, 'your own story is not Browse');
		$this->assertStringContainsString('Type a to-do first.', $this->post($at, array('op' => 'add', 'body' => ' '))[1]);
		$this->assertSame(303, $this->post($at, array('op' => 'add', 'body' => 'Fix the <lamp>', 'screen' => $start))[0]);
		$page = $this->get($at);
		$this->assertStringContainsString('Fix the &lt;lamp&gt;', $page);
		$this->assertStringContainsString("screen.php?id=$adv&amp;screen=$start", $page);
		$this->assertStringContainsString('To-dos (1)', $page);
		preg_match('/name="todo" value="(\d+)"/', $page, $m);
		$this->post($at, array('op' => 'done', 'todo' => $m[1]));
		$this->assertStringContainsString('To-dos (0)', $this->get($at));
		$this->post($at, array('op' => 'remove', 'todo' => $m[1]));
		$this->assertStringContainsString('Nothing on this list yet.', $this->get($at));

		$this->post('/lite/login.php', array('logname' => 'adminuser', 'logpass' => 'testpass'), 'adminuser');
		$this->assertStringContainsString('write.php?id=' . $adv, $this->send($at, array('op' => 'add', 'body' => 'x'), 'adminuser')[2]);
		$this->assertStringContainsString('login.php?next=story-todos.php', $this->send($at, null, 'nobody')[2]);
	}

	public function testHowReadersGetToAScreenInBothEditors(): void
	{
		[$adv, $start] = $this->story('Tide', 'quick');
		$delimiter = choosology_choice_delimiter();
		$to = 0;
		foreach (range(1, 8) as $n) {
			$parts = explode($delimiter, (string) ($this->screen($start)["choice$n"] ?? ''));
			$to = $to ?: (int) ($parts[1] ?? 0);
		}
		$this->assertGreaterThan(0, $to);
		choosology_db_must($this->db, 'UPDATE advscreens SET name = ?, text = ? WHERE id = ?', array('Harbor', '<p>The fog is coming in.</p>', $start));
		/* A number that only begins with this one's leads somewhere else. */
		choosology_db_must($this->db, "INSERT INTO advscreens (user, name, text, advused, choice1, created) VALUES ('testuser', 'Decoy', '<p>x</p>', ?, ?, NOW())", array((string) $adv, 'No' . $delimiter . $to . '9'));
		foreach (array("/vised/screeneditor.php?screenid=$to" => 'data-open-screen="' . $start . '"', "/lite/screen.php?id=$adv&screen=$to" => 'form="write_form" name="op" value="open' . $start . '"') as $path => $button) {
			$page = $this->get($path);
			$this->assertStringContainsString('<summary>Readers get here from <b>Harbor</b>', $page, $path);
			$this->assertStringContainsString('The fog is coming in.', $page, $path);
			$this->assertStringContainsString($button, $page, $path);
			preg_match('~<details class="ways-in".*?</details>~s', $page, $m);
			$this->assertStringNotContainsString('Decoy', $m[0] ?? 'Decoy', $path);
		}
		$this->assertStringContainsString('Readers start here.', $this->get("/vised/screeneditor.php?screenid=$start"));
		$this->assertStringContainsString('data-open-screen="' . $to . '"', $this->get("/vised/screeneditor.php?screenid=$start"), 'and on to where a choice leads');

		/* Going back there saves what was being written first. */
		$sent = $this->post("/lite/screen.php?id=$adv&screen=$to", array('name' => 'Pier', 'text' => '<p>Boards creak.</p>', 'op' => "open$start"));
		$this->assertStringContainsString("screen=$start", $sent[2]);
		$this->assertSame('<p>Boards creak.</p>', $this->screen($to)['text']);
	}

	public function testToDosWhileWritingAScreen(): void
	{
		[$adv, $start] = $this->story('Tide', 'quick');
		$at = "/lite/screen.php?id=$adv&screen=$start";
		$page = $this->get($at);
		$this->assertMatchesRegularExpression('/<details class="write-todos" id="todos">/', $page, 'shut: nothing to do here');
		$this->assertMatchesRegularExpression('/<option value="' . $start . '" selected>/', $page, 'this screen is picked');

		/* Adding one saves the words that were being written too. */
		$sent = $this->post($at, array('name' => 'Harbor', 'text' => '<p>Fog.</p>', 'todo_body' => 'Name the <boat>', 'todo_screen' => $start, 'op' => 'todo-add'));
		$this->assertStringEndsWith("screen=$start&todos=1#todos", $sent[2]);
		$this->assertSame(array('Harbor', '<p>Fog.</p>'), array($this->screen($start)['name'], $this->screen($start)['text']));
		$todo = (array) choosology_db_one($this->db, "SELECT id, screen_id, body FROM clipboard_todos WHERE uname = 'testuser' ORDER BY id DESC LIMIT 1");
		$this->assertSame(array($start, 'Name the <boat>'), array((int) $todo['screen_id'], $todo['body']));
		$page = $this->get($at);
		$this->assertMatchesRegularExpression('/<details class="write-todos" id="todos" open>/', $page);
		$this->assertStringContainsString('Name the &lt;boat&gt;', $page);

		/* Save with a to-do still in the field keeps it; nothing typed says so and keeps the words. */
		$this->post($at, array('name' => 'Harbor', 'todo_body' => 'And another', 'todo_screen' => 0, 'op' => 'save'));
		$this->assertStringContainsString('And another', $this->get($at));
		$page = $this->post($at, array('name' => 'Harbor', 'text' => '<p>Half a sentence</p>', 'todo_body' => '', 'todo_screen' => $start, 'op' => 'todo-add'))[1];
		$this->assertStringContainsString('Type a to-do first.', $page);
		$this->assertStringContainsString('Half a sentence', $page);

		$this->post($at, array('name' => 'Harbor', 'op' => 'todo-done-' . $todo['id']));
		$this->assertSame(1, (int) choosology_db_value($this->db, 'SELECT done FROM clipboard_todos WHERE id = ?', array($todo['id'])));
		$this->post($at, array('name' => 'Harbor', 'op' => 'todo-remove-' . $todo['id']));
		$this->assertNull(choosology_db_value($this->db, 'SELECT id FROM clipboard_todos WHERE id = ?', array($todo['id'])));
	}

	public function testAVisitorWritesADraftOfUpToEightScreens(): void
	{
		$n = (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM advscreens');
		$at = '/lite/screen.php?try=1&screen=1';
		$this->post($at, array('name' => 'Hedge', 'text' => '<p>A door.</p>', 'op' => 'save'), 'guest');
		for ($i = 2; $i <= 8; $i++) {
			$this->assertSame(303, $this->post("$at&choice=new", array('words' => "Way $i", 'to' => 'new', 'op' => 'put'), 'guest')[0]);
		}
		$this->assertStringContainsString('eight screens', $this->post("$at&choice=new", array('words' => 'More', 'to' => 'new', 'op' => 'put'), 'guest')[1]);
		$this->post('/lite/try.php', array('op' => 'rename', 'screen' => 2, 'name' => 'Path'), 'guest');
		$list = $this->get('/lite/try.php', 'guest');
		$this->assertStringContainsString('8 of 8 screens', $list);
		$this->assertStringContainsString('Path', $list);
		$this->post('/lite/screen.php?try=1&screen=2', array('name' => 'Path', 'op' => 'remove'), 'guest');
		$this->assertStringContainsString('7 of 8 screens', $this->get('/lite/try.php?removed=1', 'guest'));
		$this->post('/lite/try.php', array('op' => 'undo'), 'guest');
		$this->assertStringContainsString('8 of 8 screens', $this->get('/lite/try.php', 'guest'));
		$this->assertSame($n, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM advscreens'), 'nothing reaches the database');
	}
}
