<?php
/**
 * A member's profile, for other members (Lite). Not the My Information editor.
 */
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/play-surface.php';
require_once dirname(__DIR__) . '/lib/member-card.php';

global $db;

$name = choosology_get('user');
if (!choosology_profiles_open()) {
	header('Location: ' . choosology_lite_url('login.php?next=' . rawurlencode('author.php?user=' . rawurlencode($name))));
	exit;
}
$profile = choosology_author_public_profile($db, $name);

if ($profile === null) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('browse.author.profile'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('browse.author.profile') . '</legend><p>' . th('browse.author.unknown') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}

$picUrl = '';
if ($profile['pic_id'] > 0 && function_exists('getPicUrl')) {
	$picUrl = getPicUrl($profile['pic_id'], true);
}
$safeName = htmlspecialchars($profile['name'], ENT_QUOTES, 'UTF-8');
$followHtml = choosology_follow_button_html($db, (string) ($_SESSION['user'] ?? ''), $profile['name'], 'lite', '', 'author.php?user=' . rawurlencode($profile['name']))
	. choosology_visit_office_html($profile, 'lite');

choosology_lite_header(array('title' => $profile['name'], 'active' => 'browse'));
?>
<fieldset class="lite-panel author-card author-card--badge">
	<legend><?php echo $safeName; ?></legend>
	<?php echo choosology_author_badge_html($profile, $picUrl, 'lite', $followHtml); ?>
	<div class="author-file">
		<h3 class="author-section-title"><?php echo th('browse.author.notes'); ?></h3>
		<div class="author-bio">
			<?php if ($profile['about_html'] !== '') {
				echo $profile['about_html'];
			} else { ?>
				<p class="lite-muted"><?php echo th('browse.author.no_bio'); ?></p>
			<?php } ?>
		</div>
	</div>
	<?php $cards = choosology_author_experiment_cards_html($profile, 'lite'); ?>
	<?php if ($cards !== '') { ?>
	<h3 class="author-section-title"><?php echo th('browse.author.published'); ?></h3>
	<?php echo $cards; ?>
	<?php } ?>
</fieldset>
<?php
choosology_lite_footer();
