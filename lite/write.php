<?php
/**
 * Writing in Lite: your experiments and a new one, or with ?id= one story as a list of its screens.
 * lite/try.php shows a visitor's draft through this page. The work is in lib/write-helpers.php.
 */
if (!defined('CHOOSOLOGY_RAW_REQUEST')) {
	define('CHOOSOLOGY_RAW_REQUEST', true);
}
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/write-helpers.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$url = static fn(string $path): string => htmlspecialchars(choosology_lite_url($path), ENT_QUOTES, 'UTF-8');
$trying = !empty($writeTry); /* set by lite/try.php */
$id = $trying ? 0 : choosology_get_int('id');

if (!$trying && $user === '') {
	header('Location: ' . choosology_lite_url('login.php?next=' . rawurlencode('write.php' . ($id > 0 ? '?id=' . $id : ''))));
	exit;
}

$posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$error = $posted && !hash_equals(choosology_write_token(), choosology_post('token')) ? t('write.error_expired') : '';

/* ---- Your experiments ---- */
if (!$trying && $id < 1) {
	require_once dirname(__DIR__) . '/lib/shelf-helpers.php';
	require_once dirname(__DIR__) . '/lib/structure-templates.php';
	$structures = choosology_structure_options();
	$title = choosology_post('title');
	$start = choosology_post('structure');
	if ($posted && $error === '') {
		require_once dirname(__DIR__) . '/lib/experiment-save.php';
		$made = choosology_experiment_create($db, $user, $title);
		if ($made['ok']) {
			if (isset($structures[$start])) {
				choosology_structure_apply($db, (int) $made['id'], $user, $start);
			}
			$story = choosology_write_open($db, $user, (int) $made['id']);
			header('Location: ' . (isset($structures[$start]) ? choosology_write_path($story) : choosology_write_path($story, $story['begin'])), true, 303);
			exit;
		}
		$error = (string) $made['error'];
	}
	$binders = choosology_shelf_for($db, $user)['binders'];
	choosology_write_header(t('write.experiments.title'), t('write.experiments.title'), array(
		array(t('common.nav.office_plain'), $url('office.php')),
		array(t('common.nav.home'), $url('index.php')),
		array(t('common.nav.browse'), $url('browse.php')),
		array(t('write.experiments.classic'), $h(choosology_classic_url('mystuff/experiments'))),
	));
	?>
	<h1 class="lite-sr"><?php echo th('write.experiments.title'); ?></h1>
	<?php if (count($binders) > 4) { ?><p class="write-status"><a class="write-btn" href="#new"><?php echo th('write.experiments.new'); ?></a></p><?php } ?>
	<?php if ($binders) { ?>
	<div class="write-panel">
		<ul class="write-list">
			<?php foreach ($binders as $b) {
				$bits = array(
					t($b['draft'] ? 'editor.settings.avail_none' : ($b['adv']['avail'] === 'private' ? 'editor.settings.avail_private' : 'editor.settings.avail_public')),
					t('write.list.screens', array('n' => $b['screens'])),
					$b['comment'] ? t('write.experiments.comments', array('n' => (int) $b['comment']['n'])) : '',
					t('browse.lite_home.yours_edited', array('date' => nicedatetime((string) $b['adv']['edited'], 'date'))),
				);
				?>
			<li><a class="write-row" href="<?php echo $url('write.php?id=' . $b['id']); ?>"><span class="write-row-main"><b class="write-name"><?php echo $h($b['title']); ?></b><span class="write-via"><?php echo $h(implode(' · ', array_filter($bits))); ?></span></span></a></li>
			<?php } ?>
		</ul>
	</div>
	<?php } ?>
	<h2 id="new"><?php echo $binders ? th('write.experiments.new') : th('browse.home.first_title'); ?></h2>
	<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
	<form class="write-panel write-form" method="post" action="<?php echo $url('write.php'); ?>#new">
		<?php echo choosology_write_token_field(); ?>
		<label for="title"><?php echo th('browse.home.first_name'); ?></label>
		<input type="text" id="title" name="title" maxlength="255" required value="<?php echo $h($title); ?>">
		<fieldset>
			<legend><?php echo th('write.experiments.start_with'); ?></legend>
			<label class="write-radio"><input type="radio" name="structure" value=""<?php echo isset($structures[$start]) ? '' : ' checked'; ?>> <?php echo th('write.experiments.one_screen'); ?></label>
			<?php foreach ($structures as $key => $label) { ?>
			<label class="write-radio"><input type="radio" name="structure" value="<?php echo $h($key); ?>"<?php echo $start === $key ? ' checked' : ''; ?>> <?php echo $h($label); ?></label>
			<?php } ?>
		</fieldset>
		<button type="submit" class="write-btn write-btn--main"><?php echo th('write.experiments.start'); ?></button>
	</form>
	<?php
	choosology_lite_footer();
	exit;
}

/* ---- One story ---- */
$story = choosology_write_open($db, $user, $id);
if ($story === null) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('write.experiments.title')));
	echo '<fieldset class="lite-panel"><legend>' . th('editor.lite_structure.error') . '</legend><p>' . th('editor.error.experiment_not_yours') . '</p><p><a class="lite-btn" href="' . $url('write.php') . '">' . th('write.experiments.title') . '</a></p></fieldset>';
	choosology_lite_footer();
	exit;
}

