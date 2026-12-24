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
$screens = choosology_clipboard_adv_screens($db, $user, $id);
$picked = choosology_post_int('screen');

choosology_write_header(t('editor.lite_structure.todos_legend'), $story['title'], choosology_write_menu($db, $story, 'todos'));
?>
<h1><?php echo th('editor.lite_structure.todos_legend'); ?></h1>
<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
<div class="write-panel">
	<?php if (!$todos) { ?>
	<p><?php echo th('editor.lite_structure.todos_empty'); ?></p>
	<?php } else { ?>
	<ul class="write-list">
		<?php foreach ($todos as $todo) {
			$done = !empty($todo['done']);
			$sid = (int) $todo['screen_id'];
			$screen = $todo['screen_name'] !== '' ? $todo['screen_name'] : t('editor.todos.screen_unnamed', array('id' => $sid));
			?>
		<li class="write-todo">
			<div>
				<?php echo $done ? '<del>' . $h($todo['body']) . '</del>' : $h($todo['body']); ?>
				<?php if ($sid > 0) { ?><span class="write-via"><?php echo th('editor.lite_structure.todos_on_screen', array(), array(
					'screen' => isset($story['screens'][$sid]) ? '<a href="' . choosology_write_url($story, $sid) . '">' . $h($screen) . '</a>' : $h($screen),
				)); ?></span><?php } ?>
			</div>
			<form method="post" action="<?php echo $h($here); ?>">
				<?php echo choosology_write_token_field(); ?>
				<input type="hidden" name="todo" value="<?php echo (int) $todo['id']; ?>">
				<button type="submit" class="write-btn" name="op" value="<?php echo $done ? 'undone' : 'done'; ?>"><?php echo $done ? th('editor.lite_structure.todos_undone') : th('editor.lite_structure.todos_done'); ?></button>
				<button type="submit" class="write-btn" name="op" value="remove" aria-label="<?php echo ta('editor.lite_structure.todos_remove_label', array('task' => (string) $todo['body'])); ?>"><?php echo th('editor.lite_structure.todos_remove'); ?></button>
			</form>
		</li>
		<?php } ?>
	</ul>
	<?php } ?>
</div>
<form class="write-panel write-form write-todo-add" method="post" action="<?php echo $h($here); ?>">
	<?php echo choosology_write_token_field(); ?>
	<label for="body"><?php echo th('editor.lite_structure.todos_add_label'); ?></label>
	<input type="text" id="body" name="body" maxlength="500" autocomplete="off" value="<?php echo $h($typed); ?>">
	<?php if ($screens) { ?>
	<label for="screen"><?php echo th('editor.todos.screen_label'); ?></label>
	<select id="screen" name="screen">
		<option value="0"><?php echo th('editor.todos.screen_whole'); ?></option>
		<?php foreach ($screens as $sc) {
			$name = $sc['name'] !== '' ? $sc['name'] : t('editor.todos.screen_unnamed', array('id' => $sc['id']));
			?>
		<option value="<?php echo (int) $sc['id']; ?>"<?php echo $picked === (int) $sc['id'] ? ' selected' : ''; ?>><?php echo $h($sc['start'] ? t('editor.todos.screen_start', array('name' => $name)) : $name); ?></option>
		<?php } ?>
	</select>
	<?php } ?>
	<button type="submit" class="write-btn write-save" name="op" value="add"><?php echo th('editor.lite_structure.todos_add'); ?></button>
</form>
<p class="write-small"><?php echo th('editor.lite_structure.todos_note'); ?></p>
<?php
choosology_lite_footer();
