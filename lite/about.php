<?php
require_once __DIR__ . '/_bootstrap.php';
choosology_lite_bootstrap();
require_once dirname(__DIR__) . '/lib/about-content.php';
require_once dirname(__DIR__) . '/lib/datascrip-helpers.php';

choosology_lite_header(array('title' => t('pages.about.title'), 'active' => 'home'));
?>
<div class="about-page">
<fieldset class="lite-panel about-inset">
	<legend id="about-intro-heading"><?php echo th('pages.about.how_heading'); ?></legend>
	<p><?php echo htmlspecialchars(choosology_about_lead(), ENT_QUOTES, 'UTF-8'); ?></p>
</fieldset>
<div class="about-shots about-inset">
	<?php foreach (choosology_about_shots() as $shot) {
		$src = htmlspecialchars(choosology_site_url($shot['src']), ENT_QUOTES, 'UTF-8');
	?>
	<figure class="about-shot">
		<figcaption><?php echo htmlspecialchars($shot['caption'], ENT_QUOTES, 'UTF-8'); ?></figcaption>
		<img src="<?php echo $src; ?>" alt="<?php echo htmlspecialchars($shot['alt'], ENT_QUOTES, 'UTF-8'); ?>">
	</figure>
	<?php } ?>
</div>
<div class="about-pair about-inset">
<section class="browse-section browse-section--intro" aria-labelledby="about-experience-heading">
	<h2 class="browse-section-heading" id="about-experience-heading"><span class="browse-section-num" aria-hidden="true">02</span> <?php echo th('pages.about.experience_heading'); ?></h2>
	<div class="news-archive-results">
		<?php foreach (choosology_about_experience() as $i => $note) { ?>
		<article class="news-card">
			<span class="news-card-title"><?php echo sprintf('%02d', $i + 1); ?></span>
			<span class="news-card-excerpt"><?php echo $note['html']; ?></span>
			<?php if ($note['src'] === '') { ?>
			<div class="about-slice about-slice--empty" role="img" aria-label="<?php echo htmlspecialchars($note['alt'], ENT_QUOTES, 'UTF-8'); ?>"></div>
			<?php } else { ?>
			<img class="about-slice" src="<?php echo htmlspecialchars(choosology_site_url($note['src']), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($note['alt'], ENT_QUOTES, 'UTF-8'); ?>">
			<?php } ?>
		</article>
		<?php } ?>
	</div>
</section>
<section class="browse-section browse-section--intro" aria-labelledby="about-running-heading">
	<h2 class="browse-section-heading" id="about-running-heading"><span class="browse-section-num" aria-hidden="true">03</span> <?php echo th('pages.about.running_heading'); ?></h2>
	<div class="news-archive-results">
		<?php $stepNum = 1; foreach (choosology_about_running() as $step) { ?>
		<article class="news-card">
			<span class="news-card-title"><?php echo sprintf('%02d', $stepNum); ?></span>
			<span class="news-card-excerpt"><?php echo htmlspecialchars($step, ENT_QUOTES, 'UTF-8'); ?></span>
			<div class="about-slice about-slice--empty" role="img" aria-label="<?php echo ta('pages.about.screenshot_missing'); ?>"></div>
		</article>
		<?php $stepNum++; } ?>
	</div>
</section>
</div>
<section class="browse-section browse-section--intro about-inset" aria-labelledby="about-faq-heading">
	<h2 class="browse-section-heading" id="about-faq-heading"><span class="browse-section-num" aria-hidden="true">04</span> <?php echo htmlspecialchars(choosology_about_faq_heading(), ENT_QUOTES, 'UTF-8'); ?></h2>
	<div class="news-archive-results">
		<?php foreach (choosology_about_faq(choosology_lite_url('terms.php')) as $item) { ?>
		<article class="news-card about-faq-card">
			<span class="news-card-title"><?php echo htmlspecialchars($item['q'], ENT_QUOTES, 'UTF-8'); ?></span>
			<span class="news-card-excerpt"><?php echo $item['a_html']; ?></span>
		</article>
		<?php } ?>
	</div>
</section>
</div>
<?php
choosology_lite_footer();
