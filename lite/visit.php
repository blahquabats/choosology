<?php
/**
 * Another member's office in 3.1: the same room to look at, and what is on the shelf in words.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/play-surface.php';
require_once dirname(__DIR__) . '/lib/office-helpers.php';

global $db;

$viewer = (string) ($_SESSION['user'] ?? '');
$name = choosology_get('user');
if ($viewer === '') {
	header('Location: ' . choosology_lite_url('login.php?next=' . rawurlencode('visit.php?user=' . rawurlencode($name))));
	exit;
}
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$office = choosology_office_visit($db, $name, $viewer);
if ($office === null) {
	http_response_code(404);
	choosology_lite_header(array('title' => t('office.visit.name'), 'active' => 'browse'));
	echo '<fieldset class="lite-panel"><legend>' . th('office.visit.name') . '</legend><p>' . th('office.visit.shut') . '</p></fieldset>';
	choosology_lite_footer();
	exit;
}
$title = t('office.visit.title', array('name' => $office['name']));
$shown = array_filter($office['shelf'], static fn(array $p): bool => $p['item_key'] !== null);
choosology_lite_header(array('title' => $title, 'active' => 'browse'));
?>
<fieldset class="lite-panel">
	<legend><?php echo $h($title); ?></legend>
	<div class="lite-room">
		<?php echo choosology_office_scene_html($office['layers']); ?>
		<?php foreach ($shown as $p) { ?>
		<div class="lite-room-trinket lite-room-trinket--<?php echo $p['index']; ?>"><img src="<?php echo $h((string) $p['asset_url']); ?>" alt=""><?php if (!empty($office['pedestal_art'][(int) $p['level']])) { ?><img class="lite-room-stand" src="<?php echo $h((string) $office['pedestal_art'][(int) $p['level']]); ?>" alt=""><?php } ?></div>
		<?php } ?>
	</div>
	<?php if ($shown) { ?>
	<h3 class="author-section-title"><?php echo th('office.visit.shelf'); ?></h3>
	<ul>
		<?php foreach ($shown as $p) { ?>
		<li><strong><?php echo $h((string) $p['label']); ?></strong><?php echo $p['level_label'] !== '' ? ' (' . $h($p['level_label']) . ')' : ''; ?><?php echo $p['blurb'] !== '' ? '<br>' . $h($p['blurb']) : ''; ?></li>
		<?php } ?>
	</ul>
	<?php } ?>
	<p><a class="lite-btn" href="<?php echo $h(choosology_author_profile_href($office['name'], 'lite')); ?>"><?php echo th('office.visit.profile'); ?></a></p>
</fieldset>
<?php
choosology_lite_footer();
