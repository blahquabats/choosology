<?php
/**
 * "Content and Theme Control": the reader's content label settings (Classic, #/labels). Lite: lite/labels.php.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/lib/content-labels.php';
?>
<div class="about-page">
	<article class="home-copy-card home-copy-card--intro labels-card">
		<h2 class="home-copy-heading"><?php echo th('labels.settings.title'); ?></h2>
		<?php echo choosology_label_settings_form_html('classic'); ?>
	</article>
</div>
