<?php
/**
 * Writing one screen in Lite: ?id= (or ?try=1 for a visitor's draft) &screen=.
 *   &choice=new or 1-8   add or change what the reader can do there
 *   &saved=1             where next, after Save
 *   &todos=1             with the story's to-dos open, after changing one
 * Every button on the writing form saves the words first, so nothing typed is lost on the way.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/write-helpers.php';
require_once dirname(__DIR__) . '/lib/clipboard-helpers.php';
require_once dirname(__DIR__) . '/lib/ways-in.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$go = static function (string $to): void {
	header('Location: ' . $to, true, 303);
	exit;
};
$id = choosology_get('try') === '1' ? 0 : max(0, choosology_get_int('id'));
$sid = choosology_get_int('screen');

if ($id > 0 && $user === '') {
	$go(choosology_lite_url('login.php?next=' . rawurlencode('screen.php?id=' . $id . '&screen=' . $sid)));
}
$story = choosology_write_open($db, $user, $id);
$screen = $story['screens'][$sid] ?? null;
if ($screen === null) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('write.experiments.title')));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.error') . '</legend><p>' . th('write.screen.gone') . '</p><p><a class="lite-btn" href="'
		. ($story === null ? $url($user === '' ? 'try.php' : 'write.php') : choosology_write_url($story)) . '">' . th('write.screen.to_screens') . '</a></p></fieldset>';
	choosology_lite_footer();
	exit;
}
$_SESSION['write_at'][$story['id']] = $sid;

$name = choosology_write_name($screen);
$choices = choosology_write_choices($story, $screen);
$menu = choosology_write_menu($db, $story, 'screen');
$bar = $id === 0 ? t('write.try.bar') : $story['title'];
$error = '';
$posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$op = $posted ? choosology_post('op') : '';
if ($posted && !hash_equals(choosology_write_token(), choosology_post('token'))) {
	$error = t('write.error_expired');
}

/* ---- What the reader can do next: add or change a choice ---- */
$slotAsked = choosology_get('choice');
if ($slotAsked !== '') {
	$slot = $slotAsked === 'new' ? 0 : (int) $slotAsked;
	$here = choosology_write_path($story, $sid) . '#next';
	if ($slot !== 0 && !isset($choices[$slot])) {
		$go($here);
	}
	$words = $slot > 0 ? $choices[$slot]['text'] : '';
	$target = $slot > 0 ? $choices[$slot]['target'] : 0;
	$newName = '';
	if ($posted) {
		$words = choosology_post('words');
		$newName = choosology_post('newname');
		$target = choosology_post('to') === 'old' ? choosology_post_int('target') : 0;
	}
	if ($posted && $error === '') {
		if ($op === 'up' || $op === 'down' || $op === 'drop') {
			$error = choosology_write_shift_choice($db, $story, $sid, $slot, array('up' => -1, 'down' => 1, 'drop' => 0)[$op]);
		} elseif (choosology_post('to') === 'old' && $target < 1) {
			$error = t('write.error_target');
		} else {
			$put = choosology_write_put_choice($db, $story, $sid, $slot, $words, $target, $newName);
			$error = $put['error'];
			if ($error === '' && $slot === 0) {
				$go(choosology_write_path($story, $sid, '&added=' . $put['screen']) . '#next');
			}
		}
		if ($error === '') {
			$go($here);
		}
	}
	$slots = array_keys($choices);
	$others = array();
	$outline = choosology_write_outline($story);
	foreach (array_merge($outline['order'], $outline['loose']) as $other) {
		if ($other !== $sid || $other === $target) {
			$others[] = $other;
		}
	}
	$old = $posted ? choosology_post('to') === 'old' : $slot > 0;
	$full = $id === 0 && count($story['screens']) >= choosology_try_screen_cap();
	if ($full && !$posted) {
		$old = true;
	}
	choosology_write_header($name, $bar, $menu);
	?>
	<p class="write-small"><a href="<?php echo choosology_write_url($story, $sid); ?>#next"><?php echo th('write.choice.on', array('screen' => $name)); ?></a></p>
	<h1><?php echo $slot > 0 ? th('write.choice.change_title') : th('write.choice.add_title'); ?></h1>
	<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
	<form class="write-panel write-form" method="post" action="<?php echo choosology_write_url($story, $sid, '&choice=' . ($slot ?: 'new')); ?>">
		<?php echo choosology_write_token_field(); ?>
		<label for="words"><?php echo th('write.choice.words'); ?></label>
		<input type="text" id="words" name="words" maxlength="1000" required value="<?php echo $h($words); ?>">
		<div class="write-to">
			<fieldset>
				<legend><?php echo th('write.choice.where'); ?></legend>
				<label class="write-radio"><input type="radio" id="to_new" name="to" value="new"<?php echo $old && $others ? '' : ' checked'; ?>> <?php echo th('write.choice.new'); ?></label>
				<?php if ($others) { ?>
				<label class="write-radio"><input type="radio" id="to_old" name="to" value="old"<?php echo $old ? ' checked' : ''; ?>> <?php echo th('write.choice.old'); ?></label>
				<?php } ?>
			</fieldset>
			<div class="write-to-new">
				<?php if ($full) { ?>
				<p class="write-small"><?php echo $h(choosology_try_cap_message()); ?></p>
				<?php } else { ?>
				<label for="newname"><?php echo th('write.choice.new_name'); ?></label>
				<input type="text" id="newname" name="newname" maxlength="60" value="<?php echo $h($newName); ?>">
				<p class="write-small"><?php echo th('write.choice.new_hint'); ?></p>
				<?php } ?>
			</div>
			<?php if ($others) { ?>
			<div class="write-to-old">
				<label for="target"><?php echo th('write.choice.which'); ?></label>
				<select id="target" name="target">
					<?php foreach ($others as $other) {
						$row = $story['screens'][$other];
						$label = array('screen' => choosology_write_name($row));
						?>
					<option value="<?php echo $other; ?>"<?php echo $other === $target ? ' selected' : ''; ?>><?php
						echo $other === $story['begin'] ? th('write.choice.option_start', $label)
							: (choosology_write_is_empty($row) ? th('write.choice.option_empty', $label)
							: (choosology_write_choices($story, $row) ? $h($label['screen']) : th('write.choice.option_ending', $label))); ?></option>
					<?php } ?>
				</select>
				<p class="write-small"><?php echo th('write.choice.old_hint'); ?></p>
			</div>
			<?php } ?>
		</div>
		<div class="write-pair">
			<button type="submit" class="write-btn write-btn--main" name="op" value="put"><?php echo $slot > 0 ? th('write.screen.save') : th('write.choice.add'); ?></button>
			<a class="write-btn" href="<?php echo choosology_write_url($story, $sid); ?>#next"><?php echo th('common.cancel'); ?></a>
		</div>
	</form>
	<?php if ($slot > 0) { ?>
	<form class="write-choice-tools" method="post" action="<?php echo choosology_write_url($story, $sid, '&choice=' . $slot); ?>">
		<?php echo choosology_write_token_field(); ?>
		<?php if ($slots[0] !== $slot) { ?><button type="submit" class="write-btn" name="op" value="up"><?php echo th('write.choice.up'); ?></button><?php } ?>
		<?php if ($slots[count($slots) - 1] !== $slot) { ?><button type="submit" class="write-btn" name="op" value="down"><?php echo th('write.choice.down'); ?></button><?php } ?>
		<button type="submit" class="write-btn write-btn--drop" name="op" value="drop"><?php echo th('write.choice.drop'); ?></button>
	</form>
	<p class="write-small"><?php echo th('write.choice.drop_hint'); ?></p>
	<?php } ?>
	<?php
	choosology_lite_footer();
	exit;
}

