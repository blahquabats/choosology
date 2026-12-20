<?php
require_once __DIR__ . '/connect.php';
require_once __DIR__ . '/lib/legal-pages.php';
$page = choosology_privacy_page('#/terms');
?>
<div class="about-page">
    <article class="home-copy-card home-copy-card--intro legal-copy">
        <h2 class="home-copy-heading"><?php echo htmlspecialchars($page['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
        <?php echo $page['html']; ?>
    </article>
</div>
