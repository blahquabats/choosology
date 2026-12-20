<?php
/**
 * My Office — Classic graphical hub (layered room + hotspots).
 */
require_once("../connect.php");
require_once("../auxfuncs.php");
require_once("../lib/office-helpers.php");
require_once("../lib/clipboard-helpers.php");

if (empty($_SESSION['user'])) {
	echo "<div class='intabs'><p class='error'>" . th('office.room.sign_in') . "</p></div>";
	return;
}

$user = (string) $_SESSION['user'];
choosology_office_ensure_schema($db);
$state = choosology_office_state($db, $user);
$layers = $state['layers'];
$pedestals = $state['pedestals'];

function choosology_office_layer_url(array $layers, string $slot): string
{
	$url = $layers[$slot]['asset_url'] ?? '';
	return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
}

/* Hotspots sit on the object they open (positions in style/choosology.css follow the art grid). */
$hotspots = array(
	'experiments' => array(t('office.hotspot.experiments'), t('office.hotspot.experiments')),
	'resources' => array(t('office.hotspot.resources'), t('office.hotspot.resources')),
	'degrees' => array(t('office.hotspot.degrees'), t('office.hotspot.degrees')),
	'results' => array(t('office.hotspot.results'), t('office.hotspot.results_title')),
	'messages' => array(t('office.hotspot.messages'), t('office.hotspot.messages')),
	'ledger' => array(t('office.hotspot.ledger'), t('office.hotspot.ledger')),
	'account' => array(t('office.hotspot.account'), t('office.hotspot.account_title')),
	'trophy' => array(t('office.room.trophy'), t('office.room.trophy')),
);
$officeArt = choosology_office_asset_url('images/office/room__fixtures.png');
$officeDeskProps = choosology_office_asset_url('images/office/room__desk_props.png');
?>
<div class="intabs ms-room-page" id="ms_room_page" data-office-hub="1">
	<div class="ms-room-chrome">
		<div class="ms-room-head">
			<p class="ms-room-eyebrow"><?php echo th('office.room.eyebrow'); ?> <span class="ms-room-eyebrow-tag"><?php echo th('office.room.eyebrow_tag'); ?></span></p>
			<h2 class="ms-room-title"><?php echo th('office.room.title'); ?></h2>
			<p class="ms-room-lede"><?php echo th('office.room.lede'); ?></p>
		</div>
		<div class="ms-room-toolbar" role="toolbar" aria-label="<?php echo ta('office.room.tools_label'); ?>">
			<span class="ms-room-balance" id="ms_room_balance"><?php echo $state['balance_html']; ?></span>
			<button type="button" class="ms-room-btn" id="ms_room_shop" data-office-panel="shop"><?php echo th('office.room.shop'); ?></button>
			<button type="button" class="ms-room-btn" id="ms_room_inventory" data-office-panel="inventory"><?php echo th('office.room.inventory'); ?></button>
			<button type="button" class="ms-room-btn ms-room-btn--accent" id="ms_room_trophy" data-office-panel="trophy"><?php echo th('office.room.trophy'); ?></button>
		</div>
	</div>

	<div class="ms-room-stage-wrap">
		<div class="ms-room-stage" id="ms_room_stage" aria-label="<?php echo ta('office.room.scene_label'); ?>">
			<div class="ms-room-layer ms-room-layer--window" data-slot="window">
				<img src="<?php echo choosology_office_layer_url($layers, 'window'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--wallpaper" data-slot="wallpaper">
				<img src="<?php echo choosology_office_layer_url($layers, 'wallpaper'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--flooring" data-slot="flooring">
				<img src="<?php echo choosology_office_layer_url($layers, 'flooring'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--frame" data-slot="frame">
				<img src="<?php echo choosology_office_layer_url($layers, 'frame'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--fixtures">
				<img src="<?php echo htmlspecialchars($officeArt, ENT_QUOTES, 'UTF-8'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--bookshelf" data-slot="bookshelf">
				<img src="<?php echo choosology_office_layer_url($layers, 'bookshelf'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--corner" data-slot="corner">
				<img src="<?php echo choosology_office_layer_url($layers, 'corner'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--desk" data-slot="desk">
				<img src="<?php echo choosology_office_layer_url($layers, 'desk'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--computer" data-slot="computer">
				<img src="<?php echo choosology_office_layer_url($layers, 'computer'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--desk-props">
				<img src="<?php echo htmlspecialchars($officeDeskProps, ENT_QUOTES, 'UTF-8'); ?>" alt="" draggable="false">
			</div>
			<div class="ms-room-layer ms-room-layer--lighting" data-slot="lighting">
				<img src="<?php echo choosology_office_layer_url($layers, 'lighting'); ?>" alt="" draggable="false">
			</div>

			<?php foreach ($hotspots as $key => $hs) { ?>
			<button type="button" class="ms-room-hotspot ms-room-hotspot--<?php echo $key; ?>" data-hotspot="<?php echo $key; ?>" title="<?php echo htmlspecialchars($hs[1], ENT_QUOTES, 'UTF-8'); ?>"><span class="ms-room-hotspot-label"><?php echo htmlspecialchars($hs[0], ENT_QUOTES, 'UTF-8'); ?></span></button>
			<?php } ?>

			<?php foreach ($pedestals as $ped) {
				$idx = (int) $ped['index'];
				$has = !empty($ped['item_key']);
				$src = htmlspecialchars((string) ($ped['asset_url'] ?? ''), ENT_QUOTES, 'UTF-8');
				$label = htmlspecialchars((string) ($ped['label'] ?? t('office.room.empty_pedestal')), ENT_QUOTES, 'UTF-8');
				?>
			<button type="button" class="ms-room-pedestal ms-room-pedestal--<?php echo $idx; ?><?php echo $has ? ' is-filled' : ''; ?>"
				data-pedestal="<?php echo $idx; ?>" title="<?php echo $label; ?>">
				<?php if ($has) { ?>
				<img src="<?php echo $src; ?>" alt="<?php echo $label; ?>" draggable="false">
				<?php } else { ?>
				<span class="ms-room-pedestal-empty">+</span>
				<?php } ?>
			</button>
			<?php } ?>
		</div>
	</div>

	<div class="ms-room-overlay ms-room-overlay--hidden" id="ms_room_overlay" aria-hidden="true">
		<div class="ms-room-overlay-backdrop" data-office-close="1"></div>
		<div class="ms-room-overlay-panel" role="dialog" aria-modal="true" aria-labelledby="ms_room_overlay_title">
			<div class="ms-room-overlay-head">
				<h3 class="ms-room-overlay-title" id="ms_room_overlay_title"><?php echo th('office.room.panel'); ?></h3>
				<button type="button" class="ms-room-overlay-close" data-office-close="1" aria-label="<?php echo ta('common.close'); ?>">&times;</button>
			</div>
			<div class="ms-room-panel-body" id="ms_room_panel_body"></div>
		</div>
	</div>

	<div class="ms-trophy-view ms-trophy-view--hidden" id="ms_trophy_view" aria-hidden="true">
		<div class="ms-trophy-bar">
			<button type="button" class="ms-room-btn" id="ms_trophy_back"><?php echo th('office.trophy.back'); ?></button>
			<p class="ms-trophy-title"><?php echo th('office.room.trophy'); ?></p>
			<p class="ms-trophy-hint"><?php echo th('office.trophy.hint'); ?></p>
		</div>
		<div class="ms-trophy-scroll" id="ms_trophy_scroll">
			<div class="ms-trophy-strip" id="ms_trophy_strip" style="background-image:url('<?php echo htmlspecialchars((string) $state['trophy_bay_url'], ENT_QUOTES, 'UTF-8'); ?>')"></div>
		</div>
	</div>
</div>

<script>
(function () {
	if (window.ChoosologyOffice && typeof ChoosologyOffice.mount === "function") {
		ChoosologyOffice.mount(document.getElementById("ms_room_page"));
	}
})();
</script>