/* ---- Saving the screen ---- */
$todoText = '';
$mine = null; /* what was typed, while the page is shown again */
$clash = false;
if ($posted) {
	/* The box sends "text" only when something in it was changed; without scripts "plain" comes instead. */
	$typedName = choosology_text_clip(trim(choosology_post('name')), 60);
	$text = null;
	if (choosology_request_value('post', 'text') !== null) {
		$text = choosology_post('text');
	} elseif (choosology_request_value('post', 'plain') !== null) {
		$was = choosology_write_as_plain((string) $screen['text']);
		$plain = trim(str_replace("\r", '', choosology_post('plain')));
		$text = $was !== null && $plain !== $was ? choosology_write_from_plain($plain) : null;
	}
	$mine = array('name' => $typedName !== '' ? $typedName : $name, 'text' => $text === null ? null : choosology_author_html($text, 'block'));
	$keep = choosology_post('keep');

	/* The to-dos first: nothing about the words' own saving can lose one. Enter there is Save, so any button adds what was typed. */
	$todoOp = $id > 0 && preg_match('/^todo-(add|done|undone|remove)(?:-([0-9]+))?$/', $op, $m) ? $m[1] : '';
	$todoText = $id > 0 ? choosology_post('todo_body') : '';
	if ($error === '' && ($todoOp !== '' || choosology_clipboard_todo_body($todoText) !== '')) {
		$todo = (int) ($m[2] ?? 0);
		$done = true;
		if (choosology_clipboard_todo_body($todoText) !== '') {
			$done = choosology_clipboard_add_todo($db, $user, $todoText, $id, choosology_post_int('todo_screen')) > 0;
			$todoText = $done ? '' : $todoText;
		} elseif ($todoOp === 'add') {
			$error = t('editor.lite_structure.todos_need_text');
		}
		if ($todoOp === 'done' || $todoOp === 'undone') {
			$done = choosology_clipboard_set_todo_done($db, $user, $todo, $todoOp === 'done') && $done;
		} elseif ($todoOp === 'remove') {
			$done = choosology_clipboard_delete_todo($db, $user, $todo) && $done;
		}
		$error = $done ? $error : t('editor.lite_structure.todos_failed');
	}

	if ($error === '' && choosology_post('seen') !== choosology_write_version($screen)) {
		$same = $mine['name'] === $name && ($mine['text'] === null || $mine['text'] === (string) $screen['text']);
		$clash = !$same;
	}
	if ($error === '' && !$clash) {
		if ($keep === 'both' && $mine['text'] !== null) {
			$mine['text'] = choosology_screen_body_html((string) $screen['text']) . $mine['text'];
		}
		if ($mine['text'] !== null) {
			$error = choosology_write_save_screen($db, $story, $sid, $mine['name'], $mine['text']);
		} elseif ($mine['name'] !== $name) {
			$error = choosology_write_rename($db, $story, $sid, $mine['name']);
		}
		if ($error === '') {
			$_SESSION['write_saved'] = $story['id'] . '-' . $sid;
			if ($op === 'remove') {
				$error = choosology_write_remove($db, choosology_write_open($db, $user, $id), $sid);
				if ($error === '') {
					$go(choosology_write_path($story, 0, $id === 0 ? '?removed=1' : '&removed=1'));
				}
			} elseif ($op === 'add') {
				$go(choosology_write_path($story, $sid, '&choice=new'));
			} elseif (preg_match('/^change([1-8])$/', $op, $m)) {
				$go(choosology_write_path($story, $sid, '&choice=' . $m[1]));
			} elseif ($todoOp !== '') {
				$go(choosology_write_path($story, $sid, '&todos=1') . '#todos');
			} elseif (preg_match('/^open([0-9]+)$/', $op, $m)) {
				$go(choosology_write_path($story, (int) $m[1]));
			} else {
				$go(choosology_write_path($story, $sid, $keep === 'both' ? '' : '&saved=1'));
			}
		}
	}
}

