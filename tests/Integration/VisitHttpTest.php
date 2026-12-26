<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Being signed in, moving between Classic and Lite, and reading comments, through the site itself. */
final class VisitHttpTest extends TestCase
{
	private mysqli $db;
	private WorkflowHttpClient $client;

	protected function setUp(): void
	{
		$base = ChoosologyTestServer::base();
		ChoosologyTestDb::resetFixtures();
		$this->db = ChoosologyTestDb::mysqli();
		choosology_db_exec($this->db, 'DELETE FROM signin_failures');
		$this->client = new WorkflowHttpClient($base);
	}

	protected function tearDown(): void
	{
		ChoosologyTestDb::resetFixtures();
	}

	private function signIn(string $who, string $next = ''): array
	{
		return $this->client->postForm('/lite/login.php', array('action' => 'login', 'logname' => $who, 'logpass' => 'testpass', 'next' => $next));
	}

	/** A public story: a first screen with bare line breaks, and an ending. */
	private function story(): array
	{
		choosology_db_exec($this->db, "INSERT INTO advs (user, created, title, status, edited, avail, pass, totalwordcount, review_hold) VALUES ('testuser', NOW(), 'Tides', '0', NOW(), 'public', '', 9, 0)");
		$adv = choosology_db_insert_id();
		choosology_db_exec($this->db, "INSERT INTO advscreens (user, advused, name, text) VALUES ('testuser', ?, 'start', 'One line.\nAnother line.')", array($adv));
		$first = choosology_db_insert_id();
		choosology_db_exec($this->db, "INSERT INTO advscreens (user, advused, name, text) VALUES ('testuser', ?, 'drowned', 'The end.')", array($adv));
		$end = choosology_db_insert_id();
		choosology_db_exec($this->db, 'UPDATE advs SET begin = ? WHERE id = ?', array($first, $adv));
		return array($adv, $first, $end);
	}

	public function testEveryPageSaysWhetherTheServerSeesAMember(): void
	{
		$this->assertSame('0', $this->client->request('GET', '/home.php')['headers']['x-choosology-member'] ?? null);
		$this->signIn('testuser');
		$this->assertSame('1', $this->client->request('GET', '/home.php')['headers']['x-choosology-member'] ?? null);
		$this->client->clearCookies();
		$this->assertSame('0', $this->client->request('GET', '/home.php')['headers']['x-choosology-member'] ?? null);
	}

	public function testSigningInOnLiteLeavesTheMembersViewAlone(): void
	{
		$res = $this->signIn('testuser', '/lite/comments.php?id=5');
		$this->assertStringEndsWith('/lite/comments.php?id=5', $res['headers']['location'] ?? '');
		$this->assertSame('classic', choosology_db_value($this->db, "SELECT ui_mode FROM users WHERE name = 'testuser'"));
		$this->assertStringNotContainsString('choosology_ui_save_preference', (string) file_get_contents(CHOOSOLOGY_ROOT . '/lite/signup.php'));
		$this->client->clearCookies();
		$form = $this->client->request('GET', '/lite/login.php?next=' . rawurlencode('comments.php?id=5'))['body'];
		$this->assertStringContainsString('name="next" value="/lite/comments.php?id=5"', $form);
		$form = $this->client->request('GET', '/lite/login.php?next=' . rawurlencode('//evil.example/x.php'))['body'];
		$this->assertStringContainsString('name="next" value="/lite/index.php"', $form);
	}

