<?php
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/clipboard-helpers.php';

global $db;

$id = choosology_get_int('id');
if ($id < 1) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('editor.lite_structure.title'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.error') . '</legend><p>' . th('editor.lite_structure.no_id') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}

require_once dirname(__DIR__) . '/lib/adventure-review-helpers.php';
$adv = choosology_db_one($db, 'SELECT id, title, user, avail, review_hold, `begin` FROM advs WHERE id = ? LIMIT 1', array($id));
if (!$adv || (string) $adv['avail'] === 'removed') {
	http_response_code(404);
	choosology_lite_header(array('title' => t('editor.lite_structure.title'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.error') . '</legend><p>' . th('editor.error.experiment_not_found') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}

$sessionUser = (string) ($_SESSION['user'] ?? '');
$owner = (string) ($adv['user'] ?? '');
$isOwner = $sessionUser !== '' && $sessionUser === $owner;
/* The map gives away every branch and ending, so only the author sees it (admins use the Classic editor). */
if (!$isOwner) {
	http_response_code(403);
	choosology_lite_header(array('title' => t('editor.lite_structure.title'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.title') . '</legend><p>' . th('editor.lite_structure.author_only') . '</p>';
	if (choosology_adventure_can_view($adv, $sessionUser)) {
		echo '<p><a class="lite-btn" href="' . htmlspecialchars(choosology_lite_url('view.php?id=' . $id), ENT_QUOTES, 'UTF-8') . '">' . th('editor.lite_structure.back') . '</a></p>';
	}
	echo '</fieldset>';
	choosology_lite_footer();
	exit;
}

/*
 * The owner's to-do list for this experiment (the same list as the Classic graph
 * editor's panel and the Clipboard). Plain form posts with a session token, then
 * back to the list (post/redirect/get).
 */
$todoError = '';
if ($isOwner) {
	if (empty($_SESSION['lite_todo_token'])) {
		$_SESSION['lite_todo_token'] = bin2hex(random_bytes(16));
	}
	$todoToken = (string) $_SESSION['lite_todo_token'];
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
		$ok = false;
		if (!hash_equals($todoToken, choosology_post('token'))) {
			$todoError = t('editor.lite_structure.todos_expired');
		} else {
			$op = choosology_post('op');
			$todoId = choosology_post_int('todo');
			if ($op === 'add') {
				if (choosology_clipboard_todo_body(choosology_post('body')) === '') {
					$todoError = t('editor.lite_structure.todos_need_text');
				} else {
					$ok = choosology_clipboard_add_todo($db, $sessionUser, choosology_post('body'), $id, choosology_post_int('screen')) > 0;
				}
			} elseif ($op === 'done' || $op === 'undone') {
				$ok = choosology_clipboard_set_todo_done($db, $sessionUser, $todoId, $op === 'done');
			} elseif ($op === 'remove') {
				$ok = choosology_clipboard_delete_todo($db, $sessionUser, $todoId);
			}
			if (!$ok && $todoError === '') {
				$todoError = t('editor.lite_structure.todos_failed');
			}
		}
		if ($todoError === '') {
			header('Location: ' . choosology_lite_url('structure.php?id=' . $id) . '#todos', true, 303);
			exit;
		}
	}
	$todos = choosology_clipboard_list_todos($db, $sessionUser, $id);
	$todoScreens = choosology_clipboard_adv_screens($db, $sessionUser, $id);
}

$title = trim(decode((string) ($adv['title'] ?? ''), 1));
if ($title === '') {
	$title = t('reader.view.untitled', array('id' => $id));
}
$ascii = choosology_lite_ascii_structure($db, $id);
$viewUrl = choosology_lite_url('view.php?id=' . $id);
$classicEdit = choosology_classic_url('edit/' . $id);

choosology_lite_header(array('title' => t('editor.lite_structure.title_named', array('title' => $title)), 'active' => 'browse'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('editor.lite_structure.legend'); ?></legend>
	<p class="lite-meta"><?php echo th('editor.lite_structure.meta', array('title' => $title)); ?></p>
	<pre class="lite-ascii"><?php echo htmlspecialchars($ascii, ENT_QUOTES, 'UTF-8'); ?></pre>
	<p>
		<a class="lite-btn" href="<?php echo htmlspecialchars(choosology_lite_url('write.php?id=' . $id), ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.lite_structure.write'); ?></a>
		<a class="lite-btn" href="<?php echo htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.lite_structure.back'); ?></a>
		<a class="lite-btn" href="<?php echo htmlspecialchars($classicEdit, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.lite_structure.open_editor'); ?></a>
	</p>
</fieldset>
<?php if ($isOwner) {
	$h = static function (string $v): string {
		return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
	};
	$action = $h(choosology_lite_url('structure.php?id=' . $id));
	?>
<fieldset class="lite-panel lite-todos" id="todos">
	<legend><?php echo th('editor.lite_structure.todos_legend'); ?></legend>
	<?php if ($todoError !== '') { ?><p class="lite-error" role="alert"><?php echo $h($todoError); ?></p><?php } ?>
	<?php if (!$todos) { ?>
		<p class="lite-muted"><?php echo th('editor.lite_structure.todos_empty'); ?></p>
	<?php } else { ?>
		<ul class="lite-list lite-todo-list">
			<?php foreach ($todos as $todo) {
				$tid = (int) $todo['id'];
				$done = !empty($todo['done']);
				?>
				<li class="lite-todo<?php echo $done ? ' is-done' : ''; ?>">
					<span class="lite-todo-text"><?php echo $done ? '<del>' . $h($todo['body']) . '</del>' : $h($todo['body']); ?>
						<?php if ((int) $todo['screen_id'] > 0) { ?><span class="lite-todo-screen"><?php echo th('editor.lite_structure.todos_on_screen', array('screen' => $todo['screen_name'] !== '' ? $todo['screen_name'] : t('editor.todos.screen_unnamed', array('id' => (int) $todo['screen_id'])))); ?></span><?php } ?>
					</span>
					<span class="lite-todo-actions">
						<form class="lite-inline-form" method="post" action="<?php echo $action; ?>">
							<input type="hidden" name="token" value="<?php echo $h($todoToken); ?>">
							<input type="hidden" name="todo" value="<?php echo $tid; ?>">
							<input type="hidden" name="op" value="<?php echo $done ? 'undone' : 'done'; ?>">
							<button type="submit" class="lite-btn lite-btn--small"><?php echo $done ? th('editor.lite_structure.todos_undone') : th('editor.lite_structure.todos_done'); ?></button>
						</form>
						<form class="lite-inline-form" method="post" action="<?php echo $action; ?>">
							<input type="hidden" name="token" value="<?php echo $h($todoToken); ?>">
							<input type="hidden" name="todo" value="<?php echo $tid; ?>">
							<input type="hidden" name="op" value="remove">
							<button type="submit" class="lite-btn lite-btn--small" aria-label="<?php echo ta('editor.lite_structure.todos_remove_label', array('task' => (string) $todo['body'])); ?>"><?php echo th('editor.lite_structure.todos_remove'); ?></button>
						</form>
					</span>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
	<form class="lite-form" method="post" action="<?php echo $action; ?>">
		<input type="hidden" name="token" value="<?php echo $h($todoToken); ?>">
		<input type="hidden" name="op" value="add">
		<?php if ($todoScreens) { ?>
		<label for="lite_todo_screen"><?php echo th('editor.todos.screen_label'); ?></label>
		<select id="lite_todo_screen" name="screen">
			<option value="0"><?php echo th('editor.todos.screen_whole'); ?></option>
			<?php foreach ($todoScreens as $sc) {
				$scName = $sc['name'] !== '' ? $sc['name'] : t('editor.todos.screen_unnamed', array('id' => $sc['id']));
				?>
			<option value="<?php echo (int) $sc['id']; ?>"><?php echo $h($sc['start'] ? t('editor.todos.screen_start', array('name' => $scName)) : $scName); ?></option>
			<?php } ?>
		</select>
		<?php } ?>
		<label for="lite_todo_body"><?php echo th('editor.lite_structure.todos_add_label'); ?></label>
		<input type="text" id="lite_todo_body" name="body" maxlength="500" autocomplete="off">
		<p><button type="submit" class="lite-btn"><?php echo th('editor.lite_structure.todos_add'); ?></button></p>
	</form>
	<p class="lite-muted"><?php echo th('editor.lite_structure.todos_note'); ?></p>
</fieldset>
<?php } ?>
<?php
choosology_lite_footer();
