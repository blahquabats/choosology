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
choosology_degree_sync($db, $user);
$achievements = choosology_user_achievements($db, $user, true);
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
					$ts = strtotime((string) $a['level_at']);
					$when = $ts > 0 ? date('M j, Y', $ts) : (string) $a['level_at'];
				}
				?>
			<li class="ms-degrees-item<?php echo $earned ? ' is-earned' : ' is-locked'; ?>">
				<div class="ms-degrees-item-main">
					<span class="ms-degrees-item-label"><?php echo htmlspecialchars($a['label'], ENT_QUOTES, 'UTF-8'); ?></span>
					<span class="ms-degrees-item-blurb"><?php echo htmlspecialchars($a['blurb'] . ($a['raised'] !== '' ? ' ' . $a['raised'] : ''), ENT_QUOTES, 'UTF-8'); ?></span>
					<?php if ($a['levels']) { ?>
					<ol class="ms-degrees-levels" aria-label="<?php echo ta('office.level.steps_label'); ?>">
						<?php foreach ($a['levels'] as $step) {
							$reached = $step['level'] <= $a['level'];
							$tip = $reached || $step['requirement'] === ''
								? ($reached ? t('office.level.reached', array('level' => $step['label'])) : $step['label'])
								: t('office.level.ahead', array('level' => $step['label'], 'requirement' => $step['requirement']));
							?>
						<li class="degree-level degree-level--<?php echo $reached ? (int) $step['level'] : 'ahead'; ?>" title="<?php echo htmlspecialchars($tip, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($tip, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($step['label'], ENT_QUOTES, 'UTF-8'); ?></li>
						<?php } ?>
					</ol>
					<?php } ?>
					<?php if ($a['next'] !== '') { ?>
					<span class="ms-degrees-next"><?php echo htmlspecialchars($a['next'], ENT_QUOTES, 'UTF-8'); ?></span>
					<?php } ?>
				</div>
				<div class="ms-degrees-item-meta">
					<span class="ms-degrees-group"><?php
						$groupLabel = $a['group'] === 'authoring' ? t('office.degrees.group_authoring') : ($a['group'] === 'office' ? t('office.degrees.group_office') : ($a['group'] === 'reading' ? t('office.degrees.group_reading') : (string) $a['group']));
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