	public function testAStoryOpensAtAScreenAndKeepsItsLineBreaks(): void
	{
		list($adv, $first, $end) = $this->story();
		$start = $this->client->request('GET', '/view.php?id=' . $adv)['body'];
		$this->assertStringContainsString("One line.<br>\nAnother line.", $start);
		$this->assertStringContainsString("data-story='$adv' data-screen='$first' data-from='0'", $start);
		$this->assertStringContainsString("data-story='$adv' data-screen='$end' data-from='$first'", $this->client->request('GET', "/view.php?id=$adv&screen=$end&from=$first")['body']);
		$lite = $this->client->request('GET', '/lite/view.php?id=' . $adv)['body'];
		$this->assertStringContainsString("One line.<br>\nAnother line.", $lite);
		$this->assertStringContainsString('CHOOSOLOGY_SHARED = {"classic":"/index.php#/view/' . $adv . '"}', $lite, 'a shared link can go on to Classic');
		$part = $this->client->request('GET', "/lite/view.php?id=$adv&screen=$end")['body'];
		$this->assertStringNotContainsString('CHOOSOLOGY_SHARED', $part, 'moving about in Lite stays in Lite');
		$this->assertStringContainsString(rawurlencode("#/view/$adv/$end"), $part, 'Switch to Classic View keeps the place');
	}

	public function testCommentsHaveAPageForTheAuthorAndForReadersWhoReachedAnEnding(): void
	{
		list($adv, $first, $end) = $this->story();
		$board = array('adv', $adv);
		$this->assertSame('', choosology_comment_add($this->db, $board, $end, 'adminuser', 'Glub.'));
		choosology_db_must($this->db, "UPDATE users SET pic = 77 WHERE name = 'adminuser'");

		foreach (array('/storycomments.php?id=', '/lite/comments.php?id=') as $page) {
			$this->client->clearCookies();
			$seen = $this->client->request('GET', $page . $adv);
			$this->assertStringNotContainsString('Glub.', $seen['body'], $page . ' would give an ending away');
			$this->assertStringContainsString(t('messages.comments.finish_first'), html_entity_decode($seen['body'], ENT_QUOTES | ENT_HTML5));
			$this->assertStringContainsString(t('reader.unavailable.browse_all'), $this->client->request('GET', $page . '999999999')['body'], $page);
			foreach (array('', '&screen=' . $end) as $screen) {
				$this->assertStringNotContainsString('Glub.', $this->client->request('GET', '/ajax/fetchcomments.php?name=adv' . $adv . $screen)['body'], 'nor does asking for them directly');
			}
			$this->signIn('testuser');
			$seen = $this->client->request('GET', $page . $adv);
			$this->assertSame(200, $seen['code'], $page);
			$this->assertStringNotContainsString(t('messages.comments.finish_first'), $seen['body'], 'the author reads them all');
		}
		$this->assertStringContainsString('Glub.', $seen['body']);
		$this->assertStringContainsString('drowned', $seen['body'], 'says which ending');
		$answer = json_decode($this->client->request('GET', '/ajax/fetchcomments.php?name=adv' . $adv)['body'], true);
		$this->assertSame(1, $answer['ok']);
		$this->assertStringContainsString('Glub.', $answer['html']);
		$this->assertStringContainsString('drowned', $answer['html']);
		$this->assertStringContainsString('pic.php?id=77&amp;thumb=1', $answer['html'], 'the badge image of whoever has one');
		$this->assertStringContainsString('pic.php?id=77&amp;thumb=1', $this->client->request('GET', '/ajax/screenajax.php?screen=' . $end . '&adv=' . $adv)['body'] . $this->client->request('GET', "/view.php?id=$adv&screen=$end")['body']);
	}