$justSaved = (string) ($_SESSION['write_saved'] ?? '');
unset($_SESSION['write_saved']);
$count = choosology_story_text_words((string) $screen['text']);

/* ---- It was saved somewhere else since it was opened here ---- */
if ($clash) {
	$body = static fn(string $html): string => $html === '' ? '<p class="write-small">' . th('write.clash.nothing') . '</p>' : choosology_screen_body_html($html);
	$form = static function (string $keep) use ($story, $sid, $mine, $screen, $h): string {
		return '<form method="post" action="' . choosology_write_url($story, $sid) . '">' . choosology_write_token_field()
			. '<input type="hidden" name="seen" value="' . choosology_write_version($screen) . '"><input type="hidden" name="keep" value="' . $keep . '">'
			. '<input type="hidden" name="name" value="' . $h($mine['name']) . '">'
			. ($mine['text'] !== null ? '<input type="hidden" name="text" value="' . $h($mine['text']) . '">' : '');
	};
	choosology_write_header($name, $bar, $menu);
	?>
	<p class="write-note" role="alert"><b><?php echo th('write.clash.title'); ?></b> <?php echo th('write.clash.text', array('screen' => $name)); ?></p>
	<h1><?php echo th('write.clash.mine'); ?></h1>
	<div class="write-panel write-copy"><?php if ($mine['name'] !== $name) { ?><p><b><?php echo $h($mine['name']); ?></b></p><?php } ?><?php echo $mine['text'] === null ? '<p class="write-small">' . th('write.clash.same_text') . '</p>' : $body($mine['text']); ?></div>
	<?php echo $form('mine'); ?><button type="submit" class="write-btn"><?php echo th('write.clash.keep_mine'); ?></button></form>
	<h2><?php echo th('write.clash.saved'); ?></h2>
	<div class="write-panel write-copy"><?php if ($mine['name'] !== $name) { ?><p><b><?php echo $h($name); ?></b></p><?php } ?><?php echo $body((string) $screen['text']); ?></div>
	<a class="write-btn" data-forget="<?php echo $story['id'] . '-' . $sid; ?>" href="<?php echo choosology_write_url($story, $sid); ?>"><?php echo th('write.clash.keep_saved'); ?></a>
	<?php if ($mine['text'] !== null) { ?>
	<?php echo $form('both'); ?><button type="submit" class="write-btn write-btn--main write-btn--two"><b><?php echo th('write.clash.keep_both'); ?></b><span><?php echo th('write.clash.keep_both_hint'); ?></span></button></form>
	<?php } ?>
	<?php
	echo choosology_write_scripts_html();
	choosology_lite_footer();
	exit;
}

