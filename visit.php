<?php
/**
 * Another member's office (Classic fragment, #/office/<name>): the room to look at, and nothing in it to open.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/auxfuncs.php';
require_once __DIR__ . '/lib/play-surface.php';
require_once __DIR__ . '/lib/office-helpers.php';

$viewer = (string) ($_SESSION['user'] ?? '');
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$office = $viewer === '' ? null : choosology_office_visit($db, choosology_get('user'), $viewer);
if ($office === null) {
	echo '<div class="author-page"><article class="home-copy-card"><h2 class="home-copy-heading">' . th('office.visit.name') . '</h2><p>' . ($viewer === '' ? th('common.not_signed_in') : th('office.visit.shut')) . '</p></article></div>';
	return;
}
$title = t('office.visit.title', array('name' => $office['name']));
?>
<div class="ms-room-page ms-room-page--visit">
	<div class="ms-room-chrome">
		<h2 class="ms-room-title"><?php echo $h($title); ?></h2>
		<a class="ms-room-btn" href="<?php echo $h(choosology_author_profile_href($office['name'], 'classic')); ?>"><?php echo th('office.visit.profile'); ?></a>
	</div>
	<div class="ms-room-stage-wrap">
		<div class="ms-room-stage" role="group" aria-label="<?php echo $h($title); ?>">
			<?php echo choosology_office_scene_html($office['layers']); ?>
			<?php foreach ($office['shelf'] as $p) {
				if ($p['item_key'] === null) {
					continue;
				}
				$about = array_filter(array($p['label'], $p['level_label'], $p['blurb']), 'strlen'); ?>
			<div class="ms-room-pedestal ms-room-pedestal--<?php echo $p['index']; ?> is-filled">
				<span class="ms-room-pedestal-spot" tabindex="0" role="img" aria-label="<?php echo $h(implode('. ', array_map(static fn(string $s): string => rtrim($s, '.'), $about))); ?>"><img src="<?php echo $h((string) $p['asset_url']); ?>" alt="" draggable="false"></span>
				<?php if (!empty($office['pedestal_art'][(int) $p['level']])) { ?><img class="ms-room-pedestal-stand" src="<?php echo $h((string) $office['pedestal_art'][(int) $p['level']]); ?>" alt="" draggable="false"><?php } ?>
				<div class="ms-room-card" aria-hidden="true"><div class="ms-room-card-box">
					<strong><?php echo $h((string) $p['label']); ?></strong>
					<?php if ($p['level_label'] !== '') { ?><span class="degree-level degree-level--<?php echo (int) $p['level']; ?>"><?php echo $h($p['level_label']); ?></span><?php } ?>
					<?php if ($p['blurb'] !== '') { ?><p><?php echo $h($p['blurb']); ?></p><?php } ?>
				</div></div>
			</div>
			<?php } ?>
		</div>
	</div>
</div>
