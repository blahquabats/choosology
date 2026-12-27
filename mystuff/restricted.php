<?php
/**
 * Admin hub — lab tools and guide configuration (Classic #/admin).
 */
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/restricted-helpers.php';
require_once __DIR__ . '/../lib/office-admin-helpers.php';
require_once __DIR__ . '/../lib/degree-admin-helpers.php';

if (!choosology_restricted_is_admin()) {
	http_response_code(403);
	echo "<div class='intabs'><p class='error'>Admin: lab admin access required.</p></div>";
	return;
}
?>
<div class="intabs restricted-page" id="restricted_center">
	<header class="restricted-head">
		<div>
			<p class="restricted-eyebrow">Admin · authorization level <?php echo (int) $_SESSION['usertype']; ?></p>
			<h2 class="restricted-title">Admin</h2>
			<p class="restricted-lede">Lab administration: guide programming, publications, credentials, treasury, and moderation.</p>
		</div>
		<span class="restricted-stamp" aria-hidden="true">AUTHORIZED<br>PERSONNEL</span>
	</header>

	<nav class="restricted-nav" aria-label="Admin tools">
		<button type="button" class="restricted-nav-btn is-active" data-restricted-view="mascots">Mascot Packs</button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="beats">Dialog Beats</button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="news">News Desk</button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="degrees">Degrees</button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="scrip">Award DataScrip</button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="office">Office Shop</button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="comments">Comment Review <span id="restricted_comment_badge"></span></button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="adventures">Adventure Review <span id="restricted_adventure_badge"></span></button>
		<button type="button" class="restricted-nav-btn" data-restricted-view="daily">Experiment of the Day <span id="daily_admin_badge"></span></button>
	</nav>

	<p class="restricted-global-status" id="restricted_global_status" aria-live="polite"></p>
	<datalist id="restricted_users"></datalist>

	<section class="restricted-view is-active" data-restricted-panel="mascots" aria-labelledby="restricted_mascot_heading">
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Illustrated packs</p>
				<h3 id="restricted_mascot_heading">Mascot packs</h3>
			</div>
		</div>
		<p class="restricted-note">Who can speak: colors, manner and button labels. Pictures are read from <code>images/mascots/{key}/{pose}.png</code>; new files show up by themselves. What is said, and where, is under Dialog Beats.</p>
		<form class="restricted-card restricted-form" id="restricted_mascot_form" onsubmit="return false;">
			<div class="restricted-card-head">
				<h4>Pack</h4>
				<div class="restricted-card-picker">
					<select id="restricted_mascot_select" aria-label="Mascot pack"></select>
					<button type="button" class="restricted-btn" id="restricted_mascot_new">New</button>
				</div>
			</div>
			<div class="restricted-mascot-layout">
				<fieldset class="restricted-fieldset">
					<legend>Pose images</legend>
					<div id="restricted_pose_gallery" class="restricted-pose-gallery"></div>
				</fieldset>
				<div>
					<div class="restricted-fields restricted-fields--two">
						<label>Stable key <input id="restricted_mascot_key" maxlength="64" pattern="[a-z0-9_]+"></label>
						<label>Display name <input id="restricted_mascot_name" maxlength="80"></label>
						<label>Sort order <input id="restricted_mascot_sort" type="number" value="0"></label>
						<span class="restricted-checks">
							<label><input id="restricted_mascot_enabled" type="checkbox" checked> Enabled</label>
							<label><input id="restricted_mascot_default" type="checkbox"> Default</label>
						</span>
					</div>
					<p class="restricted-note" id="restricted_mascot_shop"></p>
					<fieldset class="restricted-fieldset">
						<legend>Theme tokens</legend>
						<div class="restricted-fields restricted-fields--three restricted-colors">
							<label>Accent <input id="restricted_theme_accent" class="adv-color" value="#c4a35a" maxlength="7"></label>
							<label>Paper <input id="restricted_theme_paper" class="adv-color" value="#f4ecd8" maxlength="7"></label>
							<label>Ink <input id="restricted_theme_ink" class="adv-color" value="#1c1a16" maxlength="7"></label>
						</div>
					</fieldset>
					<fieldset class="restricted-fieldset">
						<legend>Dialog lines (one variation per line)</legend>
						<div class="restricted-fields">
							<label>Offer help <textarea id="restricted_lines_offer" rows="3"></textarea></label>
							<label>Explain <textarea id="restricted_lines_explain" rows="3"></textarea></label>
							<label>Done <textarea id="restricted_lines_done" rows="3"></textarea></label>
						</div>
					</fieldset>
					<fieldset class="restricted-fieldset">
						<legend>Choice labels</legend>
						<div class="restricted-fields restricted-fields--two">
							<label>Accept <input id="restricted_choice_accept"></label>
							<label>Decline <input id="restricted_choice_decline"></label>
							<label>Later <input id="restricted_choice_later"></label>
							<label>Done <input id="restricted_choice_done"></label>
							<label>Next <input id="restricted_choice_next"></label>
						</div>
					</fieldset>
				</div>
			</div>
			<div class="restricted-actions">
				<button type="button" class="restricted-btn restricted-btn--primary" id="restricted_mascot_save">Save mascot</button>
				<button type="button" class="restricted-btn" id="restricted_mascot_reset">Reset built-in</button>
				<button type="button" class="restricted-btn restricted-btn--danger" id="restricted_mascot_delete">Delete custom</button>
			</div>
		</form>
	</section>

	<section class="restricted-view" data-restricted-panel="beats" aria-labelledby="restricted_beats_heading" hidden>
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Global behavior</p>
				<h3 id="restricted_beats_heading">Dialog beats</h3>
			</div>
			<button type="button" class="restricted-btn" id="restricted_reset_progress">Reset my guide progress</button>
		</div>
		<p class="restricted-note">Everything the guide says, and where. Change any of it, or press New to add a tip to a page. Every mascot says the same; Preview steps through it without changing anyone’s progress.</p>
		<div class="restricted-actions restricted-preview-bar">
			<label>Preview mascot <select id="restricted_preview_mascot" aria-label="Preview mascot"></select></label>
			<button type="button" class="restricted-btn" id="restricted_interaction_preview">Preview</button>
		</div>
		<form class="restricted-card restricted-form" id="restricted_interaction_form" onsubmit="return false;">
			<div class="restricted-card-head">
				<h4>Tip or tour</h4>
				<div class="restricted-card-picker">
					<select id="restricted_interaction_select" aria-label="Interaction"></select>
					<button type="button" class="restricted-btn" id="restricted_interaction_new">New</button>
				</div>
			</div>
			<div class="restricted-fields restricted-fields--two">
				<label>Stable key <input id="restricted_interaction_key" maxlength="64" pattern="[a-z0-9_]+"></label>
				<label>Title <input id="restricted_interaction_title" maxlength="120"></label>
				<select id="restricted_interaction_event" style="display:none" aria-hidden="true" tabindex="-1"></select>
				<label>Where or when <select id="restricted_interaction_feature"></select></label>
				<label>Surface
					<select id="restricted_interaction_surface">
						<option value="classic">Classic</option>
						<option value="lite">Lite</option>
						<option value="both">Both</option>
					</select>
				</label>
				<label>Audience
					<select id="restricted_interaction_audience">
						<option value="both">Everyone</option>
						<option value="logged_in">Signed in</option>
						<option value="anonymous">Anonymous</option>
					</select>
				</label>
				<label>Priority <input id="restricted_interaction_priority" type="number" value="100"></label>
				<label class="restricted-check"><input id="restricted_interaction_enabled" type="checkbox" checked> Enabled</label>
			</div>
			<div class="restricted-beats-head">
				<h5>Steps</h5>
				<button type="button" class="restricted-btn" id="restricted_beat_add">Add step</button>
			</div>
			<p class="restricted-note">{user} becomes the reader’s name, {name} the mascot’s, {feature} the page. Each is said once to each person; after a change, only people who haven’t had it see the new words.</p>
			<div id="restricted_beats" class="restricted-beats"></div>
			<p class="restricted-note" id="restricted_choice_help"></p>
			<div class="restricted-actions">
				<button type="button" class="restricted-btn restricted-btn--primary" id="restricted_interaction_save">Save</button>
				<button type="button" class="restricted-btn" id="restricted_interaction_reset">Reset built-in</button>
				<button type="button" class="restricted-btn restricted-btn--danger" id="restricted_interaction_delete">Delete custom</button>
			</div>
		</form>
	</section>

	<div id="restricted_dock" class="restricted-dock">
		<div id="restricted_mascot_preview" aria-live="polite"></div>
		<div id="restricted_preview" aria-live="polite"></div>
	</div>

	<section class="restricted-view" data-restricted-panel="news" aria-labelledby="restricted_news_heading" hidden>
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Publications</p>
				<h3 id="restricted_news_heading">News Desk</h3>
			</div>
		</div>
		<p class="restricted-note">News posts get a headline, byline, and a full article on the News page. Minor updates are one-line patch notes in the Home and News feeds.</p>
		<form class="restricted-card restricted-form" id="restricted_news_form" onsubmit="return false;">
			<div class="restricted-card-head">
				<h4 id="restricted_news_mode">New item</h4>
				<div class="restricted-card-picker">
					<select id="restricted_news_select" aria-label="News item"></select>
					<button type="button" class="restricted-btn" id="restricted_news_new">New</button>
				</div>
			</div>
			<div class="restricted-checks restricted-news-kinds">
				<label><input type="radio" name="restricted_news_kind" value="news" checked> News post</label>
				<label><input type="radio" name="restricted_news_kind" value="update"> Minor update</label>
			</div>
			<div class="restricted-fields">
				<label><span id="restricted_news_headline_label">Headline</span> <input id="restricted_news_headline" maxlength="255"></label>
				<label data-restricted-news-only>Byline <input id="restricted_news_by" maxlength="45"></label>
				<label data-restricted-news-only>Body (basic HTML: paragraphs, links, lists, emphasis) <textarea id="restricted_news_body" rows="12"></textarea></label>
			</div>
			<div class="restricted-actions">
				<button type="button" class="restricted-btn restricted-btn--primary" id="restricted_news_save">Publish</button>
				<button type="button" class="restricted-btn restricted-btn--danger" id="restricted_news_delete">Delete</button>
			</div>
		</form>
	</section>

	<section class="restricted-view" data-restricted-panel="degrees" aria-labelledby="restricted_degrees_heading" hidden>
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Credentials office</p>
				<h3 id="restricted_degrees_heading">Degrees</h3>
			</div>
		</div>
		<p class="restricted-note">A Degree has up to four levels: Associate&rsquo;s, Bachelor&rsquo;s, Master&rsquo;s and Doctorate. Its trinket stands on a plain, copper, silver or gold pedestal to match. Manual grants use the normal award path: the recipient receives the DataScrip, the trinket, and a CLIC notice.</p>
		<div class="restricted-degree-layout">
			<div class="restricted-degree-column">
				<div class="restricted-card">
					<h4>Grant a Degree</h4>
					<form id="restricted_degree_form" class="restricted-form restricted-fields" onsubmit="return false;">
						<label>Recipient <input id="restricted_degree_user" list="restricted_users" maxlength="45" autocomplete="off"></label>
						<label>Degree <select id="restricted_degree_key"></select></label>
						<label id="restricted_degree_level_row" hidden>Level <select id="restricted_degree_level"></select></label>
						<div class="restricted-actions">
							<button type="submit" class="restricted-btn restricted-btn--primary">Grant Degree</button>
						</div>
					</form>
				</div>
				<div class="restricted-card">
					<h4>Researcher record</h4>
					<form id="restricted_record_form" class="restricted-form restricted-fields" onsubmit="return false;">
						<label>Researcher <input id="restricted_record_user" list="restricted_users" maxlength="45" autocomplete="off"></label>
						<div class="restricted-actions">
							<button type="submit" class="restricted-btn">Look up</button>
						</div>
					</form>
					<div id="restricted_record" class="restricted-record" aria-live="polite"></div>
				</div>
			</div>
			<div class="restricted-card">
				<h4>Catalog</h4>
				<table class="restricted-table" id="restricted_degree_catalog">
					<thead>
						<tr><th scope="col">Degree</th><th scope="col">Levels</th><th scope="col">Holders</th><th scope="col"><span class="restricted-sr">Edit</span></th></tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
		<form class="restricted-card restricted-form degree-admin" id="degree_admin_form" onsubmit="return false;">
			<div class="restricted-card-head">
				<h4 id="degree_admin_mode">New Degree</h4>
				<div class="restricted-card-picker">
					<select id="degree_admin_select" aria-label="Degree to edit"></select>
					<button type="button" class="restricted-btn" id="degree_admin_new">New</button>
				</div>
			</div>
			<p class="restricted-note" id="degree_admin_note"></p>
			<div class="degree-admin-grid">
				<label>Name <input id="degree_admin_label" maxlength="60"></label>
				<label>Group
					<select id="degree_admin_group">
						<option value="authoring">Authoring</option>
						<option value="reading">Reading</option>
						<option value="office">Office</option>
					</select>
				</label>
				<label class="degree-admin-wide">What it is for, as a sentence (up to <?php echo CHOOSOLOGY_DEGREE_BLURB_MAX; ?> characters) <input id="degree_admin_blurb" maxlength="<?php echo CHOOSOLOGY_DEGREE_BLURB_MAX; ?>"></label>
				<label>Levels count <select id="degree_admin_metric"></select></label>
				<label>DataScrip for the first level <input type="number" id="degree_admin_reward" min="0" max="10000" step="1"></label>
			</div>
			<table class="restricted-table degree-admin-levels">
				<thead>
					<tr><th scope="col">Level</th><th scope="col">Total needed</th><th scope="col">DataScrip</th><th scope="col">Holders</th><th scope="col">Trinket (32&times;32 px PNG)</th></tr>
				</thead>
				<tbody>
					<?php for ($l = 1; $l <= CHOOSOLOGY_DEGREE_MAX_LEVEL; $l++) { ?>
					<tr data-degree-level="<?php echo $l; ?>">
						<th scope="row" class="degree-admin-name"></th>
						<td>
							<span class="degree-admin-first" hidden></span>
							<input type="number" data-degree-total="<?php echo $l; ?>" min="1" max="1000000" step="1" aria-label="Total for level <?php echo $l; ?>" placeholder="<?php echo $l > 1 ? 'no such level' : ''; ?>">
						</td>
						<td class="degree-admin-scrip"></td>
						<td class="degree-admin-holders"></td>
						<td>
							<div class="degree-admin-picture">
								<span class="degree-admin-shelf"><img class="degree-admin-trinket" alt="" hidden><i class="degree-admin-plain" hidden></i><img class="degree-admin-stand" alt="" hidden></span>
								<label class="restricted-btn office-admin-file">Choose PNG&hellip;<input type="file" data-degree-file="<?php echo $l; ?>" accept="image/png"></label>
								<button type="button" class="restricted-btn" data-degree-reset="<?php echo $l; ?>" hidden></button>
							</div>
						</td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
			<p class="restricted-note">Leave a total empty to stop at the level before it. A level without its own picture uses the one below; the pedestal changes either way.</p>
			<div class="degree-admin-grid">
				<label>Trinket name (empty = the Degree&rsquo;s) <input id="degree_admin_trinket_label" maxlength="60"></label>
				<label>Trinket description (up to <?php echo CHOOSOLOGY_OFFICE_BLURB_MAX; ?> characters) <input id="degree_admin_trinket_blurb" maxlength="<?php echo CHOOSOLOGY_OFFICE_BLURB_MAX; ?>"></label>
				<label class="office-admin-check degree-admin-wide"><input type="checkbox" id="degree_admin_active" checked> Offered (unchecked, nobody new receives it; members who hold it keep it)</label>
			</div>
			<p class="office-admin-imgcheck" id="degree_admin_imgcheck" aria-live="polite"></p>
			<div class="restricted-actions">
				<button type="button" class="restricted-btn restricted-btn--primary" id="degree_admin_save">Add Degree</button>
				<span class="office-admin-status" id="degree_admin_status" aria-live="polite"></span>
			</div>
		</form>
	</section>

	<section class="restricted-view" data-restricted-panel="scrip" aria-labelledby="restricted_scrip_heading" hidden>
		<div class="restricted-card restricted-card--compact">
			<p class="restricted-kicker">Treasury authorization</p>
			<h3 id="restricted_scrip_heading">Award DataScrip</h3>
			<form id="restricted_scrip_form" class="restricted-form restricted-fields" onsubmit="return false;">
				<div class="restricted-checks">
					<label><input type="radio" name="restricted_scrip_scope" value="one" checked> Individual</label>
					<label><input type="radio" name="restricted_scrip_scope" value="all"> All users</label>
				</div>
				<label>Recipient <input id="restricted_scrip_user" list="restricted_users" maxlength="45" autocomplete="off"></label>
				<label>Amount <input id="restricted_scrip_amount" type="number" min="1" max="100000" value="10"></label>
				<label>Memo <input id="restricted_scrip_memo" maxlength="255"></label>
				<div class="restricted-actions">
					<button type="submit" class="restricted-btn restricted-btn--primary">Award DataScrip</button>
				</div>
			</form>
		</div>
	</section>

	<section class="restricted-view" data-restricted-panel="comments" aria-labelledby="restricted_comments_heading" hidden>
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Moderation queue</p>
				<h3 id="restricted_comments_heading">Comment Review</h3>
			</div>
			<button type="button" class="restricted-btn restricted-btn--primary" id="restricted_comments_approve_all">Approve all</button>
		</div>
		<p class="restricted-note">Comments show on the site right away; this is where you look them over. Reported ones come first, and the commenter isn’t told. “Approve all” leaves them for you to decide.</p>
		<p class="restricted-note" id="restricted_comments_more" hidden></p>
		<div id="restricted_comments" class="restricted-comments"></div>
	</section>

	<section class="restricted-view" data-restricted-panel="adventures" aria-labelledby="restricted_adventures_heading" hidden>
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Moderation queue</p>
				<h3 id="restricted_adventures_heading">Adventure Review</h3>
			</div>
		</div>
		<p><a class="restricted-btn restricted-btn--primary" id="restricted_read_first" href="<?php echo htmlspecialchars(choosology_site_url('storyreview.php'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" data-review-read hidden>Read the first in the queue</a></p>
		<p class="restricted-note">Publishing stays frictionless. Every new public listing enters this queue. Held rows stay out of browse until you act: authors on probation, stories that look explicit without the label, and explicit stories that mention someone under 18. “Approve for Experiment of the Day” adds one to the list Home draws from.</p>
		<div class="restricted-card restricted-card--compact restricted-form">
			<p class="restricted-kicker">Probation</p>
			<form id="restricted_probation_form" class="restricted-fields restricted-fields--two" onsubmit="return false;">
				<label>Researcher <input id="restricted_probation_user" list="restricted_users" maxlength="45" autocomplete="off"></label>
				<label>Status
					<select id="restricted_probation_state">
						<option value="1">On probation (hold new listings)</option>
						<option value="0">Clear probation</option>
					</select>
				</label>
				<div class="restricted-actions">
					<button type="submit" class="restricted-btn">Update probation</button>
				</div>
			</form>
		</div>
		<div class="restricted-card restricted-card--compact restricted-form">
			<p class="restricted-kicker">Suspend an account</p>
			<p class="restricted-note">They’re signed out everywhere and can’t sign in again. Trying shows them your reason and the admin email address. Their stories and comments stay as they are.</p>
			<form id="restricted_suspend_form" class="restricted-fields restricted-fields--two" onsubmit="return false;">
				<label>Researcher <input id="restricted_suspend_user" list="restricted_users" maxlength="45" autocomplete="off" required></label>
				<label>Reason (they see this) <input id="restricted_suspend_reason" maxlength="500" autocomplete="off" required></label>
				<div class="restricted-actions">
					<button type="submit" class="restricted-btn restricted-btn--danger">Suspend</button>
				</div>
			</form>
			<div id="restricted_suspended"></div>
		</div>
		<div id="restricted_story_reports" hidden>
			<h4>Reported for breaking the Terms</h4>
			<p class="restricted-note">Only admins see these; the author isn’t told. Hiding a story puts it in the queue below, where you accept it, unpublish it or delete it.</p>
			<div class="restricted-story-reports"></div>
		</div>
		<div id="restricted_adventures" class="restricted-comments"></div>
		<div id="restricted_label_reports" hidden>
			<h4>Labels readers suggest</h4>
			<p class="restricted-note">Authors answer these first. You decide when an author has said no and another reader suggests it too, and whenever it’s Explicit sexual content. What you decide stands.</p>
			<div class="restricted-label-reports"></div>
		</div>
		<div id="restricted_unlabelled" hidden>
			<h4>Published before content labels</h4>
			<p class="restricted-note">Nobody has said what’s in these, so readers who hide anything aren’t offered them. They stay listed while they wait. Most played first; one leaves when you or its author labels it.</p>
			<div class="restricted-unlabelled-list"></div>
		</div>
	</section>

	<section class="restricted-view" data-restricted-panel="office" aria-labelledby="restricted_office_heading" hidden>
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">My Office</p>
				<h3 id="restricted_office_heading">Office Shop</h3>
			</div>
		</div>
		<p class="restricted-note">Add or edit décor and trinkets. <strong>Cost</strong>: anyone can buy the item with DataScrip. <strong>Requirement</strong>: members receive it automatically once they reach it. With both, buying skips the requirement. With neither, every member receives it as a gift. Items granted automatically are announced in the &ldquo;Degree granted&rdquo; toast.</p>
		<form class="restricted-card restricted-form office-admin" id="office_admin_form" onsubmit="return false;">
			<div class="restricted-card-head">
				<h4 id="office_admin_mode">New item</h4>
				<div class="restricted-card-picker">
					<select id="office_admin_select" aria-label="Shop item"></select>
					<button type="button" class="restricted-btn" id="office_admin_new">New</button>
				</div>
			</div>
			<div class="office-admin-grid">
				<div class="restricted-fields">
					<label>Slot <select id="office_admin_slot"></select></label>
					<label>Name <input id="office_admin_label" maxlength="60"></label>
					<label>Description (up to <?php echo CHOOSOLOGY_OFFICE_BLURB_MAX; ?> characters) <textarea id="office_admin_blurb" rows="2" maxlength="<?php echo CHOOSOLOGY_OFFICE_BLURB_MAX; ?>"></textarea></label>
					<label>Cost in DataScrip (0 = not for sale) <input type="number" id="office_admin_price" min="0" max="100000" step="1" value="0"></label>
					<div class="office-admin-req">
						<label>Requirement <select id="office_admin_req_type"></select></label>
						<label>Count <input type="number" id="office_admin_req_count" min="1" max="100000" step="1" value="1"></label>
					</div>
					<label class="office-admin-check"><input type="checkbox" id="office_admin_active" checked> Offered (unchecked items leave the shop; members who own them keep them)</label>
					<p class="office-admin-summary" id="office_admin_summary"></p>
				</div>
				<div class="office-admin-image">
					<p class="office-admin-image-label">Image <span id="office_admin_dims"></span></p>
					<div class="office-admin-preview" id="office_admin_preview"></div>
					<p class="office-admin-slotnote" id="office_admin_slotnote"></p>
					<label class="restricted-btn office-admin-file">Choose PNG&hellip;<input type="file" id="office_admin_file" accept="image/png"></label>
					<a class="restricted-btn office-admin-template" id="office_admin_template" href="#" download>Download template</a>
					<p class="office-admin-imgcheck" id="office_admin_imgcheck" aria-live="polite"></p>
					<p class="restricted-note" id="office_admin_meta"></p>
				</div>
			</div>
			<div class="restricted-actions">
				<button type="button" class="restricted-btn restricted-btn--primary" id="office_admin_save">Add item</button>
				<span class="office-admin-status" id="office_admin_status" aria-live="polite"></span>
			</div>
		</form>
	</section>

	<section class="restricted-view" data-restricted-panel="daily" aria-labelledby="daily_admin_heading">
		<div class="restricted-section-head">
			<div>
				<p class="restricted-kicker">Front page</p>
				<h3 id="daily_admin_heading">Experiment of the Day</h3>
			</div>
		</div>
		<p class="restricted-note">Home opens this story for visitors and highlights it for members. Only stories on this list are ever used, one a day, each coming round again after the others. If a story’s words or pictures change, it leaves Home until you approve it again. With nothing here, Home shows a wall of experiments instead.</p>
		<form class="restricted-card restricted-form" id="daily_admin_find" onsubmit="return false;">
			<label>Find a public experiment, by title or number <input type="search" id="daily_admin_term" autocomplete="off"></label>
			<div class="restricted-actions"><button type="submit" class="restricted-btn">Find</button></div>
			<div id="daily_admin_found" aria-live="polite"></div>
		</form>
		<div class="restricted-card">
			<div class="restricted-card-head"><h4>Approved</h4></div>
			<div id="daily_admin_list"></div>
		</div>
	</section>
</div>
<script>
(function () {
	if (window.ChoosologyDailyAdmin) {
		ChoosologyDailyAdmin.init(document.getElementById("restricted_center"));
	}
	if (window.ChoosologyRestricted && typeof ChoosologyRestricted.init === "function") {
		ChoosologyRestricted.init(document.getElementById("restricted_center"));
	}
	if (window.ChoosologyDegreeAdmin && typeof ChoosologyDegreeAdmin.init === "function") {
		ChoosologyDegreeAdmin.init(document.getElementById("restricted_center"));
	}
	if (window.ChoosologyOfficeAdmin && typeof ChoosologyOfficeAdmin.init === "function") {
		ChoosologyOfficeAdmin.init(document.getElementById("restricted_center"));
	}
})();
</script>