/* ---- Saved: where next? ---- */
if (!$posted && isset($_GET['saved'])) {
	/* The screens its choices lead to, empty ones first; for an ending, the next empty screen anywhere. */
	$ahead = array();
	foreach ($choices as $c) {
		$isEmpty = choosology_write_is_empty($story['screens'][$c['target']]);
		if ($c['target'] !== $sid && !isset($ahead[$c['target']])) {
			$ahead[$c['target']] = array('empty' => $isEmpty, 'via' => $c['text']);
		}
	}
	uasort($ahead, static fn(array $a, array $b): int => $b['empty'] <=> $a['empty']);
	if (!array_filter($ahead, static fn(array $a): bool => $a['empty'])) {
		$other = choosology_write_carry_on($story, choosology_write_outline($story));
		if ($other > 0 && $other !== $sid) {
			$ahead = array($other => array('empty' => true, 'via' => '')) + $ahead;
		}
	}
	choosology_write_header($name, $bar, $menu);
	choosology_write_guide($db, $story, '', choosology_write_path($story, $sid, '&saved=1'));
	?>
	<p class="write-note" role="status" data-saved="<?php echo $h($justSaved); ?>"><b><?php echo th('write.saved.title'); ?></b> <?php
		echo $choices ? th('write.saved.with_choices', array('screen' => $name, 'words' => $count, 'n' => count($choices))) : th('write.saved.ending', array('screen' => $name, 'words' => $count)); ?></p>
	<h1><?php echo th('write.saved.next'); ?></h1>
	<div class="write-stack">
		<?php $first = true;
		foreach ($ahead as $to => $a) {
			$label = array('screen' => choosology_write_name($story['screens'][$to])); ?>
		<a class="write-btn write-btn--two<?php echo $first && $a['empty'] ? ' write-btn--main' : ''; ?>" href="<?php echo choosology_write_url($story, $to); ?>"><b><?php echo $a['empty'] ? th('write.saved.write', $label) : th('write.saved.open', $label); ?></b><span><?php
			echo $a['via'] === '' ? th('write.saved.still_empty') : ($a['empty'] ? th('write.saved.after_empty', array('choice' => $a['via'])) : th('write.saved.after', array('choice' => $a['via']))); ?></span></a>
		<?php $first = false;
		} ?>
		<?php if (count($choices) < CHOOSOLOGY_WRITE_CHOICES) { ?><a class="write-btn" href="<?php echo choosology_write_url($story, $sid, '&choice=new'); ?>"><?php echo $choices ? th('write.saved.another_choice') : th('write.saved.first_choice'); ?></a><?php } ?>
	</div>
	<h2><?php echo th('write.saved.or'); ?></h2>
	<div class="write-stack">
		<a class="write-btn" href="<?php echo choosology_write_read_url($story, $sid); ?>"><?php echo th('write.saved.read'); ?></a>
		<a class="write-btn" href="<?php echo choosology_write_url($story); ?>"><?php echo th('write.saved.back'); ?></a>
		<a class="write-btn" href="<?php echo choosology_write_url($story, $sid); ?>"><?php echo th('write.saved.stay', array('screen' => $name)); ?></a>
	</div>
	<?php
	echo choosology_write_scripts_html();
	choosology_lite_footer();
	exit;
}

