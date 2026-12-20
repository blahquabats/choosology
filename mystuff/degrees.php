<?php
/**
 * Degrees — earned lab achievements (tied to clipboard checklist + authoring milestones).
 */
require_once("../connect.php");
require_once("../auxfuncs.php");
require_once("../lib/clipboard-helpers.php");

if (empty($_SESSION['user'])) {
	echo "<div class='intabs'><p class='error'>" . th('office.degrees.sign_in') . "</p></div>";
	return;
}

$user = (string) $_SESSION['user'];
choosology_clipboard_ensure_schema($db);
$sessionFlags = array(
	'visited_clipboard' => !empty($_SESSION['clipboard_visited']),
	'visited_results' => !empty($_SESSION['clipboard_results_visited']),
);
choosology_clipboard_sync_checklist($db, $user, $sessionFlags);
$achievements = choosology_user_achievements($db, $user);
$earnedCount = 0;
foreach ($achievements as $a) {
	if (!empty($a['earned_at'])) {
		$earnedCount++;
	}
}
$total = count($achievements);
?>
<div class="intabs ms-degrees-page">
	<div class="ms-degrees-paper">
		<div class="ms-degrees-head">
			<p class="ms-degrees-eyebrow"><?php echo th('office.degrees.eyebrow'); ?> <span class="ms-degrees-eyebrow-tag"><?php echo th('office.degrees.eyebrow_tag'); ?></span></p>
			<h2 class="ms-degrees-title"><?php echo th('office.degrees.title'); ?></h2>
			<p class="ms-degrees-lede"><?php echo th('office.degrees.lede'); ?>
				<?php echo th('office.degrees.count', array('earned' => (int) $earnedCount, 'total' => (int) $total)); ?></p>
		</div>

		<ul class="ms-degrees-list">
			<?php foreach ($achievements as $a) {
				$earned = !empty($a['earned_at']);
				$when = '';
				if ($earned) {
					$ts = strtotime((string) $a['earned_at']);
					$when = $ts > 0 ? date('M j, Y', $ts) : (string) $a['earned_at'];
				}
				?>
			<li class="ms-degrees-item<?php echo $earned ? ' is-earned' : ' is-locked'; ?>">
				<div class="ms-degrees-item-main">
					<span class="ms-degrees-item-label"><?php echo htmlspecialchars($a['label'], ENT_QUOTES, 'UTF-8'); ?></span>
					<span class="ms-degrees-item-blurb"><?php echo htmlspecialchars($a['blurb'], ENT_QUOTES, 'UTF-8'); ?></span>
				</div>
				<div class="ms-degrees-item-meta">
					<span class="ms-degrees-group"><?php
						$groupLabel = $a['group'] === 'authoring' ? t('office.degrees.group_authoring') : ($a['group'] === 'office' ? t('office.degrees.group_office') : (string) $a['group']);
						echo htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8');
					?></span>
					<?php if ($earned) { ?>
					<span class="ms-degrees-earned"><?php echo th('office.degrees.earned', array('date' => $when)); ?></span>
					<?php } else { ?>
					<span class="ms-degrees-locked"><?php echo th('office.degrees.not_yet'); ?></span>
					<?php } ?>
				</div>
			</li>
			<?php } ?>
		</ul>

		<p class="ms-degrees-foot"><?php echo th('office.degrees.tip'); ?></p>
	</div>
</div>
