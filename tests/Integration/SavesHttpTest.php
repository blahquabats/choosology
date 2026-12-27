<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** What members save and delete, through the site itself: kept exactly as typed, and only their own. */
final class SavesHttpTest extends TestCase
{
	private const TRICKY = "Zoë's \"C:\\new\" <notes> & 50% o'clock -- '); DROP";

	/** @var array<string,array<string,string>> cookies per visitor */
	private array $cookies = array();
	private mysqli $db;

	protected function setUp(): void
	{
		ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		choosology_db_exec($this->db, 'DELETE FROM pics');
		choosology_db_exec($this->db, 'DELETE FROM oven');
		choosology_db_exec($this->db, 'DELETE FROM signin_failures');
		$this->signIn('testuser');
	}

	protected function tearDown(): void
	{
		choosology_db_exec($this->db, 'DELETE FROM pics');
		choosology_db_exec($this->db, 'DELETE FROM oven');
		ChoosologyTestDb::resetFixtures();
	}

	/** @return array{int,string} */
	private function send(string $path, ?string $body, string $type, string $who = 'testuser'): array
	{
		$headers = array('Content-Type: ' . $type);
		if (!empty($this->cookies[$who])) {
			$headers[] = 'Cookie: ' . implode('; ', array_map(static fn($k, $v) => "$k=$v", array_keys($this->cookies[$who]), $this->cookies[$who]));
		}
		$ctx = stream_context_create(array('http' => array(
			'method' => $body === null ? 'GET' : 'POST', 'header' => $headers, 'content' => (string) $body,
			'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
		)));
		$out = (string) file_get_contents(ChoosologyTestServer::base() . $path, false, $ctx);
		foreach ($http_response_header as $h) {
			if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $h, $m)) {
				$this->cookies[$who][$m[1]] = $m[2];
			}
		}
		preg_match('/ (\d{3})/', $http_response_header[0], $m);
		return array((int) $m[1], $out);
	}

	private function form(string $path, array $fields, string $who = 'testuser'): string
	{
		return $this->send($path, http_build_query($fields), 'application/x-www-form-urlencoded', $who)[1];
	}

	/** @return array<string,mixed> */
	private function json(string $path, array $data, string $who = 'testuser'): array
	{
		[$code, $body] = $this->send($path, (string) json_encode($data), 'application/json', $who);
		$this->assertSame(200, $code, "$path: $body");
		return (array) json_decode($body, true);
	}

	private function signIn(string $who, array $extra = array()): void
	{
		$this->form('/lite/login.php', array('logname' => $who, 'logpass' => 'testpass') + $extra, $who);
	}

	private function row(string $sql, array $with = array()): ?array
	{
		return choosology_db_one($this->db, $sql, $with);
	}

	/** @return array{int,int} experiment and its first screen */
	private function experiment(string $title = 'Probe', string $who = 'testuser'): array
	{
		$new = $this->json('/ajax/newadventure.php', array('title' => $title), $who);
		$this->assertSame(1, $new['ok']);
		return array((int) $new['id'], (int) choosology_db_value($this->db, 'SELECT `begin` FROM advs WHERE id = ?', array((int) $new['id'])));
	}

	public function testANewExperimentKeepsALongAccentedTitle(): void
	{
		[$adv, $screen] = $this->experiment(str_repeat('é', 300));
		$this->assertSame(str_repeat('é', 255), $this->row('SELECT title FROM advs WHERE id = ?', array($adv))['title']);
		$this->assertSame(array('name' => str_repeat('é', 60), 'advused' => (string) $adv, 'user' => 'testuser'), $this->row('SELECT name, advused, user FROM advscreens WHERE id = ?', array($screen)));
	}

	public function testSettingsAreSavedAsTyped(): void
	{
		[$adv, $screen] = $this->experiment();
		[$other, $otherScreen] = $this->experiment('Other');
		$form = array('advid' => $adv, 'title' => 'Zoë\'s "C:\\new" & 50%', 'description' => str_repeat('ñ', 270), 'tags' => str_repeat('é', 45) . ', it\'s ,,b',
			'avail' => 'none', 'begin' => (string) $screen, 'bg' => '#123456', 'box' => '#abcdef', 'border' => '#010203', 'borderwidth' => 4,
			'textcolor' => '', 'linkcolor' => '#112233', 'choice_blind' => 0, 'digest_notify' => 'weekly', 'pic' => '', 'bgpic' => 0);
		$this->assertSame(1, $this->json('/ajax/saveadvmeta.php', $form)['ok']);
		$this->assertEquals(array(
			'title' => $form['title'], 'description' => $form['description'], 'tags' => str_repeat('é', 45) . ",it's,b", 'avail' => 'none', 'begin' => (string) $screen,
			'bg' => '#123456', 'box' => '#abcdef', 'border' => '#010203', 'borderwidth' => 4, 'textcolor' => null, 'linkcolor' => '#112233',
			'choice_blind' => 0, 'digest_notify' => 'weekly', 'pic' => null, 'bgpic' => 0, 'published' => null,
		), $this->row('SELECT title, description, tags, avail, `begin`, bg, box, border, borderwidth, textcolor, linkcolor, choice_blind, digest_notify, pic, bgpic, published FROM advs WHERE id = ?', array($adv)));

		$this->assertSame('begin', $this->json('/ajax/saveadvmeta.php', array('begin' => (string) $otherScreen) + $form)['field'], "another experiment's screen");
		$this->signIn('adminuser');
		$this->assertSame(0, $this->json('/ajax/saveadvmeta.php', array('title' => 'Taken') + $form, 'adminuser')['ok']);
		$this->assertSame($form['title'], $this->row('SELECT title FROM advs WHERE id = ?', array($adv))['title']);
		$this->assertSame('Other', $this->row('SELECT title FROM advs WHERE id = ?', array($other))['title']);

		/* The publishing date is set once, when it is first listed. */
		choosology_db_exec($this->db, "UPDATE advscreens SET text = 'Words' WHERE id = ?", array($screen));
		$this->assertSame(1, $this->json('/ajax/saveadvmeta.php', array('avail' => 'public', 'labels_stated' => 'all') + $form)['ok']);
		$this->assertNotNull($this->row('SELECT published FROM advs WHERE id = ?', array($adv))['published']);
	}

	public function testSuggestingAMissingLabelAndSayingNo(): void
	{
		[$adv, $screen] = $this->experiment('Tide');
		choosology_db_exec($this->db, "UPDATE advs SET avail = 'public', labels_stated = 'all' WHERE id = ?", array($adv));
		$suggest = array('op' => 'suggest', 'id' => $adv, 'content_labels' => array('suicide'), 'screen' => $screen, 'here' => '1');
		$this->assertSame(0, json_decode($this->form('/ajax/labels.php', $suggest, 'visitor'), true)['ok']);
		$this->signIn('adminuser');
		$this->assertStringContainsString('data-labels-suggest', $this->send("/view.php?id=$adv", null, 'text/html', 'adminuser')[1]);
		$this->assertSame(1, json_decode($this->form('/ajax/labels.php', $suggest, 'adminuser'), true)['ok']);
		$this->assertSame('suicide', $this->row('SELECT labels_suggested FROM advs WHERE id = ?', array($adv))['labels_suggested']);
		$this->assertSame(200, $this->send("/lite/suggest-label.php?id=$adv", http_build_query(array('content_labels' => array('abuse'))), 'application/x-www-form-urlencoded', 'adminuser')[0]);
		$this->assertStringContainsString("story-settings.php?id=$adv#labels", $this->send("/lite/write.php?id=$adv", null, 'text/html')[1]);

		$no = array('op' => 'decline', 'id' => $adv, 'label' => 'suicide');
		$this->assertSame(0, json_decode($this->form('/ajax/labels.php', $no, 'adminuser'), true)['ok'], 'only the author');
		$this->assertSame(1, json_decode($this->form('/ajax/labels.php', $no), true)['ok']);
		$page = $this->send("/lite/story-settings.php?id=$adv", null, 'text/html')[1];
		preg_match('/name="token" value="([^"]+)"/', $page, $m);
		$this->form("/lite/story-settings.php?id=$adv", array('token' => $m[1], 'title' => 'Tide', 'avail' => 'public', 'labels_stated' => 'all', 'op' => 'decline:abuse'));
		$this->assertSame('', $this->row('SELECT labels_suggested FROM advs WHERE id = ?', array($adv))['labels_suggested']);
		$page = $this->send("/lite/suggest-label.php?id=$adv", null, 'text/html', 'adminuser')[1];
		$this->assertStringContainsString('lite/terms.php', $page);
		$this->assertStringContainsString('<strong>do not</strong>', $page);
		$this->assertSame(0, json_decode($this->form('/ajax/labels.php', array('op' => 'report', 'id' => $adv)), true)['ok'], 'not your own story');
		$this->assertSame(1, json_decode($this->form('/ajax/labels.php', array('op' => 'report', 'id' => $adv, 'screen' => $screen), 'adminuser'), true)['ok']);
		choosology_db_exec($this->db, 'DELETE FROM label_reports');
		choosology_db_exec($this->db, 'DELETE FROM story_reports');
	}

	public function testAScreenIsSavedAsTyped(): void
	{
		[$adv, $screen] = $this->experiment();
		$fields = array('sid' => $screen, 'content' => "<p>C:\\new \"folder\"</p>\n<p>It's ¯\\_(ツ)_/¯</p>", 'screenlabel' => 'C:\\new ' . str_repeat('é', 70),
			'choice1' => 'Open "C:\\notes" & <b>go</b>', 'choice1id' => (string) $screen, 'choice2' => '', 'choice2id' => '');
		choosology_db_exec($this->db, "UPDATE advscreens SET choice2 = 'Stay|Q-D-|9' WHERE id = ?", array($screen));
		$this->assertSame('ok', $this->form('/vised/saveadvscreen.php', $fields));
		$row = $this->row('SELECT text, name, choice1, choice2 FROM advscreens WHERE id = ?', array($screen));
		$this->assertSame('<p>C:\\new "folder"</p><p>It\'s ¯\\_(ツ)_/¯</p>', $row['text']);
		$this->assertSame('C:\\new ' . str_repeat('é', 53), $row['name']);
		$this->assertSame('Open "C:\\notes" &amp; <b>go</b>|Q-D-|' . $screen, $row['choice1']);
		$this->assertSame('Stay|Q-D-|9', $row['choice2'], 'an empty choice is left as it was');

		$this->signIn('adminuser');
		$this->assertStringStartsWith('Error', $this->form('/vised/saveadvscreen.php', array('content' => 'mine now') + $fields, 'adminuser'));
		$this->assertStringStartsWith('Error', $this->form('/vised/saveadvscreen.php', $fields, 'visitor'));
		$this->assertSame($row['text'], $this->row('SELECT text FROM advscreens WHERE id = ?', array($screen))['text']);
	}

	public function testDeletingAnExperimentTakesItsOwnThingsAndNothingElse(): void
	{
		[$adv, $screen] = $this->experiment('Going');
		[$keep] = $this->experiment('Staying');
		foreach (array($adv, $keep) as $id) {
			choosology_db_exec($this->db, "INSERT INTO ratings (adv, who, rating, screen, owner) VALUES (?, 'adminuser', 4, 1, 'testuser')", array($id));
			choosology_db_exec($this->db, "INSERT INTO comments (whichboard, author, text, date) VALUES (?, 'adminuser', 'hi', NOW())", array('adv' . $id));
			choosology_db_exec($this->db, 'INSERT INTO ending_finds (uname, adv, screen, found_at) VALUES (?, ?, 1, NOW())', array('adminuser', $id));
		}
		$left = fn(int $id): array => array_map('intval', array(
			choosology_db_value($this->db, 'SELECT COUNT(*) FROM advs WHERE id = ?', array($id)),
			choosology_db_value($this->db, 'SELECT COUNT(*) FROM advscreens WHERE advused = ?', array((string) $id)),
			choosology_db_value($this->db, 'SELECT COUNT(*) FROM ratings WHERE adv = ?', array($id)),
			choosology_db_value($this->db, 'SELECT COUNT(*) FROM comments WHERE whichboard = ?', array('adv' . $id)),
			choosology_db_value($this->db, 'SELECT COUNT(*) FROM ending_finds WHERE adv = ?', array($id)),
		));
		$this->signIn('adminuser');
		$this->assertSame(0, $this->json('/ajax/deleteadventure.php', array('advid' => $adv), 'adminuser')['ok']);
		$this->assertSame(array(1, 1, 1, 1, 1), $left($adv));
		$this->assertSame(1, $this->json('/ajax/deleteadventure.php', array('advid' => $adv))['ok']);
		$this->assertSame(array(0, 0, 0, 0, 1), $left($adv), "readers' finds still count towards their Degrees");
		$this->assertSame(array(1, 1, 1, 1, 1), $left($keep));

		/* Something goes wrong at the last step: nothing is deleted. */
		require_once CHOOSOLOGY_ROOT . '/lib/experiment-delete.php';
		try {
			choosology_experiment_delete($this->db, $keep, 'someone else');
			$this->fail('it should have thrown');
		} catch (RuntimeException $e) {
			$this->assertSame(array(1, 1, 1, 1, 1), $left($keep));
		}
	}

	public function testPicturesKeepTheirNamesAndGoCleanly(): void
	{
		$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
		$b = 'probe-boundary';
		$part = static fn(string $head, string $body): string => "--$b\r\nContent-Disposition: form-data; $head\r\n\r\n$body\r\n";
		$body = $part("name=\"image\"; filename=\"a.png\"\r\nContent-Type: image/png", $png) . $part('name="imagename"', self::TRICKY) . $part('name="cat"', str_repeat('é', 90)) . "--$b--\r\n";
		$up = json_decode($this->send('/ajax/uploadresource.php', $body, "multipart/form-data; boundary=$b")[1], true);
		$this->assertSame(1, $up['ok'], (string) json_encode($up));
		$id = (int) $up['id'];
		$pic = $this->row('SELECT * FROM pics WHERE id = ?', array($id));
		$this->assertSame(array(self::TRICKY, str_repeat('é', 75), 'testuser'), array($pic['imagename'], $pic['cat'], $pic['user']));

		$this->assertSame(1, $this->json('/ajax/saveresource.php', array('id' => $id, 'imagename' => 'x' . str_repeat('ü', 90), 'cat' => "it's"))['ok']);
		$this->assertEquals(array('imagename' => 'x' . str_repeat('ü', 74), 'cat' => "it's"), $this->row('SELECT imagename, cat FROM pics WHERE id = ?', array($id)));

		[$adv] = $this->experiment();
		choosology_db_exec($this->db, 'UPDATE advs SET pic = ?, bgpic = ? WHERE id = ?', array((string) $id, $id, $adv));
		choosology_db_exec($this->db, "UPDATE users SET pic = ? WHERE name = 'testuser'", array($id));
		$there = fn(int $which): int => $this->send("/ajax/pic.php?id=$which", null, 'text/plain')[0];
		choosology_db_exec($this->db, "INSERT INTO pics (filename, imagename, cat, size, uploaded, user, type) VALUES (?, 'same file', '', '', NOW(), 'testuser', 'image/png')", array($pic['filename']));
		$twin = choosology_db_insert_id();

		$this->signIn('adminuser');
		$this->assertSame(0, $this->json('/ajax/deleteresource.php', array('id' => $id), 'adminuser')['ok']);
		$this->assertSame(200, $there($id));
		$this->assertSame(1, $this->json('/ajax/deleteresource.php', array('id' => $id))['ok']);
		$this->assertEquals(array('pic' => null, 'bgpic' => 0), $this->row('SELECT pic, bgpic FROM advs WHERE id = ?', array($adv)));
		$this->assertSame(0, (int) $this->row("SELECT pic FROM users WHERE name = 'testuser'")['pic']);
		$this->assertSame(array(404, 200), array($there($id), $there($twin)), 'a file another picture uses stays');
		$file = $this->row('SELECT filename FROM pics WHERE id = ?', array($twin))['filename'];
		$this->assertSame(1, $this->json('/ajax/deleteresource.php', array('id' => $twin))['ok']);
		$this->assertNull($this->row('SELECT id FROM pics WHERE filename = ?', array($file)));
	}

	public function testRemovingAnAccountBlanksItsOwnThingsOnly(): void
	{
		[$adv, $screen] = $this->experiment('Mine');
		$secret = "text = 'secret', choice1 = 'secret|Q-D-|1', choice8 = 'secret|Q-D-|2'";
		choosology_db_exec($this->db, "UPDATE advscreens SET $secret WHERE id = ?", array($screen));
		choosology_db_exec($this->db, "INSERT INTO advscreens SET user = 'testuser', name = 'secret', advused = ?, $secret", array(":$adv:"));
		choosology_db_exec($this->db, "UPDATE advs SET description = 'secret', tags = 'secret', publish_check = '{\"secret\":1}', bgpic = 7 WHERE id = ?", array($adv));
		$this->signIn('adminuser');
		[$other, $otherScreen] = $this->experiment('Theirs', 'adminuser');
		choosology_db_exec($this->db, "UPDATE advscreens SET $secret WHERE id = ?", array($otherScreen));
		choosology_db_exec($this->db, "INSERT INTO comments (whichboard, author, text, date) VALUES ('news1', 'testuser', 'mine', NOW()), ('news1', 'adminuser', 'theirs', NOW())");
		choosology_db_exec($this->db, "INSERT INTO pics (filename, imagename, cat, size, uploaded, user, type) VALUES ('a.png', 'a', '', '', NOW(), 'testuser', 'image/png'), ('b.png', 'b', '', '', NOW(), 'adminuser', 'image/png')");
		foreach (array('testuser', 'adminuser') as $who) {
			choosology_db_exec($this->db, "INSERT INTO clipboard_pad (uname, body, updated_at) VALUES (?, 'notes', NOW()) ON DUPLICATE KEY UPDATE body = 'notes'", array($who));
			choosology_db_exec($this->db, "INSERT INTO clipboard_todos (uname, adv_id, body, created_at) VALUES (?, 0, 'a', NOW()), (?, 9, 'b', NOW())", array($who, $who));
		}
		$this->json('/ajax/messages.php', array('action' => 'send', 'to' => 'adminuser', 'title' => 'Bye', 'body' => 'Leaving'));
		$this->assertSame(0, $this->json('/ajax/removeaccount.php', array('password' => 'wrong', 'confirm' => 1))['ok']);
		$this->assertSame('Mine', $this->row('SELECT title FROM advs WHERE id = ?', array($adv))['title']);
		$this->assertSame(1, $this->json('/ajax/removeaccount.php', array('password' => 'testpass', 'confirm' => 1))['ok']);
		$this->assertSame(array('title' => '[deleted]', 'avail' => 'removed'), $this->row('SELECT title, avail FROM advs WHERE id = ?', array($adv)));
		$left = array($this->row('SELECT * FROM advs WHERE id = ?', array($adv)), choosology_db_all($this->db, "SELECT * FROM advscreens WHERE user = 'testuser'"));
		$this->assertCount(2, $left[1]);
		$this->assertStringNotContainsString('secret', (string) json_encode($left), 'nothing they wrote is left in their experiments');
		$this->assertSame(0, (int) $left[0]['bgpic']);
		$this->assertSame('secret|Q-D-|1', $this->row('SELECT choice1 FROM advscreens WHERE id = ?', array($otherScreen))['choice1']);
		$this->assertSame(array('adminuser'), array_column(choosology_db_all($this->db, 'SELECT uname FROM clipboard_pad'), 'uname'));
		$this->assertSame(array('adminuser', 'adminuser'), array_column(choosology_db_all($this->db, 'SELECT uname FROM clipboard_todos'), 'uname'));
		$this->assertNotNull($this->row("SELECT id FROM messages WHERE from_user = 'testuser' AND to_user = 'adminuser' AND title = 'Bye'"), "the other person's copy stays");
		$this->assertSame('Theirs', $this->row('SELECT title FROM advs WHERE id = ?', array($other))['title']);
		$this->assertSame(array('[deleted]', 'theirs'), array_column(choosology_db_all($this->db, "SELECT text FROM comments WHERE whichboard = 'news1' ORDER BY id"), 'text'));
		$this->assertSame(array('b.png'), array_column(choosology_db_all($this->db, 'SELECT filename FROM pics'), 'filename'));
		$this->assertSame('', $this->row("SELECT email FROM users WHERE name = 'testuser'")['email']);
		$this->cookies['testuser'] = array();
		$this->signIn('testuser');
		$this->assertStringNotContainsString("id='logoutsubmit'", $this->send('/index.php?stay=1', null, 'text/plain')[1], 'the old password no longer works');
	}

	/** Typed "<door>" and "<3" come back as typed in every editor, and what old stories hold still reads. */
	public function testTypedAngleBracketsSurviveEveryEditor(): void
	{
		[$adv, $screen] = $this->experiment('Me <3 <you>');
		$this->assertSame('Me <3 <you>', choosology_plain_text($this->row('SELECT title FROM advs WHERE id = ?', array($adv))['title']));
		$add = $this->json('/ajax/addchoicescreen.php', array('screen' => $screen, 'label' => 'Open &lt;door&gt;', 'name' => 'The <door>'));
		$save = array('sid' => $screen, 'content' => '<p>A &lt;door&gt; &amp; 1 &lt; 2</p>', 'screenlabel' => 'Hall <1>', 'choice1' => 'Open &lt;<b>door</b>&gt;', 'choice1id' => $add['screen_id'] ?? $add['id']);
		$this->assertSame('ok', $this->form('/vised/saveadvscreen.php', $save));
		$next = (int) $save['choice1id'];

		$editor = $this->send("/vised/screeneditor.php?screenid=$screen", null, 'text/plain')[1];
		$this->assertStringContainsString('&lt;p&gt;A &amp;lt;door&amp;gt; &amp;amp; 1 &amp;lt; 2&lt;/p&gt;', $editor);
		$this->assertStringContainsString('value="Hall &lt;1&gt;"', $editor);
		$this->assertStringContainsString('Open &lt;<b>door</b>&gt;', $editor);

		/* The graph gets names as text and labels as HTML, and saving it unchanged changes nothing. */
		$graph = $this->json('/ajax/loadadvstructure.php?advid=' . $adv, array())[1];
		$this->assertSame(array('Hall <1>', 'The <door>', "Open &lt;<b>door</b>&gt;|Q-D-|$next"), array($graph[$screen]['name'], $graph[$next]['name'], $graph[$screen]['choice1']));
		$before = $this->row('SELECT name, text, choice1 FROM advscreens WHERE id = ?', array($screen));
		$box = array('title' => $graph[$screen]['name'], 'x' => 10, 'y' => 10, 'connections' => array(1 => $graph[$screen]['choice1'], 2 => 'To &lt;there&gt;|Q-D-|_box_' . $screen));
		$this->assertSame(1, $this->json('/vised/saveadv.php', array('advid' => $adv, 'boxes' => array("box_$screen" => $box, "new1_box_$screen" => array('title' => 'Loft <3>', 'x' => 1, 'y' => 1))))['ok']);
		$after = $this->row('SELECT name, text, choice1, choice2 FROM advscreens WHERE id = ?', array($screen));
		$this->assertSame($before, array_intersect_key($after, $before));
		$this->assertSame('To <there>', choosology_choice_label_text(explode('|Q-D-|', $after['choice2'])[0]));
		$this->assertSame('Loft <3>', choosology_plain_text($this->row('SELECT name FROM advscreens WHERE advused = ? ORDER BY id DESC LIMIT 1', array((string) $adv))['name']));

		$lite = $this->send("/lite/view.php?id=$adv", null, 'text/plain')[1];
		$this->assertStringContainsString('A &lt;door&gt; &amp; 1 &lt; 2', $lite);
		$this->assertStringContainsString('Open &lt;<b>door</b>&gt;', $lite);
		$this->assertStringContainsString('Me &lt;3 &lt;you&gt;', $lite);
		choosology_db_exec($this->db, "UPDATE advs SET avail = 'public', published = NOW() WHERE id = ?", array($adv));
		$this->assertStringContainsString('Me &lt;3 &lt;you&gt;', $this->form('/searchadv.php', array('searchval' => '<3 <y')));

		/* An old, twice-encoded screen: opened and saved from the graph and Lite, it keeps its look. */
		$old = htmlspecialchars(htmlspecialchars('<div align="center"><i>Old</i> &amp; <font color="red">red</font></div>'));
		choosology_db_exec($this->db, 'UPDATE advscreens SET text = ?, choice1 = ? WHERE id = ?', array($old, '&amp;lt;i&amp;gt;Go&amp;lt;/i&amp;gt;|Q-D-|' . $next, $screen));
		$graph = $this->json('/ajax/loadadvstructure.php?advid=' . $adv, array())[1];
		$this->assertSame("<i>Go</i>|Q-D-|$next", $graph[$screen]['choice1']);
		$this->assertStringContainsString('<div align="center"><i>Old</i> &amp; <font color="red">red</font></div>', $this->send("/lite/screen.php?id=$adv&screen=$screen", null, 'text/plain')[1]);
	}

	public function testMessagesArriveAsTyped(): void
	{
		$subject = 'Tom & "Jerry" C:\\new 100%';
		$this->assertSame(1, $this->json('/ajax/messages.php', array('action' => 'send', 'to' => 'adminuser', 'title' => $subject, 'body' => 'shrug ¯\\_(ツ)_/¯ <b>&lt;'))['ok']);
		$this->signIn('adminuser');
		$list = $this->json('/ajax/messages.php', array('action' => 'list'), 'adminuser');
		$this->assertSame(array($subject, 'shrug ¯\\_(ツ)_/¯ <b>&lt;'), array($list['items'][0]['title'], $list['items'][0]['preview']));
		$got = $this->json('/ajax/messages.php', array('action' => 'get', 'id' => $list['items'][0]['id']), 'adminuser');
		$this->assertSame($subject, $got['message']['title']);
		$this->assertSame('shrug ¯\\_(ツ)_/¯ &lt;b&gt;&amp;lt;', $got['message']['body'], 'shown as HTML, so it is escaped');
		$this->assertSame(0, $got['unread']);

		$found = fn(string $q): int => $this->json('/ajax/messages.php', array('action' => 'list', 'q' => $q), 'adminuser')['total'];
		$this->assertSame(array(1, 1, 1, 1, 0, 0), array_map($found, array('100%', 'tom & "j', '<b>', 'C:\\new', '%z%', 'T_m')), 'searched as typed');

		/* A subject stored before, with HTML escaping, reads right and so does the reply to it. */
		choosology_db_exec($this->db, "UPDATE messages SET title = 'Q &amp; A' WHERE to_user = 'adminuser'");
		$this->assertSame('Q & A', $this->json('/ajax/messages.php', array('action' => 'list'), 'adminuser')['items'][0]['title']);
		$this->json('/ajax/messages.php', array('action' => 'send', 'reply_to' => $list['items'][0]['id'], 'to' => 'x', 'title' => '', 'body' => 'yes'), 'adminuser');
		$this->assertSame('Re: Q & A', $this->row("SELECT title FROM messages WHERE to_user = 'testuser' ORDER BY id DESC LIMIT 1")['title']);
	}

	public function testRememberMeLastsUntilSigningOutAndALinkCannotSignAnyoneOut(): void
	{
		$in = fn(string $who): bool => str_contains($this->send('/index.php?stay=1', null, 'text/plain', $who)[1], "id='logoutsubmit'");
		$this->form('/ajax/authentajax.php', array('logname' => 'testuser', 'logpass' => 'testpass', 'rememberlogin' => '1', 'loginsubmit' => '1'), 'home');
		$this->assertArrayHasKey('choosologyLogin', $this->cookies['home'], (string) json_encode(array_keys($this->cookies['home'] ?? array())));
		$this->cookies['later'] = array('choosologyLogin' => $this->cookies['home']['choosologyLogin']);
		$this->assertTrue($in('later'), 'back on another day, with only the cookie');
		$this->send('/index.php?logout=1', null, 'text/plain', 'later');
		$this->assertTrue($in('later'), 'a link signs nobody out');

		$this->assertSame('1', trim($this->form('/ajax/authentajax.php', array('logoutsubmit' => '1'), 'later')));
		$this->cookies['after'] = array('choosologyLogin' => $this->cookies['home']['choosologyLogin']);
		$this->assertFalse($in('after'), 'signing out ends it');
	}

	public function testASuspendedMemberIsSignedOutAndToldWhy(): void
	{
		$this->signIn('testuser', array('rememberlogin' => '1'));
		$this->signIn('adminuser');
		$this->assertArrayHasKey('choosologyLogin', $this->cookies['testuser']);

		/* Not by members, not without a reason, and never an admin. */
		$this->assertNotSame(200, $this->send('/ajax/restricted.php', '{"action":"suspend","user":"adminuser","reason":"x"}', 'application/json')[0]);
		foreach (array(array('testuser', ' '), array('adminuser', 'x'), array('nobody at all', 'x')) as [$user, $reason]) {
			$this->assertStringNotContainsString('"ok":true', $this->send('/ajax/restricted.php', (string) json_encode(array('action' => 'suspend', 'user' => $user, 'reason' => $reason)), 'application/json', 'adminuser')[1]);
		}
		$this->assertSame(0, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM users WHERE suspended_at IS NOT NULL'));

		$this->json('/ajax/restricted.php', array('action' => 'suspend', 'user' => 'testuser', 'reason' => 'Fake <b>reports</b>'), 'adminuser');
		/* The page they had open, the box that never loads authent.php, and Remember me: all a visitor's now. */
		$comments = (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM comments');
		$this->form('/ajax/fetchcomments.php', array('action' => 'add', 'name' => 'news1', 'screen' => 0, 'text' => 'still here'));
		$this->assertSame($comments, (int) choosology_db_value($this->db, 'SELECT COUNT(*) FROM comments'));
		$this->assertStringContainsString('name="logpass"', $this->send('/lite/login.php', null, 'text/plain')[1]);

		/* Only the right password is told. */
		$this->assertStringNotContainsString('suspended', $this->form('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'wrong')));
		$this->assertStringContainsString('Fake &lt;b&gt;reports&lt;/b&gt;', $this->form('/lite/login.php', array('logname' => 'testuser', 'logpass' => 'testpass')));
		[$code, $body] = $this->send('/ajax/authentajax.php', 'loginsubmit=1&logname=testuser&logpass=testpass', 'application/x-www-form-urlencoded');
		$this->assertSame(array(403, 1), array($code, json_decode($body, true)['suspended']));

		$state = $this->json('/ajax/restricted.php', array('action' => 'state'), 'adminuser');
		$this->assertSame(array('testuser', 'adminuser'), array($state['suspended'][0]['name'], $state['suspended'][0]['by']));
		$this->json('/ajax/restricted.php', array('action' => 'unsuspend', 'user' => 'testuser'), 'adminuser');
		$this->signIn('testuser');
		$this->assertStringNotContainsString('name="logpass"', $this->send('/lite/login.php', null, 'text/plain')[1]);
	}

	public function testAnAuthorRequestsReReviewFromBothSettingsPages(): void
	{
		$this->signIn('testuser');
		$adv = (int) $this->json('/ajax/newadventure.php', array('title' => 'Marked'))['id'];
		$mark = fn() => choosology_db_exec($this->db, "UPDATE advs SET avail = 'restricted', labels_stated = 'all', review_status = 'restricted', restricted_mark = 1, rereview_at = NULL WHERE id = ?", array($adv));
		$asked = fn(): array => array_values(choosology_db_one($this->db, 'SELECT avail, review_status, title FROM advs WHERE id = ?', array($adv)));
		$note = t('editor.settings.rereview_asked');

		$mark();
		$page = $this->send("/lite/story-settings.php?id=$adv", null, 'text/html')[1];
		$this->assertStringContainsString('value="rereview"', $page);
		$this->assertLessThan(strpos($page, 'value="rereview"'), strpos($page, 'value="save" class="write-enter"'), 'Enter saves');
		preg_match('/name="token" value="([^"]+)"/', $page, $m);
		$page = $this->form("/lite/story-settings.php?id=$adv", array('token' => $m[1], 'title' => 'Not saved yet', 'avail' => 'public', 'labels_stated' => 'all', 'op' => 'rereview'));
		$this->assertStringContainsString($note, $page);
		$this->assertStringContainsString('value="Not saved yet"', $page);
		$this->assertStringNotContainsString(t('editor.settings.listed'), $page);
		$this->assertSame(array('restricted', 'pending', 'Marked'), $asked());

		$mark();
		$this->assertStringContainsString('id="as_rereview"', $this->send("/vised/advsettings.php?advid=$adv", null, 'text/html')[1]);
		$this->assertSame($note, $this->json('/ajax/saveadvmeta.php', array('advid' => $adv, 'request_rereview' => 1))['said']);
		$this->assertSame(array('restricted', 'pending', 'Marked'), $asked());
		$this->assertSame(0, $this->json('/ajax/saveadvmeta.php', array('advid' => $adv, 'request_rereview' => 1))['ok']);
	}

	/** 3.1 has none of Classic's scripts: the stars have to arrive filled. */
	public function testStarsArriveFilled(): void
	{
		[$adv] = $this->experiment('Rated');
		choosology_db_exec($this->db, "UPDATE advs SET avail = 'public', labels_stated = 'all' WHERE id = ?", array($adv));
		choosology_db_exec($this->db, "INSERT INTO ratings (adv, who, rating, screen, owner) VALUES (?, 'adminuser', 2, 1, 'testuser'), (?, 'someone', 3, 1, 'testuser')", array($adv, $adv));
		$page = $this->send('/lite/author.php?user=testuser', null, 'text/html', 'visitor')[1];
		preg_match_all('/id="stavg\d-' . $adv . '" style=\'width:(\d+)%\'/', $page, $m);
		$this->assertSame(array('100', '100', '50', '0', '0'), $m[1]);
		$this->assertStringNotContainsString('showAvgStars(' . $adv . ');', $page);
	}

	/** @param array<string,string> $fields */
	private function upload(string $path, array $fields, string $field, string $file, string $name = 'IMG_1.jpg', string $who = 'testuser'): string
	{
		$b = 'b' . bin2hex(random_bytes(8));
		$body = '';
		foreach ($fields as $k => $v) {
			$body .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
		}
		$body .= "--$b\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$name\"\r\nContent-Type: image/jpeg\r\n\r\n$file\r\n--$b--\r\n";
		return $this->send($path, $body, "multipart/form-data; boundary=$b", $who)[1];
	}

	public function testAProfileImageIsUploadedOnTheProfilePage(): void
	{
		/* A photo off a phone held upright: over 1 MB, lying on its side, with where it was taken. */
		$im = imagecreatetruecolor(1600, 1200);
		for ($i = 0; $i < 60000; $i++) {
			imagefilledrectangle($im, $x = random_int(0, 1599), $y = random_int(0, 1199), $x + 5, $y + 5, random_int(0, 0xFFFFFF));
		}
		ob_start();
		imagejpeg($im, null, 100);
		$tiff = 'II' . pack('vVvvvVvvV', 42, 8, 1, 0x0112, 3, 1, 6, 0, 0) . 'GPS-51.5,0.1';
		$photo = "\xFF\xD8\xFF\xE1" . pack('n', 8 + strlen($tiff)) . "Exif\0\0" . $tiff . substr((string) ob_get_clean(), 2);
		$this->assertGreaterThan(1048576, strlen($photo));
		$mine = fn(): array => $this->row('SELECT pic, about FROM users WHERE name = ?', array('testuser'));
		$stored = fn(int $id): string => $this->send("/ajax/pic.php?id=$id", null, 'text/html')[1];

		$this->signIn('testuser');
		$before = $mine();
		preg_match('/name="token" value="([^"]+)"/', $this->send('/lite/account.php', null, 'text/html')[1], $m);
		$fields = array('token' => $m[1], 'about' => 'Typed <b>and</b> not saved', 'pic' => '0');
		$page = $this->upload('/lite/account.php', $fields + array('op' => 'picture'), 'picture', $photo);
		$this->assertStringContainsString(t('account.picture.saved'), $page);
		$this->assertStringContainsString('Typed &lt;b&gt;and&lt;/b&gt; not saved', $page);
		$id = (int) $mine()['pic'];
		$this->assertGreaterThan(0, $id);
		$this->assertSame($before['about'], $mine()['about']);
		$this->assertStringContainsString('<option value="' . $id . '" selected>IMG_1</option>', $page);
		$this->assertSame(array(750, 1000), array_slice(getimagesizefromstring($stored($id)), 0, 2));
		/* The whole tag: three letters turn up by chance in a picture's bytes. */
		$this->assertFalse(str_contains($stored($id), 'GPS-51.5'), 'where it was taken is not kept');

		/* With everything else, from the page's own Save. */
		$this->upload('/lite/account.php', $fields + array('op' => 'save'), 'picture', $photo, 'other.jpg');
		$this->assertGreaterThan($id, (int) $mine()['pic']);
		$this->assertStringContainsString('Typed', (string) $mine()['about']);
		$now = $mine();

		foreach (array(array('not a picture', 'resources.error.type'), array('', 'resources.error.empty_file')) as [$bad, $why]) {
			$this->assertStringContainsString(t($why), $this->upload('/lite/account.php', $fields + array('op' => 'picture'), 'picture', $bad));
		}
		$this->assertStringContainsString(t('account.picture.none'), $this->form('/lite/account.php', $fields + array('op' => 'picture')));
		$this->assertStringContainsString('over 12 MB', $this->upload('/lite/account.php', $fields + array('op' => 'picture'), 'picture', str_repeat('x', 14 * 1048576)));
		$this->upload('/lite/account.php', array('token' => 'x') + $fields + array('op' => 'picture'), 'picture', $photo);
		$this->assertSame($now, $mine());

		/* Classic's button takes the same photo; Resources still keeps to 1 MB. */
		$sent = json_decode($this->upload('/ajax/uploadresource.php', array('use' => 'profile'), 'image', $photo), true);
		$this->assertSame(1, $sent['ok']);
		$this->assertStringContainsString('id=' . $sent['id'] . '&thumb=1', $sent['thumbUrl']);
		$this->assertSame($now, $mine(), 'used once the page is saved');
		$this->assertSame(t('resources.error.too_large'), json_decode($this->upload('/ajax/uploadresource.php', array(), 'image', $photo), true)['error']);

		/* Takes the files too. */
		foreach (choosology_db_all($this->db, "SELECT id FROM pics WHERE user = 'testuser'") as $r) {
			$this->assertSame(1, $this->json('/ajax/deleteresource.php', array('id' => (int) $r['id']))['ok']);
		}
	}

	/** A PNG $w wide, one plain color, or see-through on the left. */
	private static function png(int $w, int $h, bool $clear = false, bool $busy = false): string
	{
		$im = imagecreatetruecolor($w, $h);
		imagealphablending($im, false);
		imagesavealpha($im, true);
		imagefilledrectangle($im, 0, 0, $w, $h, 0x336699);
		for ($i = 0; $busy && $i < 40000; $i++) {
			imagefilledellipse($im, random_int(0, $w), random_int(0, $h), 9, 9, random_int(0, 0xFFFFFF));
		}
		if ($clear) {
			imagefilledrectangle($im, 0, 0, 40, $h, 0x7F000000);
		}
		ob_start();
		imagepng($im);
		return (string) ob_get_clean();
	}

	public function testAPicturePastedIntoAScreen(): void
	{
		$paste = fn(string $file, string $name = 'image.png', string $who = 'testuser'): array =>
			(array) json_decode($this->upload('/ajax/uploadresource.php', array('use' => 'screen'), 'image', $file, $name, $who), true);
		$bytes = fn(int $id): string => $this->send("/ajax/pic.php?id=$id", null, 'text/html')[1];

		$photo = $paste(self::png(2000, 1200, false, true));
		$this->assertSame(1, $photo['ok'], (string) json_encode($photo));
		$row = $this->row('SELECT user, imagename, cat, type FROM pics WHERE id = ?', array($photo['id']));
		$this->assertSame(array('user' => 'testuser', 'imagename' => t('resources.pasted_name'), 'cat' => t('resources.pasted_category'), 'type' => 'image/jpeg'), $row);
		$this->assertSame(array(1000, 600, IMAGETYPE_JPEG), array_slice(getimagesizefromstring($bytes($photo['id'])), 0, 3), 'a photo sent as a PNG');

		$cutout = $paste(self::png(1600, 900, true, true), 'Old map.png');
		$this->assertSame('Old map', $this->row('SELECT imagename FROM pics WHERE id = ?', array($cutout['id']))['imagename']);
		$this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($bytes($cutout['id']))[2], 'something see-through stays a PNG');
		$this->assertSame(t('resources.error.type'), $paste('words')['error']);

		/* It shows in Classic and in 3.1, whose pages are one folder down. */
		[$adv, $screen] = $this->experiment();
		$this->form('/vised/saveadvscreen.php', array('sid' => $screen, 'screenlabel' => 'One', 'content' => '<p>Look<img src="ajax/pic.php?id=' . $photo['id'] . '" alt=""></p>'));
		$this->assertStringContainsString('src="/ajax/pic.php?id=' . $photo['id'] . '"', $this->send("/lite/view.php?id=$adv", null, 'text/html')[1]);

		/* Nobody else is offered a member's pictures. */
		$this->signIn('adminuser');
		[$theirs] = $this->experiment('Theirs', 'adminuser');
		$offered = $this->json("/ajax/listuserpics.php?advid=$theirs", array(), 'adminuser')['items'];
		$this->assertSame(array(), array_filter($offered, static fn(array $i): bool => strpos($i['filename'], 'pic_') !== false));
		foreach (array($photo, $cutout) as $p) {
			$this->assertSame(1, $this->json('/ajax/deleteresource.php', array('id' => $p['id']))['ok']);
		}
	}

	public function testAVisitorsPicturesAreHeldAndMoveInWithThem(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/try-draft-save.php';
		$paste = fn(string $who): array => (array) json_decode($this->upload('/ajax/uploadresource.php', array('use' => 'screen'), 'image', self::png(60, 40), 'image.png', $who), true);
		$sees = fn(int $id, string $who): int => $this->send("/ajax/pic.php?id=$id", null, 'text/html', $who)[0];
		$this->assertSame(0, $paste('passerby')['ok'], 'only while trying the editor');

		$this->json('/ajax/trydraft.php', array('op' => 'load'), 'visitor');
		$used = $paste('visitor');
		$unused = $paste('visitor');
		$gone = $paste('visitor');
		$this->assertSame(array(1, 1, 1), array($used['ok'], $unused['ok'], $gone['ok']));
		$this->assertSame(array(200, 404, 404), array($sees($used['id'], 'visitor'), $sees($used['id'], 'passerby'), $sees($used['id'], 'testuser')));
		$this->assertSame(0, (int) choosology_db_value($this->db, "SELECT COUNT(*) FROM pics WHERE id = ? AND user = '&everyone'", array($used['id'])));

		/* A visit still going keeps them; one that is over doesn't. */
		choosology_db_exec($this->db, "UPDATE pics SET uploaded = NOW() - INTERVAL 5 DAY");
		$this->json('/ajax/trydraft.php', array('op' => 'load'), 'visitor');
		$this->assertSame(200, $sees($used['id'], 'visitor'));
		choosology_db_exec($this->db, 'UPDATE pics SET uploaded = NOW() - INTERVAL 5 DAY WHERE id = ?', array($gone['id']));
		$held = choosology_pic_filesystem_path((array) $this->row('SELECT * FROM pics WHERE id = ?', array($gone['id'])), false);
		$this->assertFileExists((string) $held);
		$this->json('/ajax/trydraft.php', array('op' => 'load'), 'passerby');
		$this->assertNull($this->row('SELECT id FROM pics WHERE id = ?', array($gone['id'])));
		$this->assertFileDoesNotExist((string) $held);

		/* Signing up: the same id, so the text still points at it. */
		$draft = choosology_try_draft_blank();
		$draft['pics'] = array($used['id'], $unused['id']);
		$draft = choosology_try_save_screen($draft, '1', 'Start', '<p>Look <img src="ajax/pic.php?id=' . $used['id'] . '" alt=""></p>')['draft'];
		$_SESSION['choosology_try_draft'] = $draft;
		$adv = choosology_try_draft_keep_after_signup($this->db, 'testuser', true);
		$this->assertGreaterThan(0, $adv);
		$this->assertSame('testuser', $this->row('SELECT user FROM pics WHERE id = ?', array($used['id']))['user']);
		$this->assertNull($this->row('SELECT id FROM pics WHERE id = ?', array($unused['id'])));
		$this->assertStringContainsString('id=' . $used['id'], (string) choosology_db_value($this->db, 'SELECT text FROM advscreens WHERE advused = ?', array((string) $adv)));
		$this->assertSame(200, $sees($used['id'], 'passerby'));
		$this->assertSame(1, $this->json('/ajax/deleteresource.php', array('id' => $used['id']))['ok']);
	}

	public function testVisitorsPicturesHaveALimit(): void
	{
		require_once CHOOSOLOGY_ROOT . '/lib/visitor-pictures.php';
		$_SESSION['choosology_try_draft'] = array('screens' => array(), 'pics' => range(900001, 900000 + CHOOSOLOGY_VISITOR_PICTURES_PER_DRAFT));
		$this->assertSame(t('editor.try.picture_cap'), choosology_visitor_picture_store($this->db, array(), '', '')['error']);
		unset($_SESSION['choosology_try_draft']);
	}
}