/* ---- Writing it ---- */
$outline = choosology_write_outline($story);
$look = choosology_adv_reading_presentation($story['adv'], $screen);
$text = $mine !== null && $mine['text'] !== null ? $mine['text'] : (string) $screen['text'];
$plain = choosology_write_as_plain($text);
$added = (int) ($_GET['added'] ?? 0);

choosology_write_header($name, $bar, $menu, true, 'write_screen', choosology_write_path($story, $sid));
if (!$posted) {
	choosology_write_guide($db, $story, 'write_screen', choosology_write_path($story, $sid));
}
?>
<div class="write-columns">
<aside class="write-side">
	<h2><a href="<?php echo choosology_write_url($story); ?>"><?php echo th('write.screen.side'); ?></a></h2>
	<div class="write-panel"><?php echo choosology_write_tree_html($story, $outline, $sid) . choosology_write_loose_html($story, $outline, $sid); ?></div>
</aside>
<div class="write-main">
<h1 class="lite-sr"><?php echo $h($name); ?></h1>
<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
<div class="write-small write-status"><?php echo choosology_ways_in_html($story, $sid, static fn(int $from, string $of): string =>
	'<button type="submit" class="write-link ways-open" form="write_form" name="op" value="open' . $from . '">' . th('write.saved.open', array('screen' => $of)) . '</button>'); ?></div>
