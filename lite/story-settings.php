<?php
/**
 * A story's title, description and who can read it, in Lite. Everything else in Classic's
 * Experiment settings stays as it is (choosology_experiment_settings_save() with $partial).
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/write-helpers.php';
require_once dirname(__DIR__) . '/lib/experiment-save.php';
require_once dirname(__DIR__) . '/lib/label-reports.php';
require_once dirname(__DIR__) . '/lib/restricted-mark.php';
require_once dirname(__DIR__) . '/lib/takedown.php';

global $db;

$user = (string) ($_SESSION['user'] ?? '');
$h = static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$id = choosology_get_int('id');
if ($user === '') {
	header('Location: ' . choosology_lite_url('login.php?next=' . rawurlencode('story-settings.php?id=' . $id)));
	exit;
}
$story = $id > 0 ? choosology_write_open($db, $user, $id) : null;
if ($story === null) {
	header('Location: ' . choosology_lite_url('write.php' . ($id > 0 ? '?id=' . $id : '')));
	exit;
}

$adv = $story['adv'];
$form = array(
	'title' => choosology_plain_text($adv['title']),
	'description' => choosology_plain_text($adv['description']),
	'avail' => $story['avail'] === 'restricted' ? 'public' : $story['avail'],
	'labels_stated' => choosology_labels_stated($adv['labels_stated']),
);
$labels = choosology_labels_list($adv['content_labels']);
$error = '';
$check = null;
$declined = false;
$newLink = false;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	foreach (array_keys($form) as $field) {
		$form[$field] = choosology_post($field);
	}
	$labels = choosology_labels_list($_POST['content_labels'] ?? array());
	if (!hash_equals(choosology_write_token(), choosology_post('token'))) {
		$error = t('write.error_expired');
	} elseif (strncmp(choosology_post('op'), 'decline:', 8) === 0) {
		$declined = choosology_label_report_decline($db, $user, $id, substr(choosology_post('op'), 8));
	} elseif (choosology_post('op') === 'rereview') {
		/* Like declining a label: what they were typing stays in the form. */
		if (choosology_rereview_request($db, $user, $id)) {
			$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
		}
	} elseif (choosology_post('op') === 'newlink') {
		$newLink = choosology_private_link_reset($db, $user, $id);
		$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ?', array($id));
	} elseif (choosology_post('op') !== 'back') {
		$data = $form + array('check_ack' => choosology_post('check_ack'), 'content_labels' => $labels);
		$saved = choosology_experiment_settings_save($db, $user, $id, $data, true);
		if ($saved['ok']) {
			header('Location: ' . choosology_write_path($story, 0, '&saved=1'), true, 303);
			exit;
		}
		$check = $saved['check'] ?? null;
		$error = $check === null ? (string) $saved['error'] : '';
	}
}

$action = $h(choosology_lite_url('story-settings.php?id=' . $id));
choosology_write_header(t('write.settings.title'), $story['title'], choosology_write_menu($db, $story, 'settings'));

