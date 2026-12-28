<?php
require_once("../connect.php");
require_once("../auxfuncs.php");

if (empty($_SESSION['user'])) {
	echo "<div class='intabs'><p class='error'>" . th('account.error.sign_in') . "</p></div>";
	return;
}

require_once __DIR__ . '/../lib/date-format-helpers.php';
require_once __DIR__ . '/../lib/guide-helpers.php';
require_once __DIR__ . '/../lib/lite-helpers.php';
require_once __DIR__ . '/../lib/visit-helpers.php';
require_once __DIR__ . '/../lib/bulletin-helpers.php';
require_once __DIR__ . '/../lib/content-labels.php';
require_once __DIR__ . '/../lib/resource-helpers.php';

$user = (string) $_SESSION['user'];
$account = choosology_member_known($user);
if ($account === null) {
	echo "<div class='intabs'><p class='error'>" . th('account.error.load_failed') . "</p></div>";
	return;
}

$email = htmlspecialchars((string) ($account['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$about = htmlspecialchars((string) ($account['about'] ?? ''), ENT_QUOTES, 'UTF-8');
$pic = trim((string) ($account['pic'] ?? ''));
$picUrl = ($pic !== '' && ctype_digit($pic)) ? getPicUrl((int) $pic, true) : '';
$viewRestricted = (int) ($account['view_restricted'] ?? 0) === 1;
$dateFmt = choosology_date_format_normalize((string) ($account['date_format'] ?? CHOOSOLOGY_DATE_FMT_MDY));
$guideOn = choosology_guide_flag_on($account['guide_enabled'] ?? 1);
$clipboardAutoOn = choosology_clipboard_auto_flag($account['clipboard_auto'] ?? null);
$bulletinOn = (int) ($account['newsletter'] ?? 0) === 1;
$bulletinPrefs = choosology_bulletin_prefs_normalize($account['bulletin_prefs'] ?? null);
$bulletinFreq = choosology_bulletin_freq_normalize((string) ($account['bulletin_freq'] ?? ''));
$colorTheme = choosology_color_theme_normalize($account['color_theme'] ?? '');
$uiMode = choosology_ui_normalize((string) ($account['ui_mode'] ?? 'classic'));
?>
<div class="intabs ms-account-page">
	<form id="ms-account-form" class="ms-account-paper" onsubmit="return false;">
		<div class="ms-account-head">
			<p class="ms-account-eyebrow"><?php echo th('account.page.eyebrow'); ?></p>
			<h2 class="ms-account-title"><?php echo th('account.page.title_classic'); ?></h2>
		</div>

		<div class="ms-account-layout">
			<div class="ms-account-row ms-account-row--top">
			<section class="ms-account-note ms-account-note--id" aria-labelledby="ms-account-photo-heading">
				<h3 id="ms-account-photo-heading"><?php echo th('account.id.heading'); ?></h3>
				<div class="ms-account-id">
					<input type="hidden" id="acct_pic" value="<?php echo htmlspecialchars($pic, ENT_QUOTES, 'UTF-8'); ?>">
					<button type="button" class="acct-preview-hit" id="acct_pic_open" title="<?php echo ta('account.id.choose_title'); ?>">
						<span class="acct-preview-frame<?php echo $picUrl === '' ? ' acct-preview-frame--empty' : ''; ?>" id="acct_pic_frame">
							<?php if ($picUrl !== '') { ?>
							<img id="acct_pic_preview" src="<?php echo htmlspecialchars($picUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="">
							<?php } else { ?>
							<span id="acct_pic_preview" class="acct-preview-empty"><?php echo th('account.id.no_image'); ?></span>
							<?php } ?>
						</span>
					</button>
					<div class="ms-account-id-facts">
						<p class="ms-account-id-name"><?php echo htmlspecialchars($user, ENT_QUOTES, 'UTF-8'); ?></p>
						<a class="ms-account-id-public" href="#/author/<?php echo rawurlencode($user); ?>"><?php echo th('account.id.public_profile'); ?></a>
						<div class="ms-account-inline-actions">
							<input type="file" id="acct_pic_file" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
							<button type="button" id="acct_pic_upload" aria-describedby="acct_pic_hint"><?php echo th('account.picture.upload_classic'); ?></button>
							<button type="button" id="acct_pic_clear"><?php echo th('account.id.clear_image'); ?></button>
						</div>
						<span class="ms-account-hint" id="acct_pic_hint" role="status"><?php echo th('account.id.photo_hint'); ?> <?php echo th('account.picture.hint', array('mb' => choosology_profile_picture_max_mb())); ?></span>
					</div>
				</div>
				<label class="ms-account-label" for="acct_email"><?php echo th('account.id.email'); ?></label>
				<input type="email" id="acct_email" value="<?php echo $email; ?>" readonly>
			</section>

			<section class="ms-account-note ms-account-note--bio" aria-labelledby="ms-account-bio-heading">
				<h3 id="ms-account-bio-heading"><?php echo th('account.bio.heading'); ?></h3>
				<textarea id="acct_about" rows="8"><?php echo $about; ?></textarea>
				<p class="ms-account-hint"><?php echo th('account.bio.count', array(), array('count' => '<span id="acct_about_count">0</span>')); ?></p>
			</section>

			</div>

			<div class="ms-account-row ms-account-row--mid">
			<div class="ms-account-stack">
			<section class="ms-account-note ms-account-note--display" aria-labelledby="ms-account-display-heading">
				<h3 id="ms-account-display-heading"><?php echo th('account.display.heading'); ?></h3>
				<label class="ms-account-check">
					<input type="checkbox" id="acct_view_restricted"<?php echo $viewRestricted ? ' checked' : ''; ?>>
					<span><?php echo th('account.display.show_restricted'); ?></span>
				</label>
				<p class="ms-account-labels"><?php echo choosology_label_settings_link('classic'); ?></p>
				<div class="ms-account-pair">
					<fieldset class="ms-account-datefmt">
						<legend class="ms-account-label"><?php echo th('account.display.date_format'); ?></legend>
						<label class="ms-account-check">
							<input type="radio" name="acct_date_format" id="acct_date_format_mdy" value="mdy"<?php echo $dateFmt === 'mdy' ? ' checked' : ''; ?>>
							<span><?php echo th('account.display.date_mdy'); ?></span>
						</label>
						<label class="ms-account-check">
							<input type="radio" name="acct_date_format" id="acct_date_format_dmy" value="dmy"<?php echo $dateFmt === 'dmy' ? ' checked' : ''; ?>>
							<span><?php echo th('account.display.date_dmy'); ?></span>
						</label>
					</fieldset>
					<fieldset class="ms-account-datefmt">
						<legend class="ms-account-label"><?php echo th('account.display.interface'); ?></legend>
						<label class="ms-account-check">
							<input type="radio" name="acct_ui_mode" id="acct_ui_mode_classic" value="classic"<?php echo $uiMode === 'classic' ? ' checked' : ''; ?>>
							<span><?php echo th('account.display.ui_classic'); ?></span>
						</label>
						<label class="ms-account-check">
							<input type="radio" name="acct_ui_mode" id="acct_ui_mode_lite" value="lite"<?php echo $uiMode === 'lite' ? ' checked' : ''; ?>>
							<span><?php echo th('account.display.ui_lite_named'); ?></span>
						</label>
					</fieldset>
				</div>
				<p class="ms-account-hint"><?php echo th('account.display.ui_hint_classic'); ?></p>
				<fieldset class="ms-account-datefmt ms-account-themes">
					<legend class="ms-account-label"><?php echo th('account.display.theme'); ?></legend>
<?php foreach (choosology_color_theme_names() as $themeKey => $themeName) { ?>
					<label class="ms-account-check">
						<input type="radio" name="acct_color_theme" value="<?php echo $themeKey; ?>"<?php echo $colorTheme === $themeKey ? ' checked' : ''; ?>>
						<span class="ms-account-swatch" data-swatch="<?php echo $themeKey; ?>"></span>
						<span><?php echo htmlspecialchars($themeName, ENT_QUOTES, 'UTF-8'); ?></span>
					</label>
<?php } ?>
				</fieldset>
			</section>

			<section class="ms-account-note ms-account-note--help" aria-labelledby="ms-account-help-heading">
				<h3 id="ms-account-help-heading"><?php echo th('account.help.heading'); ?></h3>
				<label class="ms-account-check">
					<input type="checkbox" id="acct_guide_enabled"<?php echo $guideOn ? ' checked' : ''; ?>>
					<span><?php echo th('account.help.guide'); ?></span>
				</label>
				<label class="ms-account-check">
					<input type="checkbox" id="acct_clipboard_auto"<?php echo $clipboardAutoOn ? ' checked' : ''; ?>>
					<span><?php echo th('account.help.clipboard_classic'); ?></span>
				</label>
			</section>

			</div>
			<section class="ms-account-note ms-account-note--bulletin" aria-labelledby="ms-account-bulletin-heading">
				<h3 id="ms-account-bulletin-heading"><?php echo th('account.bulletin.heading'); ?></h3>
				<div class="ms-account-bulletin">
					<label class="ms-account-check">
						<input type="checkbox" id="acct_newsletter"<?php echo $bulletinOn ? ' checked' : ''; ?>>
						<span><?php echo th('account.bulletin.opt_in'); ?></span>
					</label>
					<div class="ms-account-bulletin-options" id="acct_bulletin_options">
						<p class="ms-account-bulletin-hint"><?php echo th('account.bulletin.carries'); ?></p>
<?php foreach (choosology_bulletin_sections() as $bKey => $bLabel) { ?>
						<label class="ms-account-check">
							<input type="checkbox" class="acct-bulletin-pref" value="<?php echo htmlspecialchars($bKey, ENT_QUOTES, 'UTF-8'); ?>"<?php echo in_array($bKey, $bulletinPrefs, true) ? ' checked' : ''; ?>>
							<span><?php echo htmlspecialchars($bLabel, ENT_QUOTES, 'UTF-8'); ?></span>
						</label>
<?php } ?>
						<p class="ms-account-bulletin-hint"><?php echo th('account.bulletin.how_often'); ?></p>
<?php foreach (choosology_bulletin_frequencies() as $fKey => $fDef) { ?>
						<label class="ms-account-check">
							<input type="radio" name="acct_bulletin_freq" value="<?php echo htmlspecialchars($fKey, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $bulletinFreq === $fKey ? ' checked' : ''; ?>>
							<span><?php echo htmlspecialchars($fDef['label'], ENT_QUOTES, 'UTF-8'); ?></span>
						</label>
<?php } ?>
					</div>
				</div>
			</section>

			</div>

			<section class="ms-account-note ms-account-note--password" aria-labelledby="ms-account-password-heading">
				<h3 id="ms-account-password-heading"><?php echo th('account.password.heading_classic'); ?></h3>
				<div class="ms-account-password-row">
					<div>
						<label class="ms-account-label" for="acct_current_password"><?php echo th('account.password.current'); ?></label>
						<input type="password" id="acct_current_password" autocomplete="current-password">
					</div>
					<div>
						<label class="ms-account-label" for="acct_new_password"><?php echo th('account.password.new'); ?></label>
						<input type="password" id="acct_new_password" autocomplete="new-password">
					</div>
					<div>
						<label class="ms-account-label" for="acct_confirm_password"><?php echo th('account.password.confirm'); ?></label>
						<input type="password" id="acct_confirm_password" autocomplete="new-password">
					</div>
				</div>
				<p class="ms-account-hint"><?php echo th('account.password.keep_hint_classic'); ?></p>
			</section>
		</div>

		<div class="ms-account-actions">
			<button type="button" id="acct_save"><?php echo th('account.save.button_classic'); ?></button>
			<span id="acct_status" aria-live="polite"></span>
		</div>
	</form>

	<details class="ms-account-remove">
		<summary id="ms-account-remove-heading"><?php echo th('account.remove.summary'); ?></summary>
		<p class="ms-account-remove-warn"><?php echo th('account.remove.warn'); ?></p>
		<label class="ms-account-label" for="acct_remove_password"><?php echo th('account.remove.password'); ?></label>
		<input type="password" id="acct_remove_password" autocomplete="current-password">
		<label class="ms-account-check">
			<input type="checkbox" id="acct_remove_confirm">
			<span><?php echo th('account.remove.understand'); ?></span>
		</label>
		<button type="button" id="acct_remove"><?php echo th('account.remove.submit'); ?></button>
		<p id="acct_remove_status" class="ms-account-remove-status" aria-live="polite"></p>
	</details>

	<div id="acct_picmodal" class="acct-picmodal acct-picmodal--hidden" aria-hidden="true">
		<div class="acct-picmodal-backdrop" tabindex="-1"></div>
		<div class="acct-picmodal-panel" role="dialog" aria-modal="true" aria-labelledby="acct_picmodal_title">
			<div class="acct-picmodal-header">
				<h3 id="acct_picmodal_title"><?php echo th('account.picker.title'); ?></h3>
				<button type="button" class="acct-picmodal-x" id="acct_picmodal_close" aria-label="<?php echo ta('common.close'); ?>">&times;</button>
			</div>
			<div class="acct-picbrowser">
				<div class="acct-picbrowser-toolbar">
					<input type="search" id="acct_pic_q" placeholder="<?php echo ta('account.picker.search'); ?>" autocomplete="off">
					<select id="acct_pic_tag" aria-label="<?php echo ta('account.picker.tag_filter'); ?>">
						<option value=""><?php echo th('account.picker.all_tags'); ?></option>
					</select>
				</div>
				<div id="acct_pic_status" class="acct-picbrowser-status" aria-live="polite"></div>
				<div class="acct-picbrowser-scroll">
					<div id="acct_pic_grid" class="acct-picbrowser-grid"></div>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
(function () {
	function acctUrl(path) {
		if (typeof choosologyUrl === "function") {
			return choosologyUrl(path);
		}
		path = String(path || "").replace(/^\//, "");
		return path ? ("/" + path) : "/";
	}

	var tinyBase = window.CHOOSOLOGY_TINYMCE_BASE || acctUrl("scripts/vendor/tinymce-7.6.1");
	var initialAboutHtml = <?php echo json_encode(choosology_html_sanitize((string) ($account['about'] ?? ''), 'bio'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
	/* The editor keeps what the server keeps (lib/html-sanitizer.php). */
	var aboutRules = <?php echo json_encode(choosology_html_editor_config('bio'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
	var accountCleanState = null;
	var accountTouched = false;
	var accountGuardMessage = i18n.t("account.save.unsaved_guard");

	function accountAboutHtml() {
		if (window.tinymce && tinymce.get("acct_about")) {
			return tinymce.get("acct_about").getContent();
		}
		return $("#acct_about").val() || "";
	}

	function bulletinPrefs() {
		return $(".acct-bulletin-pref:checked").map(function () { return this.value; }).get();
	}
	/* The bulletin's options only matter while it's on. */
	function syncBulletinOptions() {
		var on = $("#acct_newsletter").is(":checked");
		$("#acct_bulletin_options").toggleClass("is-off", !on).find("input").prop("disabled", !on);
	}
	$(document).off("change.acctBulletin").on("change.acctBulletin", "#acct_newsletter", syncBulletinOptions);
	syncBulletinOptions();

	/* A theme shows as soon as it's chosen, and goes back to the saved one when the page is left without saving. */
	var savedTheme = <?php echo json_encode($colorTheme); ?>;
	function chosenTheme() {
		return String($("input[name='acct_color_theme']:checked").val() || "");
	}
	function showTheme(theme) {
		if (theme) {
			document.body.setAttribute("data-theme", theme);
		} else {
			document.body.removeAttribute("data-theme");
		}
	}
	$("input[name='acct_color_theme']").on("change", function () { showTheme(chosenTheme()); });
	$(window).off("hashchange.acctTheme").on("hashchange.acctTheme", function () {
		$(window).off("hashchange.acctTheme");
		showTheme(savedTheme);
	});

	function accountState() {
		return JSON.stringify({
			pic: String($("#acct_pic").val() || ""),
			about: accountAboutHtml(),
			viewRestricted: $("#acct_view_restricted").is(":checked") ? "1" : "0",
			dateFormat: String($("input[name='acct_date_format']:checked").val() || "mdy"),
			colorTheme: chosenTheme(),
			guideEnabled: $("#acct_guide_enabled").is(":checked") ? "1" : "0",
			clipboardAuto: $("#acct_clipboard_auto").is(":checked") ? "1" : "0",
			newsletter: $("#acct_newsletter").is(":checked") ? "1" : "0",
			bulletinPrefs: bulletinPrefs().join(","),
			bulletinFreq: String($("input[name='acct_bulletin_freq']:checked").val() || "biweekly"),
			currentPassword: $("#acct_current_password").val() || "",
			newPassword: $("#acct_new_password").val() || "",
			confirmPassword: $("#acct_confirm_password").val() || ""
		});
	}

	function markAccountClean() {
		accountCleanState = accountState();
	}

	function accountHasUnsavedChanges() {
		if (!$(".ms-account-page").length) {
			return false;
		}
		return accountCleanState !== null && accountState() !== accountCleanState;
	}

	function accountConfirmLeave() {
		return !accountHasUnsavedChanges() || window.confirm(accountGuardMessage);
	}

	if (window.__choosologyAccountGuardCapture) {
		document.removeEventListener("mousedown", window.__choosologyAccountGuardCapture, true);
	}
	window.__choosologyAccountGuardCapture = function (e) {
		var target = e.target && e.target.closest ? e.target.closest("a[href], .navbutton, #contextlink") : null;
		if (!target || target.closest(".ms-account-page")) {
			return;
		}
		if (!accountConfirmLeave()) {
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
		}
	};
	document.addEventListener("mousedown", window.__choosologyAccountGuardCapture, true);

	$(window).off("beforeunload.account").on("beforeunload.account", function (e) {
		if (!accountHasUnsavedChanges()) {
			return undefined;
		}
		e.preventDefault();
		e.returnValue = "";
		return "";
	});
	markAccountClean();

	function ensureAccountTiny(callback) {
		if (window.tinymce && typeof tinymce.init === "function") {
			callback();
			return;
		}
		if (window.__choosologyAccountTinyLoading) {
			window.__choosologyAccountTinyQueue = window.__choosologyAccountTinyQueue || [];
			window.__choosologyAccountTinyQueue.push(callback);
			return;
		}
		window.__choosologyAccountTinyLoading = true;
		window.__choosologyAccountTinyQueue = [callback];
		var s = document.createElement("script");
		s.src = tinyBase + "/tinymce.min.js";
		s.async = true;
		s.onload = function () {
			var q = window.__choosologyAccountTinyQueue || [];
			window.__choosologyAccountTinyQueue = [];
			window.__choosologyAccountTinyLoading = false;
			q.forEach(function (cb) { cb(); });
		};
		document.head.appendChild(s);
	}

	function plainAboutText() {
		var html = "";
		if (window.tinymce && tinymce.get("acct_about")) {
			html = tinymce.get("acct_about").getContent({ format: "text" });
		} else {
			html = $("#acct_about").val();
		}
		return String(html || "").replace(/\s+/g, " ").trim();
	}

	function updateAboutCount() {
		$("#acct_about_count").text(plainAboutText().length);
		$("#acct_about_count").toggleClass("ms-account-count--over", plainAboutText().length > 400);
	}

	ensureAccountTiny(function () {
		if (tinymce.get("acct_about")) {
			tinymce.get("acct_about").remove();
		}
		tinymce.init(Object.assign({}, aboutRules, {
			selector: "#acct_about",
			base_url: tinyBase,
			suffix: ".min",
			license_key: "gpl",
			promotion: false,
			menubar: false,
			branding: false,
			height: 230,
			plugins: "lists link autoresize",
			toolbar: "bold italic forecolor backcolor | bullist numlist | link | removeformat",
			setup: function (editor) {
				editor.on("init", function () {
					editor.setContent(initialAboutHtml || "");
					updateAboutCount();
					if (!accountTouched) {
						markAccountClean();
					}
				});
				editor.on("init keyup change input undo redo", updateAboutCount);
				editor.on("keyup change input undo redo", function () {
					accountTouched = true;
				});
			}
		}));
	});
	window.setTimeout(updateAboutCount, 300);

	var picLibrary = null;
	function normalize(s) {
		return String(s || "").toLowerCase();
	}
	function filterPics(items) {
		var q = normalize($("#acct_pic_q").val()).trim();
		var tag = String($("#acct_pic_tag").val() || "").toLowerCase();
		return (items || []).filter(function (it) {
			if (tag) {
				var tags = Array.isArray(it.tags) ? it.tags : [];
				var hasTag = tags.some(function (t) { return String(t).toLowerCase() === tag; });
				if (!hasTag && normalize(it.cat) !== tag) return false;
			}
			if (q) {
				var blob = normalize(it.title) + "\n" + normalize(it.filename) + "\n" + normalize(it.cat);
				if (blob.indexOf(q) === -1) return false;
			}
			return true;
		});
	}
	function redrawPics() {
		if (!picLibrary || !Array.isArray(picLibrary.items)) return;
		var list = filterPics(picLibrary.items);
		var selected = String($("#acct_pic").val() || "");
		var $grid = $("#acct_pic_grid").empty();
		$("#acct_pic_status").text(i18n.t("account.picker.shown", { shown: list.length, total: picLibrary.items.length }));
		list.forEach(function (it) {
			var $tile = $("<button/>", {
				type: "button",
				class: "acct-pic-tile" + (String(it.id) === selected ? " acct-pic-tile--selected" : ""),
				"data-pic-id": String(it.id),
				"data-thumb-url": it.thumbUrl || ""
			});
			$tile.append($("<span/>", { class: "acct-pic-tile-img" }).append($("<img/>", { src: it.thumbUrl || "", alt: "", loading: "lazy" })));
			$tile.append($("<span/>", { class: "acct-pic-tile-cap", text: it.title || ("#" + it.id) }));
			$grid.append($tile);
		});
	}
	function loadPics(callback) {
		if (picLibrary) {
			callback();
			return;
		}
		$.getJSON(acctUrl("ajax/listaccountpics.php")).done(function (res) {
			if (!res || !res.ok) {
				$("#acct_pic_status").text((res && res.error) ? res.error : i18n.t("account.picker.load_failed"));
				return;
			}
			picLibrary = res;
			var tags = Array.isArray(res.tagOptions) ? res.tagOptions : [];
			$("#acct_pic_tag option:gt(0)").remove();
			tags.forEach(function (tag) {
				$("#acct_pic_tag").append($("<option/>").val(tag).text(tag));
			});
			$("#acct_pic_tag").prop("disabled", tags.length < 1);
			callback();
		});
	}
	function openPicModal() {
		$("#acct_picmodal").removeClass("acct-picmodal--hidden").attr("aria-hidden", "false");
		window.dialogOpened($("#acct_picmodal [role=dialog]")[0], closePicModal);
		loadPics(redrawPics);
	}
	function closePicModal() {
		$("#acct_picmodal").addClass("acct-picmodal--hidden").attr("aria-hidden", "true");
		window.dialogClosed($("#acct_picmodal [role=dialog]")[0]);
	}
	$("#acct_pic_open").on("click", openPicModal);
	$("#acct_picmodal_close, #acct_picmodal .acct-picmodal-backdrop").on("click", closePicModal);
	$("#acct_pic_q").on("input", redrawPics);
	$("#acct_pic_tag").on("change", redrawPics);
	$("#acct_pic_grid").on("click", ".acct-pic-tile", function () {
		var id = $(this).attr("data-pic-id") || "";
		var url = $(this).attr("data-thumb-url") || "";
		accountTouched = true;
		$("#acct_pic").val(id);
		$("#acct_pic_frame").removeClass("acct-preview-frame--empty").html($("<img/>", { id: "acct_pic_preview", src: url, alt: "" }));
		closePicModal();
	});
	var pictureHint = $("#acct_pic_hint").text();
	function pictureSaid(text, wrong) {
		$("#acct_pic_hint").toggleClass("ms-account-status--error", !!wrong).text(text);
	}
	$("#acct_pic_upload").on("click", function () {
		$("#acct_pic_file").trigger("click");
	});
	/* Uploaded at once, and used once the page is saved, like one chosen from the library. */
	$("#acct_pic_file").on("change", function () {
		var file = this.files && this.files[0];
		var data = new FormData();
		this.value = "";
		if (!file) return;
		data.append("image", file);
		data.append("use", "profile");
		$("#acct_pic_upload").prop("disabled", true);
		pictureSaid(i18n.t("account.picture.uploading"));
		$.ajax({ type: "POST", url: acctUrl("ajax/uploadresource.php"), data: data, processData: false, contentType: false, dataType: "json" }).done(function (res) {
			if (!res || !res.ok) {
				pictureSaid((res && res.error) || i18n.t("resources.upload_failed"), true);
				return;
			}
			accountTouched = true;
			picLibrary = null;
			$("#acct_pic").val(String(res.id));
			$("#acct_pic_frame").removeClass("acct-preview-frame--empty").html($("<img/>", { id: "acct_pic_preview", src: res.thumbUrl, alt: "" }));
			pictureSaid(i18n.t("account.picture.uploaded"));
		}).fail(function (xhr) {
			pictureSaid(requestErrorText(xhr), true);
		}).always(function () {
			$("#acct_pic_upload").prop("disabled", false);
		});
	});
	$("#acct_pic_clear").on("click", function () {
		accountTouched = true;
		$("#acct_pic").val("");
		$("#acct_pic_frame").addClass("acct-preview-frame--empty").html($("<span/>", { id: "acct_pic_preview", class: "acct-preview-empty", text: i18n.t("account.id.no_image") }));
	});
	$("#ms-account-form").on("input change keyup", "input, textarea", function () {
		accountTouched = true;
	});

	$("#acct_remove").on("click", function () {
		var password = String($("#acct_remove_password").val() || "");
		var $status = $("#acct_remove_status");
		$status.removeClass("ms-account-status--error").text("");
		if (!$("#acct_remove_confirm").is(":checked")) {
			$status.addClass("ms-account-status--error").text(i18n.t("account.remove.check_box"));
			return;
		}
		if (password === "") {
			$status.addClass("ms-account-status--error").text(i18n.t("account.remove.type_password"));
			return;
		}
		if (!window.confirm(i18n.t("account.remove.confirm"))) {
			return;
		}
		$("#acct_remove").prop("disabled", true);
		$.ajax({
			type: "POST",
			url: acctUrl("ajax/removeaccount.php"),
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify({ password: password, confirm: 1 })
		}).done(function (res) {
			if (res && res.ok) {
				window.location.href = acctUrl("index.php");
				return;
			}
			$status.addClass("ms-account-status--error").text((res && res.error) ? res.error : i18n.t("account.remove.nothing_removed"));
			$("#acct_remove").prop("disabled", false);
		}).fail(function () {
			$status.addClass("ms-account-status--error").text(i18n.t("account.remove.nothing_removed"));
			$("#acct_remove").prop("disabled", false);
		});
	});

	$("#acct_save").on("click", function () {
		updateAboutCount();
		if (plainAboutText().length > 400) {
			$("#acct_status").addClass("ms-account-status--error").text(i18n.t("account.bio.over"));
			return;
		}
		if (window.tinymce && tinymce.get("acct_about")) {
			tinymce.get("acct_about").save();
		}
		var payload = {
			pic: $("#acct_pic").val(),
			about: $("#acct_about").val(),
			view_restricted: $("#acct_view_restricted").is(":checked") ? 1 : 0,
			date_format: $("input[name='acct_date_format']:checked").val() || "mdy",
			color_theme: chosenTheme(),
			guide_enabled: $("#acct_guide_enabled").is(":checked") ? 1 : 0,
			clipboard_auto: $("#acct_clipboard_auto").is(":checked") ? 1 : 0,
			newsletter: $("#acct_newsletter").is(":checked") ? 1 : 0,
			bulletin_prefs: bulletinPrefs(),
			bulletin_freq: $("input[name='acct_bulletin_freq']:checked").val() || "biweekly",
			ui_mode: $("input[name='acct_ui_mode']:checked").val() || "classic",
			current_password: $("#acct_current_password").val(),
			new_password: $("#acct_new_password").val(),
			confirm_password: $("#acct_confirm_password").val()
		};
		$("#acct_save").prop("disabled", true);
		$("#acct_status").removeClass("ms-account-status--error").text(i18n.t("account.save.saving"));
		$.ajax({
			type: "POST",
			url: acctUrl("ajax/saveaccount.php"),
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify(payload)
		}).done(function (res) {
			if (res && res.ok) {
				$("#acct_current_password, #acct_new_password, #acct_confirm_password").val("");
				$("#acct_status").text(i18n.t(res.passwordChanged ? "account.save.saved_password" : "account.save.saved"));
				savedTheme = payload.color_theme;
				if (res.date_format) {
					window.CHOOSOLOGY_DATE_FMT = res.date_format;
				}
				if (typeof res.guide_enabled !== "undefined") {
					window.CHOOSOLOGY_GUIDE = res.guide_enabled ? 1 : 0;
					if (!res.guide_enabled && window.ChoosologyGuide) {
						window.ChoosologyGuide.close();
					}
				}
				if (window.tinymce && tinymce.get("acct_about")) {
					tinymce.get("acct_about").save();
				}
				accountTouched = false;
				pictureSaid(pictureHint);
				markAccountClean();
				if (res.ui_mode === "lite" && res.switch_url) {
					window.location.href = res.switch_url;
					return;
				}
				return;
			}
			$("#acct_status").addClass("ms-account-status--error").text((res && res.error) ? res.error : i18n.t("account.save.failed"));
		}).fail(function (xhr) {
			var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : i18n.t("account.save.failed");
			$("#acct_status").addClass("ms-account-status--error").text(msg);
		}).always(function () {
			$("#acct_save").prop("disabled", false);
		});
	});
})();
</script>