<form method="post" class="write-form" id="write_form" action="<?php echo choosology_write_url($story, $sid); ?>" data-copy="<?php echo $story['id'] . '-' . $sid; ?>" data-saved="<?php echo $h($justSaved); ?>">
	<?php echo choosology_write_token_field(); ?>
	<input type="hidden" name="seen" value="<?php echo $posted ? $h(choosology_post('seen')) : choosology_write_version($screen); ?>">
	<button type="submit" class="lite-sr" name="op" value="save" tabindex="-1" aria-hidden="true"><?php echo th('write.screen.save'); ?></button>
	<div class="write-panel">
		<label for="name"><?php echo th('write.screen.name'); ?></label>
		<input type="text" id="name" name="name" maxlength="60" value="<?php echo $h($mine['name'] ?? $name); ?>">
		<p class="write-label" id="text_label"><?php echo th('write.screen.text'); ?></p>
		<div class="write-tools" hidden>
			<button type="button" class="write-tool" data-format="bold" aria-pressed="false" aria-label="<?php echo ta('write.screen.bold'); ?>"><b><?php echo th('write.screen.bold_letter'); ?></b></button>
			<button type="button" class="write-tool" data-format="italic" aria-pressed="false" aria-label="<?php echo ta('write.screen.italic'); ?>"><i><?php echo th('write.screen.italic_letter'); ?></i></button>
		</div>
		<div class="write-box adv-play-text" id="text" role="textbox" aria-multiline="true" aria-labelledby="text_label" data-empty="<?php echo ta('write.screen.placeholder'); ?>" style="<?php echo $h($look['panel'] . $look['text']); ?>"<?php echo $mine !== null && $mine['text'] !== null ? ' data-changed' : ''; ?>><?php echo choosology_screen_body_html($text); ?></div>
		<noscript>
			<?php if ($plain !== null) { ?>
			<style>.write-box { display: none; }</style>
			<textarea name="plain" rows="12" aria-labelledby="text_label"><?php echo $h($plain); ?></textarea>
			<?php } else { ?>
			<p class="write-small"><?php echo th('write.screen.needs_scripts'); ?></p>
			<?php } ?>
		</noscript>
		<p class="write-small"><span id="write_words"><?php echo th('write.screen.words', array('n' => $count)); ?></span> <span id="write_unsaved" role="status"></span></p>
	</div>

	<h2 id="next"><?php echo th('write.screen.next'); ?></h2>
	<?php if ($added > 0 && isset($story['screens'][$added])) { ?>
	<p class="write-note" role="status"><b><?php echo th('write.screen.choice_added'); ?></b><?php if (choosology_write_is_empty($story['screens'][$added])) { ?> <a href="<?php echo choosology_write_url($story, $added); ?>"><?php echo th('write.saved.write', array('screen' => choosology_write_name($story['screens'][$added]))); ?></a><?php } ?></p>
	<?php } ?>
	<div class="write-panel">
		<?php foreach ($choices as $slot => $c) { ?>
		<div class="write-choice">
			<div><b><?php echo $h($c['text']); ?></b><br><span class="write-small"><?php echo th('write.screen.goes_to', array(), array(
				'screen' => '<button type="submit" class="write-link" name="op" value="open' . $c['target'] . '">' . $h(choosology_write_name($story['screens'][$c['target']])) . '</button>',
			)); ?></span> <?php if (choosology_write_is_empty($story['screens'][$c['target']])) { ?><span class="write-empty"><?php echo th('write.list.empty'); ?></span><?php } ?><?php if ($c['target'] === $story['begin']) { ?><br><span class="write-small"><?php echo th('editor.screen.back_to_start'); ?></span><?php } ?></div>
			<button type="submit" class="write-btn" name="op" value="change<?php echo $slot; ?>" aria-label="<?php echo ta('write.screen.change_label', array('choice' => $c['text'])); ?>"><?php echo th('write.screen.change'); ?></button>
		</div>
		<?php } ?>
		<?php if (count($choices) < CHOOSOLOGY_WRITE_CHOICES) { ?>
		<button type="submit" class="write-btn" name="op" value="add"><?php echo th('write.screen.add_choice'); ?></button>
		<?php } else { ?>
		<p class="write-small"><?php echo th('write.screen.eight'); ?></p>
		<?php } ?>
		<?php if (!array_filter($choices, static fn(array $c): bool => $c['target'] !== $story['begin'])) { ?><p class="write-small"><?php echo th('write.screen.ending'); ?></p><?php } ?>
	</div>
	<button type="submit" class="write-btn write-btn--main write-save" name="op" value="save"><?php echo th('write.screen.save'); ?></button>
	<?php if ($sid !== $story['begin']) { ?><p class="write-remove"><button type="submit" class="write-link write-link--drop" name="op" value="remove"><?php echo th('write.screen.remove'); ?></button></p><?php } ?>
	<?php if ($id > 0) {
		$todos = choosology_clipboard_list_todos($db, $user, $id);
		$open = array_filter($todos, static fn(array $t): bool => !$t['done']);
		/* Shut unless something is left to do here. */
		$show = isset($_GET['todos']) || $todoText !== '' || strncmp($op, 'todo-', 5) === 0 || in_array($sid, array_column($open, 'screen_id'), true); ?>
	<details class="write-todos" id="todos"<?php echo $show ? ' open' : ''; ?>>
		<summary><h2><?php echo th('write.menu.todos', array('n' => count($open))); ?></h2></summary>
		<div class="write-panel">
			<?php echo choosology_write_todos_html($story, $todos, static function (array $todo): string {
				$n = (int) $todo['id'];
				return '<div class="write-todo-buttons"><button type="submit" class="write-btn" name="op" value="todo-' . (!empty($todo['done']) ? 'undone' : 'done') . "-$n\">" . th(!empty($todo['done']) ? 'editor.lite_structure.todos_undone' : 'editor.lite_structure.todos_done') . '</button>'
					. "<button type=\"submit\" class=\"write-btn\" name=\"op\" value=\"todo-remove-$n\" aria-label=\"" . ta('editor.lite_structure.todos_remove_label', array('task' => (string) $todo['body'])) . '">' . th('editor.lite_structure.todos_remove') . '</button></div>';
			}, $sid); ?>
			<label for="todo_body"><?php echo th('editor.lite_structure.todos_add_label'); ?></label>
			<input type="text" id="todo_body" name="todo_body" maxlength="500" autocomplete="off" value="<?php echo $h($todoText); ?>">
			<?php echo choosology_write_todo_picker_html($db, $story, $posted ? choosology_post_int('todo_screen') : $sid, 'todo_screen'); ?>
			<button type="submit" class="write-btn write-save" id="todo_add" name="op" value="todo-add"><?php echo th('editor.lite_structure.todos_add'); ?></button>
		</div>
	</details>
	<?php } ?>
</form>
</div>
</div>
<?php
echo choosology_write_scripts_html();
choosology_lite_footer();