if ($posted && $error === '') {
	$op = choosology_post('op');
	$at = choosology_post_int('screen');
	if ($op === 'rename') {
		$error = choosology_write_rename($db, $story, $at, choosology_post('name'));
	} elseif ($op === 'undo') {
		$at = (int) ($_SESSION['write_undo'][$story['id']]['screen'] ?? 0);
		$error = choosology_write_undo($db, $story) ? '' : t('write.error_undo');
	} else {
		$error = t('common.invalid_request');
	}
	if ($error === '') {
		header('Location: ' . choosology_write_path($story) . ($at > 0 ? '#s' . $at : ''), true, 303);
		exit;
	}
	$story = choosology_write_open($db, $user, $id);
}

$outline = choosology_write_outline($story);
$empty = count(array_filter($story['screens'], 'choosology_write_is_empty'));
$count = count($story['screens']);
$next = choosology_write_carry_on($story, $outline);
$undo = isset($_GET['removed']) ? ($_SESSION['write_undo'][$story['id']] ?? null) : null;
$reviewing = $story['avail'] !== 'none' && (string) ($story['adv']['review_status'] ?? '') === 'pending' && !empty($story['adv']['review_hold']);

choosology_write_header($trying ? t('editor.try.title') : $story['title'], $trying ? t('write.try.bar') : $story['title'], choosology_write_menu($db, $story, 'screens'), false, 'write_list', choosology_write_path($story));
if ($error === '') {
	choosology_write_guide($db, $story, 'write_list', choosology_write_path($story));
}
?>
<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
<?php if (is_array($undo)) { ?>
<form class="write-note" method="post" action="<?php echo choosology_write_url($story); ?>" role="status">
	<?php echo choosology_write_token_field(); ?>
	<input type="hidden" name="op" value="undo">
	<p><b><?php echo th('write.removed.done', array('screen' => $undo['name'])); ?></b> <?php
		echo th('write.removed.choices', array('n' => count($undo['choices']), 'choice' => (string) ($undo['choices'][0][3] ?? ''))); ?></p>
	<button type="submit" class="write-btn"><?php echo th('write.removed.undo'); ?></button>
</form>
<?php } ?>
<?php if (isset($_GET['saved']) && !$trying) { ?>
<p class="write-note" role="status"><b><?php echo th('write.settings.saved'); ?></b> <?php echo $reviewing ? th($story['avail'] === 'private' ? 'editor.settings.review_held_private' : 'editor.settings.review_held') : ''; ?></p>
	<?php echo choosology_private_link_html($db, $story['adv'], 'lite'); ?>
<?php } ?>
<?php if ($trying) { ?>
<p><?php echo th('write.try.intro'); ?></p>
<?php } else { ?>
<p class="write-small write-status"><?php echo $h(t($story['avail'] === 'none' ? 'editor.settings.avail_none' : ($story['avail'] === 'private' ? 'editor.settings.avail_private' : 'editor.settings.avail_public'))); ?> · <?php
	echo $empty > 0 ? th('write.list.screens_empty', array('n' => $count, 'empty' => $empty)) : th('write.list.screens', array('n' => $count)); ?></p>
<?php } ?>
<?php $suggested = $trying ? array() : choosology_labels_list($story['adv']['labels_suggested'] ?? '');
if ($suggested) { ?>
<p class="write-note"><?php echo th('write.list.suggested', array('n' => count($suggested)), array(
	'link_start' => '<a href="' . $url('story-settings.php?id=' . $id . '#labels') . '">',
	'link_end' => '</a>',
)); ?></p>
<?php } ?>
<?php if ($next > 0) { ?>
<a class="write-btn write-btn--main write-btn--two" href="<?php echo choosology_write_url($story, $next); ?>"><b><?php echo th('write.list.carry_on'); ?></b><span><?php echo th('write.list.carry_on_empty', array('screen' => choosology_write_name($story['screens'][$next]))); ?></span></a>
<?php } ?>
<?php if ($outline['tree'] !== null) { ?>
<h1><?php echo $trying ? th('write.try.count', array('n' => $count, 'max' => choosology_try_screen_cap())) : th('write.list.title'); ?></h1>
<div class="write-panel" id="screens"><?php echo choosology_write_tree_html($story, $outline, 0, true); ?></div>
<?php } ?>
<?php if ($outline['loose']) { ?>
<h2><?php echo $outline['tree'] === null ? th('write.list.no_start') : th('write.list.loose'); ?></h2>
<div class="write-panel"><?php echo choosology_write_loose_html($story, $outline, 0, true); ?></div>
<?php } ?>
<p class="write-small" id="rename_tip" hidden><?php echo th('write.list.rename_tip'); ?></p>
<template id="rename_form">
	<form class="write-rename" method="post" action="<?php echo choosology_write_url($story); ?>">
		<?php echo choosology_write_token_field(); ?>
		<input type="hidden" name="op" value="rename">
		<input type="hidden" name="screen" value="">
		<input type="text" name="name" maxlength="60" required aria-label="<?php echo ta('write.screen.name'); ?>">
		<button type="submit" class="write-btn"><?php echo th('write.screen.save'); ?></button>
		<button type="button" class="write-btn" data-cancel><?php echo th('common.cancel'); ?></button>
	</form>
</template>
<?php if ($trying) { ?>
<h2><?php echo th('write.try.keep'); ?></h2>
<div class="write-panel">
	<p><?php echo th('write.try.keep_text'); ?></p>
	<a class="write-btn" href="<?php echo $url('signup.php'); ?>"><?php echo th('write.try.apply'); ?></a>
</div>
<?php } ?>
<p class="write-small"><?php echo th('write.list.classic', array(), array(
	'link_start' => '<a href="' . $h(choosology_classic_url($trying ? 'try' : 'edit/' . $id)) . '">',
	'link_end' => '</a>',
)); ?></p>
<?php
echo choosology_write_scripts_html();
choosology_lite_footer();
