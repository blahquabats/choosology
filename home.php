<?php
require_once("connect.php");
require_once("auxfuncs.php");
require_once("labfeed.php");

$recentFeed = choosology_build_recent_feed($db, 5);

/* DISTINCT + explicit adv columns only: SELECT * from JOIN can overwrite advs.description with another table's column in mysqli_fetch_assoc */
if (!function_exists('choosology_adventure_discovery_sql')) {
	require_once __DIR__ . '/lib/adventure-review-helpers.php';
}
$res = choosology_newly_featured_adventures($db, 10);
?>
<div class="home-splash">
    <section class="home-hero" aria-labelledby="home-hero-title">
        <div class="home-hero-lockup">
            <img class="home-hero-logo" src="images/logo_horizontal.png" alt="<?php echo ta('browse.home.logo_alt'); ?>">
            <div class="home-hero-copy">
                <p class="home-hero-eyebrow"><?php echo th('browse.home.eyebrow'); ?></p>
                <h1 id="home-hero-title" class="home-hero-title"><?php echo th('browse.home.title'); ?></h1>
            </div>
        </div>
    </section>

    <section class="home-main-grid" aria-label="<?php echo ta('browse.home.sections_label'); ?>">
        <article class="home-copy-card home-copy-card--intro" aria-labelledby="home-copy-01-heading">
            <span class="home-copy-code" aria-hidden="true">01</span>
            <h2 id="home-copy-01-heading" class="home-visually-hidden"><?php echo th('browse.home.about_heading'); ?></h2>
            <p>
                <?php echo th('browse.home.intro', array(), array('choosologists' => choosology_hint('choosologists', th('browse.home.choosologists')))); ?>
                <?php if (empty($_SESSION['user'])) {
                    echo th('browse.home.intro_visitor', array(), array(
                        'link_start' => '<a href="#/signin">',
                        'link_end' => '</a>',
                        'experiments' => choosology_hint('experiments', th('browse.home.experiments_word')),
                    ));
                } else {
                    echo th('browse.home.intro_member', array(), array('link_start' => '<a href="#/mystuff">', 'link_end' => '</a>'));
                } ?>
            </p>
            <div class="home-copy-actions">
                <a class="home-copy-action" href="#/browse"><?php echo th('browse.home.browse'); ?></a>
                <a class="home-copy-action" href="#/news"><?php echo th('browse.home.news'); ?></a>
                <a class="home-copy-action" href="#/about"><?php echo th('browse.home.about'); ?></a>
                <?php if (empty($_SESSION['user'])) { ?>
                <a class="home-copy-action" href="#/try"><?php echo th('browse.home.try'); ?></a>
                <?php } ?>
            </div>
        </article>

        <article class="home-copy-card home-copy-card--featured">
            <span class="home-copy-code" aria-hidden="true">02</span>
            <h2 class="home-copy-heading"><?php echo th('browse.home.featured'); ?></h2>
            <div class="intabs home-featured-mount" id="featadvs">
                <div class="featuredslides">
                    <?php if (is_array($res) && count($res) > 0) { ?>
                    <button type="button" class="slidenav slidenav-left cycle-prev" aria-label="<?php echo ta('browse.home.featured_prev'); ?>"></button>
                    <div class="featuredslides-cycle">
                    <?php
                        foreach (choosology_story_cards_by_id($db, array_column($res, 'aid'), (string) $name) as $card) {
                            echo buildAdvFlag($card, $name);
                        }
                    ?>
                    </div>
                    <button type="button" class="slidenav slidenav-right cycle-next" aria-label="<?php echo ta('browse.home.featured_next'); ?>"></button>
                    <?php } elseif (is_array($res)) { ?>
                    <p class="home-no-featured"><?php echo th('browse.home.featured_none'); ?></p>
                    <?php } else {
                        echo $res;
                    } ?>
                </div>
            </div>
        </article>

        <article class="home-copy-card home-copy-card--feed">
            <span class="home-copy-code" aria-hidden="true">03</span>
            <h2 class="home-copy-heading"><?php echo th('browse.home.updates'); ?></h2>
            <?php if (count($recentFeed) === 0) { ?>
                <p class="home-feed-empty"><?php echo th('browse.home.updates_none'); ?></p>
            <?php } else { ?>
                <div class="lab-feed-list lab-feed-list--home">
                    <?php
                    foreach ($recentFeed as $item) {
                        choosology_echo_feed_item($item);
                    }
                    ?>
                </div>
                <div class="home-copy-actions">
                    <a class="home-copy-action" href="#/news"><?php echo th('browse.home.all_notes'); ?></a>
                </div>
            <?php } ?>
        </article>
    </section>
</div>

<script>
    /* Size the featured card to the tallest slide so notes are not clipped.
       Recent Updates stretches with that row. Very small viewports may still scroll. */
    function fitFeaturedSlides() {
        var $cyc = $(".featuredslides-cycle");
        var $slides = $cyc.children(".slidefolder");
        if (!$cyc.length || !$slides.length) {
            return;
        }
        var maxH = 0;
        $slides.each(function () {
            var el = this;
            var prevDisplay = el.style.display;
            var prevVis = el.style.visibility;
            el.style.display = "block";
            el.style.visibility = "hidden";
            el.style.height = "auto";
            el.style.maxHeight = "none";
            /* offsetHeight is the border-box size; scrollHeight is short by the border under border-box. */
            maxH = Math.max(maxH, Math.ceil(el.offsetHeight));
            el.style.display = prevDisplay;
            el.style.visibility = prevVis;
        });
        if (!maxH) {
            return;
        }
        var tiny = window.matchMedia("(max-width: 560px), (max-height: 520px)").matches;
        var cap = Math.max(220, Math.round(window.innerHeight * 0.7));
        var viewH = (tiny && maxH > cap) ? cap : maxH;
        $cyc.css({
            height: viewH + "px",
            maxHeight: tiny ? cap + "px" : "none",
            overflowY: (tiny && maxH > cap) ? "auto" : "hidden"
        });
        $slides.css({ height: maxH + "px", maxHeight: "none" });
    }
    fitFeaturedSlides();

    $(document).ready(function(){
        fitFeaturedSlides();

        /* Cycle 3.x uses slideExpr, not "slides"; prev/next must be outside the cycle root or they become slides */
        var $cyc = $(".featuredslides-cycle");
        var slideCount = $cyc.children(".slidefolder").length;
        if ($cyc.length && slideCount >= 2) {
            $cyc.cycle({
                speed: 400,
                manualSpeed: 300,
                timeout: 8000,
                fx: "fade",
                sync: 0,
                pauseOnHover: false,
                prev: ".featuredslides .cycle-prev",
                next: ".featuredslides .cycle-next",
                containerResize: 0,
                slideResize: 0,
                fit: 0
            });
            fitFeaturedSlides();
            /* pauseOnHover on the cycle root unpauses when the pointer moves to the
               sibling prev/next buttons; pause the whole slideshow chrome instead. */
            $(".featuredslides").on("mouseenter", function() {
                $cyc.cycle("pause");
            }).on("mouseleave", function() {
                $cyc.cycle("resume");
            });
        } else if (slideCount === 1) {
            $(".featuredslides .cycle-prev, .featuredslides .cycle-next").hide();
            fitFeaturedSlides();
        }

        var featuredResizeTimer;
        $(window).off("resize.featuredSlides").on("resize.featuredSlides", function () {
            clearTimeout(featuredResizeTimer);
            featuredResizeTimer = setTimeout(fitFeaturedSlides, 80);
        });
    });
</script>