	public function testNewsHasItsDiscussionInLiteToo(): void
	{
		choosology_db_must($this->db, "INSERT INTO news (headline, text, `by`, whenposted) VALUES ('Fire drill', 'Again.', 'adminuser', NOW())");
		$news = choosology_db_insert_id();
		$page = '/lite/news.php?id=' . $news;
		$this->client->clearCookies();
		$this->assertStringContainsString(th('messages.comments.sign_in_to_add'), $this->client->request('GET', $page)['body']);
		$this->signIn('testuser');
		$this->assertSame(1, preg_match('/name="token" value="([0-9a-f]+)"/', $this->client->request('GET', $page)['body'], $m));
		$post = fn(array $fields): array => $this->client->request('POST', '/lite/comments.php', http_build_query($fields + array('token' => $m[1], 'news' => $news)));
		$sent = $post(array('action' => 'add', 'text' => 'Was it a real fire?'));
		$this->assertStringEndsWith('news.php?id=' . $news . '#comments', $sent['headers']['location'] ?? '');
		$this->assertStringContainsString('Was it a real fire?', $this->client->request('GET', $page)['body']);
		$this->assertStringContainsString('Was it a real fire?', $this->client->request('GET', '/lite/comments.php?news=' . $news)['body']);
		$again = $post(array('action' => 'add', 'text' => 'Was it a real fire?'));
		$this->assertStringContainsString(th('messages.comments.too_quick'), $again['body']);
		$id = (int) choosology_db_value($this->db, 'SELECT id FROM comments WHERE whichboard = ?', array('news' . $news));
		$kept = $post(array('action' => 'reply', 'cid' => $id, 'text' => str_repeat(' ', 3)))['body'];
		$this->assertStringContainsString(th('messages.comments.nothing'), $kept);
		$this->assertMatchesRegularExpression('/<details class="comment-undo" open><summary>.*' . preg_quote(th('messages.comments.reply_cancel'), '/') . '/', $kept, 'the reply box is still open');
		choosology_db_must($this->db, "UPDATE comments SET date = '2026-01-01' WHERE id = ?", array($id));
		$post(array('action' => 'reply', 'cid' => $id, 'text' => 'It was toast.'));
		$this->assertMatchesRegularExpression('/comment-replies.*It was toast\./s', $this->client->request('GET', $page)['body']);
		choosology_db_must($this->db, "DELETE FROM comments WHERE text = 'It was toast.'");
		$post(array('action' => 'delete', 'cid' => $id, 'token' => 'wrong'));
		$this->assertStringContainsString('Was it a real fire?', $this->client->request('GET', $page)['body'], 'not without the token');
		$post(array('action' => 'delete', 'cid' => $id));
		$this->assertStringNotContainsString('Was it a real fire?', $this->client->request('GET', $page)['body']);
	}

