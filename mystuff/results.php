<?php
/**
 * Experiment Results — detailed metrics (opened from My Office wall-chart hotspot).
 * Personal clipboard lives in the floating overlay (Clip button).
 */
require_once("../connect.php");
require_once("../auxfuncs.php");
require_once("../lib/clipboard-helpers.php");

if (empty($_SESSION['user'])) {
	echo "<div class='intabs'><p class='error'>" . th('office.room.sign_in') . "</p></div>";
	return;
}

$user = (string) $_SESSION['user'];
choosology_clipboard_ensure_schema($db);

$_SESSION['clipboard_results_visited'] = 1;
choosology_award_achievement($db, $user, 'results_analyst');
choosology_clipboard_set_checklist_flag($db, $user, 'review_results', 'completed', 1);
choosology_clipboard_sync_checklist($db, $user, array(
	'visited_clipboard' => !empty($_SESSION['clipboard_visited']),
	'visited_results' => true,
));

$metrics = choosology_clipboard_experiment_metrics($db, $user);
$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$availFilter = isset($_GET['avail']) ? trim((string) $_GET['avail']) : '';
if ($availFilter !== '' && !in_array($availFilter, array('public', 'private', 'none', 'all'), true)) {
	$availFilter = '';
}

$filtered = array();
foreach ($metrics as $m) {
	if ($availFilter !== '' && (string) ($m['avail'] ?? '') !== $availFilter) {
		continue;
	}
	if ($q !== '') {
		$hay = strtolower((string) ($m['title'] ?? ''));
		if (strpos($hay, strtolower($q)) === false) {
			continue;
		}
	}
	$filtered[] = $m;
}
?>
<div class="intabs ms-office-page" data-office-panel="results">
	<div class="ms-office-paper">
		<div class="ms-office-head">
			<p class="ms-office-eyebrow"><?php echo th('office.results.eyebrow'); ?> <span class="ms-office-eyebrow-tag"><?php echo th('office.results.eyebrow_tag'); ?></span></p>
			<h2 class="ms-office-title"><?php echo th('office.results.title'); ?></h2>
			<p class="ms-office-lede"><?php echo th('office.results.lede', array(), array('clipboard' => '<button type="button" class="ms-office-linkish" id="ms_office_open_clipboard">' . th('office.results.clipboard') . '</button>')); ?></p>
		</div>

		<form class="ms-office-filters" id="ms_office_filters" onsubmit="return false;">
			<label class="ms-office-filter">
				<span><?php echo th('office.results.search'); ?></span>
				<input type="search" id="ms_office_q" class="ms-office-input" value="<?php echo htmlspecialchars($q, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo ta('office.results.search_placeholder'); ?>" autocomplete="off">
			</label>
			<label class="ms-office-filter">
				<span><?php echo th('office.results.availability'); ?></span>
				<select id="ms_office_avail" class="ms-office-input">
					<option value=""><?php echo th('office.results.any'); ?></option>
					<option value="public"<?php echo $availFilter === 'public' ? ' selected' : ''; ?>><?php echo th('office.results.status_public'); ?></option>
					<option value="private"<?php echo $availFilter === 'private' ? ' selected' : ''; ?>><?php echo th('office.results.status_private'); ?></option>
					<option value="none"<?php echo $availFilter === 'none' ? ' selected' : ''; ?>><?php echo th('office.results.status_none'); ?></option>
					<option value="all"<?php echo $availFilter === 'all' ? ' selected' : ''; ?>><?php echo th('office.results.all'); ?></option>
				</select>
			</label>
			<button type="button" class="ms-office-btn" id="ms_office_filter_apply"><?php echo th('office.results.apply'); ?></button>
		</form>

		<section class="ms-office-card" aria-labelledby="ms-office-results-h">
			<h3 id="ms-office-results-h"><?php echo th('office.results.metrics_title'); ?></h3>
			<p class="ms-office-hint"><?php echo th('office.results.metrics_hint'); ?></p>
			<?php if (count($filtered) === 0) { ?>
			<p class="ms-office-empty"><?php echo th(count($metrics) === 0 ? 'office.results.none' : 'office.results.no_match'); ?></p>
			<?php } else { ?>
			<div class="ms-office-metrics-wrap">
				<table class="ms-office-metrics">
					<thead>
						<tr>
							<th scope="col"><?php echo th('office.results.col_experiment'); ?></th>
							<th scope="col"><?php echo th('office.results.col_status'); ?></th>
							<th scope="col"><?php echo th('office.results.col_plays'); ?></th>
							<th scope="col"><?php echo th('office.results.col_comments'); ?></th>
							<th scope="col"><?php echo th('office.results.col_ratings'); ?></th>
							<th scope="col"><?php echo th('office.results.col_avg'); ?></th>
							<th scope="col"><?php echo th('office.results.col_endings'); ?></th>
							<th scope="col"><?php echo th('office.results.col_screens'); ?></th>
							<th scope="col"><?php echo th('office.results.col_last_played'); ?></th>
							<th scope="col"><?php echo th('office.results.col_links'); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($filtered as $m) {
						$title = htmlspecialchars(strip_tags(html_entity_decode((string) $m['title'])), ENT_QUOTES, 'UTF-8');
						$availRaw = (string) $m['avail'];
						$availLabels = array(
							'public' => t('office.results.status_public'),
							'restricted' => t('office.results.status_restricted'),
							'private' => t('office.results.status_private'),
							'none' => t('office.results.status_none'),
						);
						$avail = htmlspecialchars($availLabels[$availRaw] ?? $availRaw, ENT_QUOTES, 'UTF-8');
						$id = (int) $m['id'];
						$lastPlayed = '';
						if (!empty($m['last_played'])) {
							$ts = strtotime((string) $m['last_played']);
							$lastPlayed = $ts > 0 ? date('M j, Y', $ts) : htmlspecialchars((string) $m['last_played'], ENT_QUOTES, 'UTF-8');
						}
						?>
						<tr>
							<td><?php echo $title; ?></td>
							<td><?php echo $avail; ?></td>
							<td><?php echo (int) $m['play_starts']; ?></td>
							<td><?php echo (int) $m['comments']; ?></td>
							<td><?php echo (int) $m['rating_count']; ?></td>
							<td><?php echo htmlspecialchars((string) $m['rating'], ENT_QUOTES, 'UTF-8'); ?></td>
							<td><?php echo (int) $m['ending_finds']; ?></td>
							<td><?php echo (int) $m['screens']; ?></td>
							<td><?php echo $lastPlayed !== '' ? $lastPlayed : '—'; ?></td>
							<td class="ms-office-metrics-links">
								<a class="ms-office-link" href="#/view/<?php echo $id; ?>"><?php echo th('office.results.view'); ?></a>
								<a class="ms-office-link" href="#/edit/<?php echo $id; ?>"><?php echo th('office.results.edit'); ?></a>
							</td>
						</tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
			<?php } ?>
		</section>
	</div>
</div>

<script>
(function ($) {
	function reloadOffice() {
		var q = ($("#ms_office_q").val() || "").trim();
		var avail = $("#ms_office_avail").val() || "";
		var url = "mystuff/results.php";
		if (q) url += "?q=" + encodeURIComponent(q);
		if (avail) url += (q ? "&" : "?") + "avail=" + encodeURIComponent(avail);
		var $host = $(".ms-office-page").closest(".ms-room-panel-body");
		if (!$host.length) {
			$host = $(".ms-office-page").closest(".ui-tabs-panel");
		}
		if ($host.length) {
			$host.load(url);
		} else if (window.ChoosologyOffice && typeof ChoosologyOffice.openHotspot === "function") {
			ChoosologyOffice.openHotspot("results");
		} else {
			window.location.hash = "#/mystuff/results";
		}
	}
	$("#ms_office_filter_apply").off("click").on("click", reloadOffice);
	$("#ms_office_q").off("keypress").on("keypress", function (e) {
		if (e.which === 13) {
			e.preventDefault();
			reloadOffice();
		}
	});
	$("#ms_office_open_clipboard").off("click").on("click", function (e) {
		e.preventDefault();
		if (window.ChoosologyClipboard && typeof ChoosologyClipboard.open === "function") {
			ChoosologyClipboard.open({ auto: false });
		}
	});
})(jQuery);
</script>
