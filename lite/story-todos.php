<?php
/**
 * A story's to-do list, in Lite's writing pages: the same list as the panel in Classic's graph
 * editor and the Clipboard (lib/clipboard-helpers.php).
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/write-helpers.php';
require_once dirname(__DIR__) . '/lib/clipboard-helpers.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$id = choosology_get_int('id');
if ($user === '') {
	header('Location: ' . choosology_lite_url('login.php?next=' . rawurlencode('story-todos.php?id=' . $id)));
	exit;
}
$story = $id > 0 ? choosology_write_open($db, $user, $id) : null;
if ($story === null) {
	/* The list of screens says it isn't yours. */
	header('Location: ' . choosology_lite_url('write.php' . ($id > 0 ? '?id=' . $id : '')));
	exit;
}

$here = choosology_lite_url('story-todos.php?id=' . $id);
$error = '';
$typed = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$op = choosology_post('op');
	$todo = choosology_post_int('todo');
	$typed = $op === 'add' ? choosology_post('body') : '';
	if (!hash_equals(choosology_write_token(), choosology_post('token'))) {
		$error = t('write.error_expired');
	} elseif ($op === 'add' && choosology_clipboard_todo_body($typed) === '') {
		$error = t('editor.lite_structure.todos_need_text');
	} else {
		$ok = false;
		if ($op === 'add') {
			$ok = choosology_clipboard_add_todo($db, $user, $typed, $id, choosology_post_int('screen')) > 0;
		} elseif ($op === 'done' || $op === 'undone') {
			$ok = choosology_clipboard_set_todo_done($db, $user, $todo, $op === 'done');
		} elseif ($op === 'remove') {
			$ok = choosology_clipboard_delete_todo($db, $user, $todo);
		}
		if ($ok) {
			header('Location: ' . $here, true, 303);
			exit;
		}
		$error = t('editor.lite_structure.todos_failed');
	}
}
$todos = choosology_clipboard_list_todos($db, $user, $id);
$picked = choosology_post_int('screen');

choosology_write_header(t('editor.lite_structure.todos_legend'), $story['title'], choosology_write_menu($db, $story, 'todos'));
?>
<h1><?php echo th('editor.lite_structure.todos_legend'); ?></h1>
<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
<div class="write-panel">
	<?php echo choosology_write_todos_html($story, $todos, static function (array $todo) use ($h, $here): string {
		$done = !empty($todo['done']);
		return '<form method="post" action="' . $h($here) . '">' . choosology_write_token_field() . '<input type="hidden" name="todo" value="' . (int) $todo['id'] . '">'
			. '<button type="submit" class="write-btn" name="op" value="' . ($done ? 'undone' : 'done') . '">' . th($done ? 'editor.lite_structure.todos_undone' : 'editor.lite_structure.todos_done') . '</button>'
			. '<button type="submit" class="write-btn" name="op" value="remove" aria-label="' . ta('editor.lite_structure.todos_remove_label', array('task' => (string) $todo['body'])) . '">' . th('editor.lite_structure.todos_remove') . '</button></form>';
	}); ?>
</div>
<form class="write-panel write-form write-todo-add" method="post" action="<?php echo $h($here); ?>">
	<?php echo choosology_write_token_field(); ?>
	<label for="body"><?php echo th('editor.lite_structure.todos_add_label'); ?></label>
	<input type="text" id="body" name="body" maxlength="500" autocomplete="off" value="<?php echo $h($typed); ?>">
	<?php echo choosology_write_todo_picker_html($db, $story, $picked, 'screen'); ?>
	<button type="submit" class="write-btn write-save" name="op" value="add"><?php echo th('editor.lite_structure.todos_add'); ?></button>
</form>
<p class="write-small"><?php echo th('editor.lite_structure.todos_note'); ?></p>
<?php
choosology_lite_footer();
