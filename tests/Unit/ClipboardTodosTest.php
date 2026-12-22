<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CHOOSOLOGY_ROOT . '/lib/clipboard-helpers.php';

/**
 * Per-experiment to-do lists: the Clipboard's general list plus one list per
 * experiment, shown in the graph editor's panel (scripts/editor-todos.js), the
 * full Clipboard (scripts/clipboard.js) and the Lite structure page.
 */
final class ClipboardTodosTest extends TestCase
{
	private static function src(string $rel): string
	{
		return str_replace("\r\n", "\n", (string) file_get_contents(CHOOSOLOGY_ROOT . '/' . $rel));
	}

	public function testATodoIsTrimmedJoinedOntoOneLineAndCut(): void
	{
		$this->assertSame('', choosology_clipboard_todo_body("   \n\t "));
		$this->assertSame('Fix the dragon ending', choosology_clipboard_todo_body("  Fix the\n dragon   ending "));
		$this->assertSame(CHOOSOLOGY_TODO_MAX_CHARS, mb_strlen(choosology_clipboard_todo_body(str_repeat('é', 900)), 'UTF-8'));
	}

	public function testGroupsPutGeneralFirstThenExperimentsInOrder(): void
	{
		$todos = array(
			array('id' => 1, 'adv_id' => 9, 'title' => 'Nine', 'body' => 'a', 'done' => false),
			array('id' => 2, 'adv_id' => 0, 'title' => '', 'body' => 'b', 'done' => false),
			array('id' => 3, 'adv_id' => 4, 'title' => 'Four', 'body' => 'c', 'done' => false),
			array('id' => 4, 'adv_id' => 9, 'title' => 'Nine', 'body' => 'd', 'done' => true),
		);
		$groups = choosology_clipboard_todo_groups($todos);
		$this->assertSame(array(0, 9, 4), array_column($groups, 'adv_id'));
		$this->assertSame(1, $groups[1]['open']);
		$this->assertCount(2, $groups[1]['todos']);
		$this->assertFalse($groups[1]['current']);
	}

	public function testTheEditorsExperimentComesFirstEvenWhenEmpty(): void
	{
		$todos = array(
			array('id' => 2, 'adv_id' => 0, 'title' => '', 'body' => 'b', 'done' => false),
			array('id' => 3, 'adv_id' => 4, 'title' => 'Four', 'body' => 'c', 'done' => false),
		);
		$groups = choosology_clipboard_todo_groups($todos, 4, 'Four');
		$this->assertSame(array(4, 0), array_column($groups, 'adv_id'));
		$this->assertTrue($groups[0]['current']);

		$empty = choosology_clipboard_todo_groups($todos, 12, 'Twelve');
		$this->assertSame(array(12, 0, 4), array_column($empty, 'adv_id'));
		$this->assertSame('Twelve', $empty[0]['title']);
		$this->assertSame(array(), $empty[0]['todos']);
		$this->assertSame(array(), choosology_clipboard_todo_groups(array()));
	}

	public function testTodosBelongToAnExperimentTheMemberOwns(): void
	{
		$lib = self::src('lib/clipboard-helpers.php');
		$this->assertStringContainsString('adv_id int unsigned NOT NULL DEFAULT 0', $lib);
		$this->assertStringContainsString("ALTER TABLE clipboard_todos ADD COLUMN adv_id", $lib);
		/* Adding to an experiment's list checks the owner; a list whose experiment is gone shows as general. */
		$this->assertStringContainsString('choosology_clipboard_owned_adv_title($db, $uname, $advId) === null', $lib);
		$this->assertStringContainsString("LEFT JOIN advs a ON a.id = t.adv_id AND a.user = t.uname", $lib);
		$this->assertStringContainsString('adv_id int unsigned NOT NULL DEFAULT 0', self::src('sql/clipboard_setup.sql'));
		/* The to-do queries are prepared statements. */
		$start = strpos($lib, 'function choosology_clipboard_list_todos(');
		$end = strpos($lib, 'function choosology_clipboard_title_html(');
		$this->assertStringNotContainsString('mysqli_real_escape_string', substr($lib, $start, $end - $start));
	}