	/** No ending: rating and comments wait until a choice brings the reader back to where they have been. */
	public function testAStoryWithoutAnEndingOffersCommentsAfterFullCircle(): void
	{
		list($adv, $lobby, $stairs) = $this->story();
		$d = choosology_choice_delimiter();
		choosology_db_must($this->db, "INSERT INTO advscreens (user, title, name, text, created, advused, xpos, ypos, deleted) VALUES ('adminuser', '', 'Roof', '<p>Wind.</p>', NOW(), ?, 0, 0, 0)", array((string) $adv));
		$roof = choosology_db_insert_id();
		choosology_db_must($this->db, "UPDATE advs SET user = 'adminuser', avail = 'public' WHERE id = ?", array($adv));
		choosology_db_must($this->db, 'UPDATE advscreens SET choice1 = ? WHERE id = ?', array("Climb$d$roof", $stairs));
		choosology_db_must($this->db, 'UPDATE advscreens SET choice1 = ? WHERE id = ?', array("In$d$stairs", $lobby));
		choosology_db_must($this->db, 'UPDATE advscreens SET choice1 = ?, choice2 = ? WHERE id = ?', array("Down$d$stairs", "Lobby$d$lobby", $roof));

		$classic = fn(int $screen, int $from): string => (string) json_decode($this->client->request('GET', "/ajax/screenajax.php?screen=$screen&from=$from")['body'], true)['choices'];
		$lite = fn(int $screen, int $from): string => $this->client->request('GET', "/lite/view.php?id=$adv&screen=$screen&from=$from")['body'];
		$note = '>' . htmlspecialchars(t('reader.loop.note'), ENT_QUOTES, 'UTF-8') . '</p>'; /* the scripts' word list has it too */
		foreach (array($classic, $lite) as $n => $go) {
			$this->client->clearCookies();
			$this->signIn('testuser');
			$this->assertStringContainsString(t('messages.comments.loop_first'), html_entity_decode($this->client->request('GET', "/lite/comments.php?id=$adv")['body'], ENT_QUOTES | ENT_HTML5));
			foreach (array(array($lobby, 0), array($stairs, $lobby), array($roof, $stairs), array($stairs, $lobby), array($roof, $stairs)) as [$screen, $from]) {
				$this->assertStringNotContainsString($note, $go($screen, $from), 'going back is not coming full circle');
			}
			$this->assertStringNotContainsString('Lobby</', $go($roof, $stairs), 'a choice back to the start is not shown');
			$there = $go($stairs, $roof);
			$this->assertStringContainsString($note, $there);
			$this->assertStringContainsString('Climb', $there, 'the story goes on');
			$this->assertStringNotContainsString('-pill"', $there);
			$this->assertStringNotContainsString(t('messages.comments.loop_first'), html_entity_decode($this->client->request('GET', "/lite/comments.php?id=$adv")['body'], ENT_QUOTES | ENT_HTML5));
			if ($n === 0) {
				$said = json_decode($this->client->request('POST', '/ajax/fetchcomments.php', http_build_query(array('action' => 'add', 'name' => "adv$adv", 'screen' => 0, 'text' => 'Round again.')))['body'], true);
				$this->assertSame(1, $said['ok'], (string) json_encode($said));
				/* Another visit: whoever has commented may come back to it. */
				$this->client->clearCookies();
				$this->signIn('testuser');
				$this->assertStringContainsString('Round again.', $this->client->request('GET', "/lite/comments.php?id=$adv")['body']);
				choosology_db_must($this->db, 'DELETE FROM comments WHERE whichboard = ?', array("adv$adv"));
			}
		}
		/* Four more screens within reach: three of seven is too few, four is enough, starting over included. */
		$last = $lobby;
		$more = array();
		for ($i = 0; $i < 4; $i++) {
			choosology_db_must($this->db, "INSERT INTO advscreens (user, title, name, text, created, advused, xpos, ypos, deleted, choice1) VALUES ('adminuser', '', 'More', 'More.', NOW(), ?, 0, 0, 0, ?)", array((string) $adv, "On$d$stairs"));
			$more[] = choosology_db_insert_id();
			choosology_db_must($this->db, 'UPDATE advscreens SET choice2 = ? WHERE id = ?', array("More$d$more[$i]", $last));
			$last = $more[$i];
		}
		$small = array(array($lobby, 0), array($stairs, $lobby), array($roof, $stairs));
		array_map(static fn(array $step): string => $classic(...$step), $small);
		$this->assertStringContainsString($note, $classic($stairs, $roof), 'a small loop with no way out has nothing left to see');
		choosology_db_must($this->db, 'UPDATE advscreens SET choice3 = ? WHERE id = ?', array("Out$d$more[0]", $roof));
		foreach (array($classic, $lite) as $go) {
			$this->client->clearCookies();
			foreach (array(array($lobby, 0), array($stairs, $lobby), array($roof, $stairs), array($stairs, $roof), array($lobby, 0), array($more[0], $lobby), array($stairs, $more[0]), array($roof, $stairs)) as [$screen, $from]) {
				$this->assertStringNotContainsString($note, $go($screen, $from));
			}
			$this->assertStringContainsString($note, $go($stairs, $roof));
		}

		/* With an ending to reach, circling is nothing special. */
		choosology_db_must($this->db, 'UPDATE advscreens SET choice1 = ? WHERE id = ?', array('', $roof));
		$this->client->clearCookies();
		foreach (array(array($stairs, $lobby), array($roof, $stairs), array($stairs, $roof)) as [$screen, $from]) {
			$this->assertStringNotContainsString($note, $classic($screen, $from));
		}
	}
}
