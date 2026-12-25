<?php
require_once("connect.php");
require_once("auxfuncs.php");

?>
<div id="wholepage" class="browse-program">
	<div class="browse-program-head">
		<div class="browse-program-head-inner">
			<p class="browse-program-eyebrow"><?php echo th('browse.browse.eyebrow'); ?> <span class="browse-program-eyebrow-tag"><?php echo th('browse.browse.eyebrow_tag'); ?></span></p>
			<h2 class="browse-program-title"><?php echo th('browse.browse.title', array(), array('experiments' => choosology_hint('experiments', th('browse.home.experiments_word')))); ?></h2>
		</div>
	</div>

	<div class="browse-program-body">
		<section class="browse-section browse-section--intro" aria-labelledby="browse-intro-heading">
			<h3 class="browse-section-heading" id="browse-intro-heading"><span class="browse-section-num" aria-hidden="true">01</span> <?php echo th('browse.browse.participate'); ?></h3>
			<div class="browse-intro">
				<p><?php echo th('browse.browse.intro'); ?></p>
				<p><?php echo th('browse.browse.intro_2'); ?></p>
			</div>
		</section>

		<section class="browse-section browse-section--catalog" aria-labelledby="browse-catalog-heading">
			<h3 class="browse-section-heading" id="browse-catalog-heading"><span class="browse-section-num" aria-hidden="true">02</span> <?php echo th('browse.browse.catalog'); ?></h3>
			<form id="browse_search" class="browse-controls" role="search">
				<div class="browse-control browse-control--search">
					<label class="browse-label" for="experimentsearch"><?php echo th('browse.browse.title_contains'); ?></label>
					<div class="browse-search-row">
						<div class="browse-search-field">
							<span class="browse-search-icon" aria-hidden="true"><?php echo icon("search"); ?></span>
							<input type="search" id="experimentsearch" class="browse-input" maxlength="100" placeholder="<?php echo ta('browse.browse.quick_placeholder'); ?>" autocomplete="off" />
							<div id="results" class="browse-live-results"></div>
						</div>
						<button type="submit" class="browse-btn"><?php echo th('browse.browse.search'); ?></button>
					</div>
				</div>
				<div class="browse-control browse-control--preset">
					<label class="browse-label" for="viewselect"><?php echo th('browse.browse.preset'); ?></label>
					<select id="viewselect" class="browse-select" name="viewselect">
						<option value="gs"><?php echo th('browse.browse.preset_gs'); ?></option>
						<option value="tr"><?php echo th('browse.browse.preset_tr'); ?></option>
						<option value="rp"><?php echo th('browse.browse.preset_rp'); ?></option>
						<option value="re"><?php echo th('browse.browse.preset_re'); ?></option>
						<option value="fa"><?php echo th('browse.browse.preset_fa'); ?></option>
						<?php /* Only shown while a search is on. */ ?>
						<option value="as" hidden><?php echo th('browse.browse.preset_search'); ?></option>
					</select>
				</div>
			</form>
			<?php echo choosology_labels_browse_line_html($db, 'classic'); ?>
		</section>

		<div id="otherexperiments" class="browse-results">
			<div id="oecont" class="browse-oecont browse-oecont--triptych">
				<div id="browse-column-toolbar" class="browse-column-toolbar" aria-hidden="true"></div>
				<?php
				echo "<div class='advcolumn'></div>";
				echo "<div class='advcolumn'></div>";
				echo "<div class='advcolumn'></div>";
				?>
			</div>
		</div>

		<div id="searchloading" class="browse-loading" aria-live="polite"><?php echo th('browse.browse.loading'); ?></div>
	</div>
</div>
<script>
	ChoosologyBrowse.init();
</script>
