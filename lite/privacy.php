<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/legal-pages.php';
$page = choosology_privacy_page(choosology_lite_url('terms.php'));
choosology_lite_header(array('title' => $page['title'], 'active' => 'home'));
?>
<fieldset class="lite-panel legal-copy">
	<legend><?php echo htmlspecialchars($page['title'], ENT_QUOTES, 'UTF-8'); ?></legend>
	<?php echo $page['html']; ?>
</fieldset>
<?php
choosology_lite_footer();