	public function testATodoCanPointAtOneOfItsExperimentsScreens(): void
	{
		$lib = self::src('lib/clipboard-helpers.php');
		$this->assertStringContainsString('screen_id int unsigned NOT NULL DEFAULT 0', $lib);
		$this->assertStringContainsString('ALTER TABLE clipboard_todos ADD COLUMN screen_id', $lib);
		$this->assertStringContainsString('screen_id int unsigned NOT NULL DEFAULT 0', self::src('sql/clipboard_setup.sql'));
		/* Only a live screen of the same experiment counts; anything else means the whole experiment. */
		$this->assertStringContainsString("s.advused = CAST(t.adv_id AS CHAR) AND IFNULL(s.deleted, 0) <> 1", $lib);
		$this->assertStringContainsString('if (!choosology_clipboard_screen_in_adv($db, $advId, $screenId)) {', $lib);
		$this->assertStringContainsString("if (!choosology_clipboard_screen_in_adv(\$db, (int) \$row['adv_id'], \$screenId)) {", $lib);
		$this->assertSame('Cellar door & stairs', choosology_clipboard_screen_name(' <b>Cellar</b> door &amp; stairs '));
		$api = self::src('ajax/clipboard.php');
		$this->assertStringContainsString("if (\$action === 'edit_todo') {", $api);
		$this->assertStringContainsString("array_key_exists('screen_id', \$data)", $api);
		$this->assertStringContainsString("\$screenId = max(0, (int) (\$data['screen_id'] ?? 0));", $api);
	}

	public function testTheApiTakesAListAndTheEditorsContext(): void
	{
		$api = self::src('ajax/clipboard.php');
		$this->assertStringContainsString("if (\$action === 'todos') {", $api);
		$this->assertStringContainsString("\$advId = max(0, (int) (\$data['adv_id'] ?? 0));", $api);
		$this->assertStringContainsString("choosology_clipboard_owned_adv_title(\$db, \$user, \$contextAdv)", $api);
		$this->assertStringContainsString("'todo_groups' => choosology_clipboard_todo_groups(", $api);
		$this->assertStringContainsString("'todo_targets' => choosology_clipboard_todo_targets(", $api);
	}

	public function testInProgressCountsOpenTodosAndTheEditorRefresherMentionsThem(): void
	{
		$lib = self::src('lib/clipboard-helpers.php');
		$this->assertStringContainsString("'todo_open' => \$counts[(int) \$row['id']] ?? 0", $lib);
		$texts = array_column(choosology_editor_changes(), 'text');
		$this->assertContains(choosology_i18n_message('office.editor_change.todos', 'en'), $texts);
	}

	public function testLiteStructureIsShownOnlyToTheAuthor(): void
	{
		$page = self::src('lite/structure.php');
		$gate = strpos($page, 'if (!$isOwner) {');
		$this->assertNotFalse($gate);
		$this->assertLessThan(strpos($page, 'choosology_lite_ascii_structure('), $gate);
		$refusal = substr($page, $gate, strpos($page, 'exit;', $gate) - $gate);
		$this->assertStringContainsString('http_response_code(403);', $refusal);
		$this->assertStringContainsString("th('editor.lite_structure.author_only')", $refusal);
		/* The story page links to it only in the author's own view. */
		$view = self::src('lite/view.php');
		$author = strpos($view, 'if (!empty($isAuthorPreview)) {');
		$this->assertNotFalse($author);
		$this->assertLessThan(strpos($view, "th('reader.view.structure_link')"), $author);
		$this->assertSame(1, substr_count($view, "th('reader.view.structure_link')"));
	}

	public function testLiteStructurePageCarriesTheOwnersList(): void
	{
		$page = self::src('lite/structure.php');
		$this->assertStringContainsString("define('CHOOSOLOGY_RAW_REQUEST', true);", $page);
		$this->assertStringContainsString('$isOwner = $sessionUser !== \'\' && $sessionUser === $owner;', $page);
		$this->assertStringContainsString("hash_equals(\$todoToken, choosology_post('token'))", $page);
		$this->assertStringContainsString("choosology_clipboard_list_todos(\$db, \$sessionUser, \$id)", $page);
		$this->assertStringContainsString("<?php if (\$isOwner) {", $page);
		$this->assertStringContainsString("'#todos', true, 303", $page);
		$this->assertStringContainsString("choosology_post_int('screen')", $page);
		$this->assertStringContainsString('<select id="lite_todo_screen" name="screen">', $page);
		$view = self::src('lite/view.php');
		$this->assertStringContainsString("th('reader.view.todos_link', array('count' => \$liteTodoOpen))", $view);
	}
}