if ($check !== null) {
	?>
<h1><?php echo th('editor.publish_check.title'); ?></h1>
<form class="write-form" method="post" action="<?php echo $action; ?>">
	<?php echo choosology_write_token_field(); ?>
	<?php foreach ($form as $field => $value) { ?><input type="hidden" name="<?php echo $field; ?>" value="<?php echo $h($value); ?>"><?php } ?>
	<?php foreach ($labels as $label) { ?><input type="hidden" name="content_labels[]" value="<?php echo $h($label); ?>"><?php } ?>
	<input type="hidden" name="check_ack" value="<?php echo $h($check['fingerprint']); ?>">
	<div class="write-note write-check">
		<p><?php echo th('editor.publish_check.intro'); ?></p>
		<?php echo choosology_write_check_html($story, $check['findings']); ?>
	</div>
	<div class="write-pair">
		<button type="submit" class="write-btn write-btn--main" name="op" value="back"><?php echo th('editor.publish_check.back'); ?></button>
		<button type="submit" class="write-btn" name="op" value="save"><?php echo th('editor.publish_check.publish'); ?></button>
	</div>
</form>
	<?php
	choosology_lite_footer();
	exit;
}
$options = array(
	'none' => array(t('editor.settings.avail_none'), t('editor.settings.avail_none_hint')),
	'private' => array(t('editor.settings.avail_private'), t('editor.settings.avail_private_hint')),
	'public' => array(t('editor.settings.avail_public'), t('editor.settings.avail_public_hint')),
);
?>
<h1><?php echo th('write.settings.title'); ?></h1>
<?php if ($error !== '') { ?><p class="write-note write-note--error" role="alert"><?php echo $h($error); ?></p><?php } ?>
<form class="write-form write-settings" method="post" action="<?php echo $action; ?>">
	<?php echo choosology_write_token_field(); ?>
	<?php /* What Enter presses: the form's first button, and others come before Save. */ ?>
	<button type="submit" name="op" value="save" class="write-enter" tabindex="-1" aria-hidden="true"></button>
	<div class="write-panel">
		<label for="title"><?php echo th('editor.settings.title_label'); ?></label>
		<input type="text" id="title" name="title" maxlength="255" required value="<?php echo $h($form['title']); ?>">
		<label for="description"><?php echo th('editor.settings.description'); ?></label>
		<textarea id="description" name="description" rows="4" maxlength="275"><?php echo $h($form['description']); ?></textarea>
		<p class="write-small"><?php echo th('editor.settings.description_hint'); ?></p>
	</div>
	<fieldset class="write-who">
		<legend><?php echo th('editor.settings.who'); ?></legend>
		<div class="write-panel">
			<?php foreach ($options as $value => [$label, $hint]) { ?>
			<label class="write-radio"><input type="radio" name="avail" value="<?php echo $value; ?>"<?php echo $form['avail'] === $value ? ' checked' : ''; ?>> <span><?php echo $h($label); ?><small><?php echo $h($hint); ?></small></span></label>
			<?php } ?>
			<?php echo ($newLink ? '<p class="write-note" role="status">' . th('editor.settings.new_link_done') . '</p>' : '') . choosology_private_link_html($db, $adv, 'lite', true) . choosology_takedown_note_html($adv, 'lite') . choosology_restricted_note_html($adv, 'lite'); ?>
			<?php if (($listedNote = choosology_listed_note_key($adv)) !== '') { ?><p class="write-small write-listed"><?php echo th($listedNote); ?></p><?php } ?>
		</div>
	</fieldset>
	<fieldset class="write-who write-labels" id="labels">
		<legend><?php echo th('labels.author.legend'); ?></legend>
		<div class="write-panel">
			<?php
			$reports = choosology_label_reports($db, $id);
			if ($declined) { ?><p class="write-note" role="status"><?php echo th('labels.author.declined'); ?></p><?php }
			echo choosology_label_suggestions_html($reports, array_map('choosology_write_name', $story['screens']), 'lite');
			echo choosology_labels_author_fields_html($labels, $form['labels_stated'], array('check' => 'write-radio', 'hint' => 'write-small', 'checks' => 'write-label-list'), (string) $adv['labels_by'] !== '', array_keys(array_filter($reports, static fn(array $r): bool => $r['state'] === 'upheld'))); ?>
		</div>
	</fieldset>
	<button type="submit" class="write-btn write-btn--main write-save" name="op" value="save"><span class="write-save-plain"><?php echo th('write.screen.save'); ?></span><span class="write-save-publish"><?php echo th('write.settings.save_publish'); ?></span></button>
	<p class="write-small"><?php echo th('write.settings.classic', array(), array(
		'link_start' => '<a href="' . $h(choosology_classic_url('edit/' . $id)) . '">',
		'link_end' => '</a>',
	)); ?></p>
</form>
<?php
choosology_lite_footer();
