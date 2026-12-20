<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/try-draft.php';

if (choosology_try_visitor_is_logged_in()) {
	header('Location: ' . choosology_lite_url('index.php'));
	exit;
}

$editor = choosology_site_url('index.php?stay=1') . '#/try';
$preview = choosology_lite_url('view.php?try=1');
$signup = choosology_lite_url('signup.php');
choosology_lite_header(array('title' => t('editor.try.title'), 'active' => 'home'));
?>
<fieldset class="lite-panel">
	<legend><?php echo th('editor.try.title'); ?></legend>
	<p><?php echo th('editor.try.intro'); ?></p>
	<p><?php echo th('editor.try.how'); ?></p>
	<p><?php echo htmlspecialchars(choosology_try_account_message(), ENT_QUOTES, 'UTF-8'); ?></p>
	<p>
		<a class="lite-btn" href="<?php echo htmlspecialchars($editor, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.try.open_editor'); ?></a>
		<a class="lite-btn" href="<?php echo htmlspecialchars($preview, ENT_QUOTES, 'UTF-8'); ?>"><?php echo th('editor.try.preview'); ?></a>
	</p>
	<p class="lite-muted"><?php echo th('editor.try.keep', array(), array('link_start' => '<a href="' . htmlspecialchars($signup, ENT_QUOTES, 'UTF-8') . '">', 'link_end' => '</a>')); ?></p>
</fieldset>
<?php
choosology_lite_footer();
