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
            <img class="home-hero-logo" src="images/logo_horizontal.png" alt="Choosology">
            <div class="home-hero-copy">
                <p class="home-hero-eyebrow">Interactive storytelling laboratory</p>
                <h1 id="home-hero-title" class="home-hero-title">Welcome to Choosology Labs</h1>
            </div>
        </div>
    </section>

    <section class="home-main-grid" aria-label="Lab overview, featured experiments, and recent notes">
        <article class="home-copy-card home-copy-card--intro" aria-labelledby="home-copy-01-heading">
            <span class="home-copy-code" aria-hidden="true">01</span>
            <h2 id="home-copy-01-heading" class="home-visually-hidden">About Choosology Labs</h2>
            <p>
                Here at Choosology Labs, we're at the forefront of interactive storytelling technology.
                Our <?php echo choosology_hint('choosologists', 'Choosologists'); ?> discover new elements of fiction, efficient exposition, and novel uses for the written word.
                <?php if (empty($_SESSION['user'])) { ?>
                <a href="#/signin">Sign in</a> above for your workstation, or browse <?php echo choosology_hint('experiments', 'experiments'); ?> and lab notes below.
                <?php } else { ?>
                Your workstation is in <a href="#/mystuff">My Office</a>, or browse experiments and lab notes below.
                <?php } ?>
            </p>
            <div class="home-copy-actions">
                <a class="home-copy-action" href="#/browse">Browse experiments</a>
                <a class="home-copy-action" href="#/news">Read lab notes</a>
                <a class="home-copy-action" href="#/about">About</a>
                <?php if (empty($_SESSION['user'])) { ?>
                <a class="home-copy-action" href="#/try">Try it yourself</a>
                <?php } ?>
            </div>
        </article>

        <article class="home-copy-card home-copy-card--featured">
            <span class="home-copy-code" aria-hidden="true">02</span>
            <h2 class="home-copy-heading">Newly Featured</h2>
            <div class="intabs home-featured-mount" id="featadvs">
                <div class="featuredslides">
                    <?php if (is_array($res) && count($res) > 0) { ?>
                    <button type="button" class="slidenav slidenav-left cycle-prev" aria-label="Previous featured experiment"></button>
                    <div class="featuredslides-cycle">
                    <?php
                        foreach ($res as $r) {
                            echo buildAdvFlag($r['aid'], $name);
                        }
                    ?>
                    </div>
                    <button type="button" class="slidenav slidenav-right cycle-next" aria-label="Next featured experiment"></button>
                    <?php } elseif (is_array($res)) { ?>
                    <p class="home-no-featured">No featured experiments yet.</p>
                    <?php } else {
                        echo $res;
                    } ?>
                </div>
            </div>
        </article>

        <article class="home-copy-card home-copy-card--feed">
            <span class="home-copy-code" aria-hidden="true">03</span>
            <h2 class="home-copy-heading">Recent Updates</h2>
            <?php if (count($recentFeed) === 0) { ?>
                <p class="home-feed-empty">No recent lab notes or patch notes yet.</p>
            <?php } else { ?>
                <div class="lab-feed-list lab-feed-list--home">
                    <?php
                    foreach ($recentFeed as $item) {
                        choosology_echo_feed_item($item);
                    }
                    ?>
                </div>
                <div class="home-copy-actions">
                    <a class="home-copy-action" href="#/news">View all lab notes</a>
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

        $("#tinyshowhide").on("click", function() {
            var feats = $("#featadvs");
            if(feats.css("display") != "none")
            {
                feats.css("display", "none");
                $("#tinyshowhide").html("&darr;show&darr;");
            }
            else
            {
                feats.css("display", "block");
                $("#tinyshowhide").html("&uarr;hide&uarr;");
            }
        });
    });
</script>
