<?php
/**
 * "Content and Theme Control": the reader's content label settings. Also takes "Read it" from the notice
 * before a story (op=read), and goes on to that story.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/content-labels.php';

global $db;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$next = 'labels.php?saved=1';
	if (choosology_post('op') === 'read') {
		$id = choosology_post_int('id');
		choosology_labels_read_on($db, $id);
		$next = 'view.php?id=' . $id;
	} else {
		choosology_label_settings_save($db, $_POST);
	}
	header('Location: ' . choosology_lite_url($next), true, 303);
	exit;
}

/* Part of My Account for a member; a visitor has none, and it isn't browsing. */
choosology_lite_header(array('title' => t('labels.settings.title'), 'active' => !empty($_SESSION['user']) ? 'account' : ''));
?>
<fieldset class="lite-panel labels-card">
	<legend><?php echo th('labels.settings.title'); ?></legend>
	<?php echo choosology_label_settings_form_html('lite', choosology_get('saved') === '1'); ?>
</fieldset>
<?php
choosology_lite_footer();
