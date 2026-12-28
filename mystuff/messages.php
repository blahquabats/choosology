<?php
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';

if (empty($_SESSION['user'])) {
	echo '<div class="error">' . th('messages.clic.sign_in') . '</div>';
	return;
}

$unread = choosology_unread_message_count((string) $_SESSION['user']);
$userEsc = htmlspecialchars((string) $_SESSION['user'], ENT_QUOTES, 'UTF-8');
?>
<div class="msg-center" id="msg_center" data-user="<?php echo $userEsc; ?>">
	<header class="msg-center-head">
		<div class="msg-center-heading clic-brand-block">
			<p class="clic-legend"><?php echo th('messages.clic.legend'); ?></p>
			<p class="msg-center-title clic-wordmark" role="heading" aria-level="2"><?php echo th('messages.clic.wordmark'); ?></p>
		</div>
		<div class="msg-center-toolbar">
			<div class="clic-theme-picker" title="<?php echo ta('messages.clic.skin_title'); ?>">
				<span class="clic-theme-picker-label"><?php echo th('messages.clic.skin_label'); ?></span>
				<button type="button" class="clic-theme-opt is-active" data-clic-theme="amber"><?php echo th('messages.clic.skin_amber'); ?></button>
				<button type="button" class="clic-theme-opt" data-clic-theme="violet"><?php echo th('messages.clic.skin_violet'); ?></button>
				<button type="button" class="clic-theme-opt" data-clic-theme="slate"><?php echo th('messages.clic.skin_slate'); ?></button>
			</div>
			<label class="msg-search-wrap">
				<span class="msg-search-label"><?php echo th('messages.clic.search'); ?></span>
				<input type="search" id="msg_search" class="msg-input" placeholder="<?php echo ta('messages.clic.search_placeholder'); ?>" autocomplete="off" />
			</label>
			<div class="msg-folder-rail" role="tablist" aria-label="<?php echo ta('messages.clic.folders'); ?>">
				<button type="button" class="msg-folder is-active" data-folder="inbox" role="tab" aria-selected="true"><?php echo th('messages.clic.inbox'); ?></button>
				<button type="button" class="msg-folder" data-folder="sent" role="tab" aria-selected="false"><?php echo th('messages.clic.sent'); ?></button>
			</div>
			<button type="button" class="msg-btn msg-btn--primary" id="msg_compose_open"><?php echo th('messages.clic.compose'); ?></button>
			<?php if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) { ?>
			<button type="button" class="msg-btn" id="msg_scrip_open" title="Award DataScrip to researchers">Award DataScrip</button>
			<?php } ?>
		</div>
	</header>

	<div class="msg-center-grid">
		<aside class="msg-list-pane" aria-label="<?php echo ta('messages.clic.list_label'); ?>">
			<div class="msg-list-status" id="msg_list_status" aria-live="polite"><?php echo $unread > 0 ? th('messages.clic.unread', array('count' => $unread)) : th('messages.clic.caught_up'); ?></div>
			<ul class="msg-list" id="msg_list"></ul>
			<div class="msg-list-pager" id="msg_pager" hidden>
				<button type="button" class="msg-btn" id="msg_prev"><?php echo th('messages.clic.newer'); ?></button>
				<span id="msg_page_label"></span>
				<button type="button" class="msg-btn" id="msg_next"><?php echo th('messages.clic.older'); ?></button>
			</div>
		</aside>

		<section class="msg-read-pane" id="msg_read_pane">
			<div class="msg-read-empty" id="msg_read_empty">
				<p class="msg-read-empty-eyebrow"><?php echo th('messages.clic.no_selection'); ?></p>
				<p><?php echo th('messages.clic.pick'); ?></p>
			</div>
			<article class="msg-read" id="msg_read" aria-labelledby="msg_read_title" hidden>
				<header class="msg-read-head">
					<p class="msg-read-meta" id="msg_read_meta"></p>
					<h3 class="msg-read-title" id="msg_read_title"></h3>
				</header>
				<div class="msg-read-body" id="msg_read_body"></div>
				<footer class="msg-read-actions">
					<button type="button" class="msg-btn msg-btn--primary" id="msg_reply_btn"><?php echo th('messages.clic.reply'); ?></button>
					<button type="button" class="msg-btn msg-btn--danger" id="msg_report_btn"><?php echo th('messages.clic.report'); ?></button>
				</footer>
			</article>
		</section>
	</div>

	<div class="msg-compose msg-compose--hidden" id="msg_compose" aria-hidden="true">
		<div class="msg-compose-backdrop" id="msg_compose_backdrop"></div>
		<div class="msg-compose-panel" role="dialog" aria-modal="true" aria-labelledby="msg_compose_title">
			<header class="msg-compose-header">
				<div>
					<p class="clic-legend clic-legend--compact"><?php echo th('messages.compose.legend'); ?></p>
					<h3 class="msg-compose-title" id="msg_compose_title"><?php echo th('messages.clic.compose'); ?></h3>
				</div>
				<button type="button" class="msg-compose-x" id="msg_compose_close" aria-label="<?php echo ta('common.close'); ?>">&times;</button>
			</header>
			<form id="msg_compose_form" class="msg-compose-form" onsubmit="return false;">
				<input type="hidden" id="msg_reply_to" value="" />
				<label class="msg-label" for="msg_to"><?php echo th('messages.compose.to'); ?></label>
				<input type="text" id="msg_to" class="msg-input" maxlength="45" autocomplete="off" required />
				<label class="msg-label" for="msg_title"><?php echo th('messages.compose.subject'); ?></label>
				<input type="text" id="msg_title" class="msg-input" maxlength="55" />
				<label class="msg-label" for="msg_body"><?php echo th('messages.compose.message'); ?></label>
				<textarea id="msg_body" class="msg-textarea" rows="7" maxlength="4000" required></textarea>
				<div class="msg-compose-actions">
					<button type="button" class="msg-btn msg-btn--primary" id="msg_send"><?php echo th('messages.compose.send'); ?></button>
					<button type="button" class="msg-btn" id="msg_compose_cancel"><?php echo th('common.cancel'); ?></button>
					<span class="msg-compose-status" id="msg_compose_status" aria-live="polite"></span>
				</div>
			</form>
		</div>
	</div>

	<div class="msg-report msg-report--hidden" id="msg_report" aria-hidden="true">
		<div class="msg-compose-backdrop" id="msg_report_backdrop"></div>
		<div class="msg-compose-panel msg-compose-panel--narrow" role="dialog" aria-modal="true" aria-labelledby="msg_report_title">
			<header class="msg-compose-header">
				<div>
					<p class="clic-legend clic-legend--compact"><?php echo th('messages.report.legend'); ?></p>
					<h3 class="msg-compose-title" id="msg_report_title"><?php echo th('messages.report.title'); ?></h3>
				</div>
				<button type="button" class="msg-compose-x" id="msg_report_close" aria-label="<?php echo ta('common.close'); ?>">&times;</button>
			</header>
			<form id="msg_report_form" onsubmit="return false;">
				<input type="hidden" id="msg_report_id" value="" />
				<p class="msg-hint"><?php echo th('messages.report.hint'); ?></p>
				<label class="msg-label" for="msg_report_note"><?php echo th('messages.report.why'); ?></label>
				<textarea id="msg_report_note" class="msg-textarea" rows="4" maxlength="1000"></textarea>
				<div class="msg-compose-actions">
					<button type="button" class="msg-btn msg-btn--danger" id="msg_report_send"><?php echo th('messages.report.send'); ?></button>
					<button type="button" class="msg-btn" id="msg_report_cancel"><?php echo th('common.cancel'); ?></button>
				</div>
			</form>
		</div>
	</div>

	<?php if (!empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1) { ?>
	<div class="msg-compose msg-compose--hidden" id="msg_scrip" aria-hidden="true">
		<div class="msg-compose-backdrop" id="msg_scrip_backdrop"></div>
		<div class="msg-compose-panel msg-compose-panel--narrow" role="dialog" aria-modal="true" aria-labelledby="msg_scrip_title">
			<header class="msg-compose-header">
				<div>
					<p class="clic-legend clic-legend--compact">CLIC · Treasury</p>
					<h3 class="msg-compose-title" id="msg_scrip_title">Award DataScrip</h3>
				</div>
				<button type="button" class="msg-compose-x" id="msg_scrip_close" aria-label="Close">&times;</button>
			</header>
			<form id="msg_scrip_form" onsubmit="return false;">
				<p class="msg-hint">Credit DataScrip (<?php
					require_once __DIR__ . '/../lib/datascrip-helpers.php';
					echo choosology_datascrip_sign_html();
				?>) to one researcher or every account. Recipients get a CLIC system notice.</p>
				<label class="msg-label"><input type="radio" name="msg_scrip_scope" id="msg_scrip_scope_one" value="one" checked> Individual user</label>
				<label class="msg-label"><input type="radio" name="msg_scrip_scope" id="msg_scrip_scope_all" value="all"> All users</label>
				<label class="msg-label" for="msg_scrip_to">Username</label>
				<input type="text" id="msg_scrip_to" class="msg-input" maxlength="45" autocomplete="off" />
				<label class="msg-label" for="msg_scrip_amount">Amount (<?php echo choosology_datascrip_sign_html(); ?>)</label>
				<input type="number" id="msg_scrip_amount" class="msg-input" min="1" max="100000" step="1" value="10" required />
				<label class="msg-label" for="msg_scrip_memo">Memo (optional)</label>
				<input type="text" id="msg_scrip_memo" class="msg-input" maxlength="255" />
				<div class="msg-compose-actions">
					<button type="button" class="msg-btn msg-btn--primary" id="msg_scrip_send">Award</button>
					<button type="button" class="msg-btn" id="msg_scrip_cancel">Cancel</button>
					<span class="msg-compose-status" id="msg_scrip_status" aria-live="polite"></span>
				</div>
			</form>
		</div>
	</div>
	<?php } ?>
</div>
<script>
(function () {
	function boot() {
		if (typeof ChoosologyMessages !== "undefined" && ChoosologyMessages.initCenter) {
			ChoosologyMessages.initCenter(document.getElementById("msg_center"));
			return true;
		}
		return false;
	}
	if (!boot()) {
		var s = document.createElement("script");
		s.src = <?php echo json_encode(choosology_site_url(choosology_asset('scripts/messages.js')), JSON_UNESCAPED_SLASHES); ?>;
		s.onload = boot;
		document.body.appendChild(s);
	}
})();
</script>
