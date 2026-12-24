/**
 * Floating lab clipboard — overlay in front of the current screen.
 * Opens by itself once per visit when the server says so (window.CHOOSOLOGY_CLIPBOARD_AUTO):
 * a first visit, or one after a few days away, unless the member turned that off
 * (lib/visit-helpers.php). Otherwise it opens from Clip in the header.
 */
(function (window, $) {
	"use strict";

	/* Wording: lang/<locale>/office.json (office.clip.*), sent by index.php. */
	function T(key, params) { return window.i18n.t(key, params); }
	function TH(key, params, html) { return window.i18n.th(key, params, html); }

	/* The experiment the Clipboard was opened from (the graph editor), 0 elsewhere. */
	var contextAdv = 0;

	function apiUrl() {
		if (typeof choosologyUrlSafeGlobal === "function") {
			return choosologyUrlSafeGlobal("ajax/clipboard.php");
		}
		if (typeof choosologyUrl === "function") {
			return choosologyUrl("ajax/clipboard.php");
		}
		return "ajax/clipboard.php";
	}

	function post(action, payload) {
		payload = payload || {};
		payload.action = action;
		if (contextAdv > 0 && payload.context_adv == null) {
			payload.context_adv = contextAdv;
		}
		return $.ajax({
			type: "POST",
			url: apiUrl(),
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify(payload)
		});
	}

	function esc(s) {
		return $("<div/>").text(String(s == null ? "" : s)).html();
	}

	function isLoggedIn() {
		return $("body").attr("data-logged-in") === "1" || $("#clipboard_office_btn").length > 0;
	}

	function prefersReducedMotion() {
		try {
			return !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
		} catch (e) {
			return false;
		}
	}

	function ensureModal() {
		if ($("#clipboard_modal").length) {
			return;
		}
		var html =
			'<div id="clipboard_modal" class="clip-modal clip-modal--hidden" aria-hidden="true">' +
			'  <div class="clip-modal-backdrop" tabindex="-1"></div>' +
			'  <div class="clip-modal-panel" role="dialog" aria-modal="true" aria-labelledby="clipboard_modal_title">' +
			'    <div class="clip-modal-header">' +
			'      <div class="clip-modal-heading">' +
			'        <p class="clip-modal-eyebrow">' + TH("office.clip.eyebrow") + ' <span class="clip-modal-eyebrow-tag">' + TH("office.clip.eyebrow_tag") + '</span></p>' +
			'        <h2 class="clip-modal-title" id="clipboard_modal_title">' + TH("office.clip.title") + '</h2>' +
			'      </div>' +
			'      <button type="button" class="clip-modal-x" id="clipboard_modal_close" aria-label="' + esc(T("office.clip.close")) + '">&times;</button>' +
			'    </div>' +
			'    <div class="clip-modal-body" id="clipboard_modal_body"></div>' +
			'  </div>' +
			'</div>';
		$("body").append(html);
		$("#clipboard_modal_close, #clipboard_modal .clip-modal-backdrop").on("click", close);
		$(document).on("keydown.clipboardModal", function (e) {
			if (e.key === "Escape" && !$("#clipboard_modal").hasClass("clip-modal--hidden")) {
				close();
			}
		});
	}

	function showLoadingState() {
		var $panel = $("#clipboard_modal .clip-modal-panel");
		$panel
			.addClass("clip-modal-panel--loading")
			.off("transitionend.clipExpand")
			.css("max-height", "");
		$("#clipboard_modal_body")
			.addClass("clip-modal-body--loading")
			.html('<div class="ajaxloader" role="status" aria-label="' + esc(T("office.clip.loading")) + '"></div>');
	}

	/** After content is in the DOM, grow the panel from the compact loading height. */
	function expandPanelAfterLoad() {
		var $panel = $("#clipboard_modal .clip-modal-panel");
		var $body = $("#clipboard_modal_body");
		$body.removeClass("clip-modal-body--loading");
		if (!$panel.length) {
			return;
		}
		if (prefersReducedMotion()) {
			$panel.removeClass("clip-modal-panel--loading").css("max-height", "");
			return;
		}
		var startH = $panel.outerHeight();
		$panel.css("max-height", startH + "px");
		$panel.removeClass("clip-modal-panel--loading");
		var targetH = Math.min($panel.prop("scrollHeight") + 2, window.innerHeight - 80);
		requestAnimationFrame(function () {
			requestAnimationFrame(function () {
				$panel.css("max-height", Math.max(startH, targetH) + "px");
			});
		});
		$panel.off("transitionend.clipExpand").on("transitionend.clipExpand", function (e) {
			if (e.target !== $panel[0]) {
				return;
			}
			$panel.off("transitionend.clipExpand").css("max-height", "");
		});
	}

	/* One list of to-dos (shared with the graph editor's small panel). */
	function todoItemsHtml(todos) {
		var html = '<ul class="clip-todos">';
		(todos || []).forEach(function (t) {
			html +=
				'<li class="clip-todo' + (t.done ? " is-done" : "") + '" data-todo-id="' + esc(String(t.id)) + '">' +
				'<label class="clip-todo-label">' +
				'<input type="checkbox" class="clip-todo-check"' + (t.done ? " checked" : "") + ">" +
				"<span>" + esc(t.body) + "</span></label>" +
				(t.screen_name ? '<span class="clip-todo-screen" title="' + esc(T("office.clip.todo_screen_title")) + '">' + esc(t.screen_name) + "</span>" : "") +
				'<span class="clip-todo-actions">' +
				'<button type="button" class="clip-btn clip-btn--ghost clip-btn--small" data-todo-edit>' + TH("office.clip.todo_edit") + "</button>" +
				'<button type="button" class="clip-btn clip-btn--ghost clip-btn--small" data-todo-delete>' + TH("office.clip.todo_remove") + "</button>" +
				"</span></li>";
		});
		return html + "</ul>";
	}

	/* Every list: general first, each experiment after (the editor's experiment ahead of all). */
	function renderTodoGroups(groups) {
		groups = groups || [];
		if (!groups.length) {
			return '<p class="clip-empty" id="clip_todos_empty">' + TH("office.clip.todo_empty") + "</p>";
		}
		var html = "";
		groups.forEach(function (g) {
			var adv = parseInt(g.adv_id, 10) || 0;
			var name = adv > 0 ? (g.title || T("office.clip.untitled")) : T("office.clip.todo_group_general");
			html += '<div class="clip-todo-group' + (g.current ? " is-current" : "") + '" data-adv-id="' + adv + '">' +
				'<h4 class="clip-todo-group-title"><span class="clip-todo-group-name">' + esc(name) + "</span>";
			if (g.current) {
				html += ' <span class="clip-todo-group-tag">' + TH("office.clip.todo_group_current") + "</span>";
			} else if (adv > 0) {
				html += ' <a class="clip-link clip-todo-group-open" href="#/edit/' + adv + '">' + TH("office.clip.todo_group_open") + "</a>";
			}
			html += "</h4>";
			html += (g.todos && g.todos.length)
				? todoItemsHtml(g.todos)
				: '<p class="clip-empty">' + TH("office.clip.todo_group_empty") + "</p>";
			html += "</div>";
		});
		return html;
	}

	/* Which list a new to-do goes on: General, or one of the member's experiments. */
	function renderTodoTarget(targets) {
		var list = (targets || []).slice();
		if (contextAdv > 0) {
			list.sort(function (a, b) {
				return (parseInt(b.id, 10) === contextAdv) - (parseInt(a.id, 10) === contextAdv);
			});
		}
		var html = '<select id="clip_todo_target" class="clip-select" aria-label="' + esc(T("office.clip.todo_target_label")) + '">' +
			'<option value="0"' + (contextAdv > 0 ? "" : " selected") + ">" + TH("office.clip.todo_group_general") + "</option>";
		list.forEach(function (t) {
			var id = parseInt(t.id, 10) || 0;
			html += '<option value="' + id + '"' + (id === contextAdv ? " selected" : "") + ">" + esc(t.title || T("office.clip.untitled")) + "</option>";
		});
		return html + "</select>";
	}

	/* Tell anything else showing to-dos (the editor's small panel) that they changed. */
	function announceTodos(res) {
		if (res && res.todos) {
			$(document).trigger("choosology:todos", [res.todos]);
		}
	}

	function renderChecklist(items) {
		var visible = (items || []).filter(function (it) {
			return !it.dismissed;
		});
		if (!visible.length) {
			return '<p class="clip-empty">' + TH("office.clip.check_clear") + '</p>';
		}
		var html = '<ul class="clip-checklist" id="clip_checklist">';
		visible.forEach(function (it) {
			html +=
				'<li class="clip-check-item' + (it.completed ? " is-done" : "") + '" data-item-key="' + esc(it.key) + '">' +
				'<div class="clip-check-main">' +
				'<span class="clip-check-label">' + esc(it.label) + "</span>" +
				'<span class="clip-check-hint">' + esc(it.hint) + "</span>" +
				'</div><div class="clip-check-actions">';
			if (it.completed) {
				html += '<span class="clip-badge">' + TH("office.clip.check_complete") + '</span>';
			}
			html +=
				'<button type="button" class="clip-check-x" data-check-dismiss title="' + esc(T("office.clip.check_dismiss")) + '" aria-label="' + esc(T("office.clip.check_dismiss_label", { task: it.label })) + '">&times;</button>' +
				"</div></li>";
		});
		html += "</ul>";
		return html;
	}

	function renderHighLevelResults(metrics) {
		var rows = metrics || [];
		if (!rows.length) {
			return (
				'<p class="clip-empty">' + TH("office.clip.results_empty", {}, { link_start: '<a class="clip-link" href="#/mystuff/office">', link_end: "</a>" }) + "</p>"
			);
		}
		var top = rows.slice(0, 3);
		var html = '<ul class="clip-results-list">';
		top.forEach(function (m) {
			html +=
				'<li class="clip-results-item">' +
				'<div class="clip-results-title">' + (m.title || esc(T("office.clip.untitled"))) + "</div>" +
				'<div class="clip-results-meta">' +
				TH("office.clip.results_meta", { plays: parseInt(m.play_starts, 10) || 0, comments: parseInt(m.comments, 10) || 0, rating: String(m.rating || "NA") }) +
				' · <a class="clip-link" href="#/view/' + esc(String(m.id)) + '">' + TH("office.clip.view") + '</a>' +
				"</div></li>";
		});
		html += "</ul>";
		return html;
	}

	function datascripSignUrl(ds) {
		if (ds && ds.sign_url) {
			return String(ds.sign_url);
		}
		if (typeof choosologyUrlSafeGlobal === "function") {
			return choosologyUrlSafeGlobal("images/datascrip.png");
		}
		if (typeof choosologyUrl === "function") {
			return choosologyUrl("images/datascrip.png");
		}
		return "/images/datascrip.png";
	}

	function datascripIconHtml(ds) {
		return (
			'<img class="datascrip-sign" src="' + esc(datascripSignUrl(ds)) +
			'" alt="DataScrip" width="14" height="12" decoding="async">'
		);
	}

	function datascripAmountHtml(ds, amount) {
		var n = Math.abs(parseInt(amount, 10) || 0);
		return datascripIconHtml(ds) + "&nbsp;" + esc(String(n));
	}

	function renderLedger(datascrip) {
		var ds = datascrip || {};
		var balHtml = ds.formatted_html
			? String(ds.formatted_html)
			: datascripAmountHtml(ds, ds.balance || 0);
		var recent = ds.recent || [];
		var html =
			'<p class="clip-scrip-balance">' + TH("office.clip.balance", {}, { amount: balHtml }) + "</p>";
		if (!recent.length) {
			html +=
				'<p class="clip-empty">' + TH("office.clip.ledger_empty") + '</p>';
		} else {
			html += '<ul class="clip-ledger-list">';
			recent.forEach(function (row) {
				var amt = parseInt(row.amount, 10) || 0;
				var sign = amt >= 0 ? "+" : "−";
				html +=
					'<li class="clip-ledger-item">' +
					'<span class="clip-ledger-amt' + (amt >= 0 ? " is-credit" : " is-debit") + '">' +
					sign + datascripAmountHtml(ds, amt) + "</span>" +
					'<span class="clip-ledger-memo">' + esc(row.label || row.memo || row.reason_key || "") + "</span>" +
					"</li>";
			});
			html += "</ul>";
		}
		return html;
	}

	/* Titles arrive as stored HTML; show them as plain text. */
	function titleText(html) {
		return $("<div/>").html(String(html || "")).text() || T("office.clip.untitled");
	}

	/* In-progress (unpublished) experiments, most recently edited first, each with Resume. */
	function renderInProgress(items, last) {
		var html = "";
		if (items && items.length) {
			html += '<ul class="clip-progress" id="clip_progress">';
			items.forEach(function (it) {
				var id = esc(String(it.id));
				html +=
					'<li class="clip-progress-item">' +
					'<span class="clip-progress-title">' + esc(titleText(it.title)) + "</span>" +
					'<span class="clip-muted clip-progress-meta">' + TH("office.clip.edited", { when: it.edited || "" }) +
					((parseInt(it.todo_open, 10) || 0) > 0 ? ' <span class="clip-sep">·</span>' + TH("office.clip.todo_open", { count: parseInt(it.todo_open, 10) }) : "") +
					"</span>" +
					'<span class="clip-progress-actions">' +
					'<a class="clip-link clip-progress-resume" href="#/edit/' + id + '">' + TH("office.clip.resume") + '</a>' +
					'<span class="clip-sep">·</span>' +
					'<a class="clip-link" href="#/view/' + id + '">' + TH("office.clip.preview") + '</a></span></li>';
			});
			html += "</ul>";
		} else if (last && last.id) {
			html +=
				'<p class="clip-empty">' + TH("office.clip.nothing_unpublished", { title: titleText(last.title) }, { link_start: '<a class="clip-link" href="#/edit/' + esc(String(last.id)) + '">', link_end: "</a>" }) + "</p>";
		} else {
			html +=
				'<p class="clip-empty">' + TH("office.clip.no_experiments", {}, { link_start: '<a class="clip-link" href="#/mystuff/experiments">', link_end: "</a>" }) + "</p>";
		}
		html += '<p class="clip-activity-line"><a class="clip-link" href="#/mystuff/experiments">' + TH("office.clip.all_experiments") + '</a></p>';
		return html;
	}

	/* After a few days away: what's new since the last visit. */
	function renderSinceVisit(sv) {
		var lines = [];
		(sv.comments || []).forEach(function (c) {
			lines.push("<li>" + TH("office.clip.on_title", { title: titleText(c.title) }, { link: '<a class="clip-link" href="#/view/' + esc(String(c.id)) + '/comments">' + TH("office.clip.new_comments", { count: c.count }) + "</a>" }) + "</li>");
		});
		(sv.ratings || []).forEach(function (r) {
			lines.push("<li>" + TH("office.clip.on_title", { title: titleText(r.title) }, { link: '<a class="clip-link" href="#/view/' + esc(String(r.id)) + '">' + TH("office.clip.new_ratings", { count: r.count }) + "</a>" }) + "</li>");
		});
		(sv.notes || []).forEach(function (n) {
			lines.push("<li>" + TH("office.clip.lab_note", {}, { link: '<a class="clip-link" href="#/news/' + esc(String(n.id)) + '">' + esc(n.headline) + "</a>" }) + "</li>");
		});
		var html = '<p class="clip-hint">' + TH("office.clip.welcome_back", { since: sv.since || T("office.clip.since_unknown") }) + "</p>";
		html += lines.length
			? '<ul class="clip-since">' + lines.join("") + "</ul>"
			: '<p class="clip-empty">' + TH("office.clip.since_nothing") + '</p>';
		if (sv.editor && sv.editor.length) {
			html += '<p class="clip-since-sub">' + TH("office.clip.editor_new") + '</p><ul class="clip-since clip-since--editor">';
			sv.editor.forEach(function (t) {
				html += "<li>" + esc(t) + "</li>";
			});
			html += "</ul>";
		}
		return html;
	}

	function renderBody(data) {

		var padBody = (data.pad && data.pad.body) ? data.pad.body : "";
		var html = "";
		var todoSection =
			'<section class="clip-section clip-section--todos" aria-labelledby="clip_todo_h">' +
			'<h3 id="clip_todo_h">' + TH("office.clip.todo_title") + '</h3>' +
			'<form id="clip_todo_form" class="clip-todo-form" onsubmit="return false;">' +
			'<input type="text" id="clip_todo_input" class="clip-input" maxlength="500" placeholder="' + esc(T("office.clip.todo_placeholder")) + '" autocomplete="off">' +
			renderTodoTarget(data.todo_targets) +
			'<button type="submit" class="clip-btn" id="clip_todo_add">' + TH("office.clip.todo_add") + '</button></form>' +
			'<div id="clip_todo_groups">' + renderTodoGroups(data.todo_groups) + "</div></section>";
		/* Opened from the graph editor: that experiment's to-dos come first. */
		if (contextAdv > 0) {
			html += todoSection;
		}
		if (data.since_visit) {
			html +=
				'<section class="clip-section clip-section--since" aria-labelledby="clip_since_h">' +
				'<h3 id="clip_since_h">' + TH("office.clip.since_title") + '</h3>' + renderSinceVisit(data.since_visit) + "</section>";
		}
		html +=
			'<section class="clip-section" aria-labelledby="clip_progress_h">' +
			'<h3 id="clip_progress_h">' + TH("office.clip.progress_title") + '</h3>' + renderInProgress(data.in_progress, data.last_edited) + "</section>" +
			'<section class="clip-section" aria-labelledby="clip_ledger_h">' +
			'<h3 id="clip_ledger_h">' + TH("office.clip.ledger_title") + '</h3>' +
			'<p class="clip-hint">' + TH("office.clip.ledger_hint") + '</p>' +
			renderLedger(data.datascrip) + "</section>";
		if (!data.checklist_cleared) {
			html +=
				'<section class="clip-section" aria-labelledby="clip_check_h">' +
				'<h3 id="clip_check_h">' + TH("office.clip.check_title") + '</h3>' +
				'<p class="clip-hint">' + TH("office.clip.check_hint") + '</p>' +
				renderChecklist(data.checklist) + "</section>";
		}
		html +=
			'<section class="clip-section" aria-labelledby="clip_pad_h">' +
			'<h3 id="clip_pad_h">' + TH("office.clip.pad_title") + '</h3>' +
			'<textarea id="clip_pad" class="clip-pad" rows="5" maxlength="50000">' + esc(padBody) + "</textarea>" +
			'<div class="clip-row clip-row--pad-save">' +
			'<span id="clip_pad_status" class="clip-status" aria-live="polite"></span>' +
			'<button type="button" class="clip-btn" id="clip_pad_save">' + TH("office.clip.pad_save") + '</button></div></section>' +
			(contextAdv > 0 ? "" : todoSection) +
			'<section class="clip-section" aria-labelledby="clip_results_h">' +
			'<h3 id="clip_results_h">' + TH("office.clip.results_title") + '</h3>' +
			renderHighLevelResults(data.metrics) + "</section>";

		$("#clipboard_modal_body").html(html);
		bindBodyHandlers();
	}

	function refreshTodos(res) {
		if (!res || !res.todo_groups) {
			return;
		}
		$("#clip_todo_groups").html(renderTodoGroups(res.todo_groups));
		announceTodos(res);
	}

	function bindBodyHandlers() {
		$("#clip_pad_save").off("click").on("click", function () {
			var $status = $("#clip_pad_status").text(T("office.clip.saving"));
			post("save_pad", { body: $("#clip_pad").val() }).done(function (res) {
				$status.text(res && res.ok ? T("office.clip.saved") : ((res && res.error) || T("office.clip.save_failed")));
			}).fail(function () {
				$status.text(T("office.clip.save_failed"));
			});
		});

		$("#clip_todo_form").off("submit").on("submit", function (e) {
			e.preventDefault();
			var body = ($("#clip_todo_input").val() || "").trim();
			if (!body) {
				return;
			}
			var advId = parseInt($("#clip_todo_target").val(), 10) || 0;
			post("add_todo", { body: body, adv_id: advId }).done(function (res) {
				if (res && res.ok) {
					$("#clip_todo_input").val("").trigger("focus");
					refreshTodos(res);
				}
			});
		});

		$("#clipboard_modal_body").off("change.clipTodo").on("change.clipTodo", ".clip-todo-check", function () {
			var id = parseInt($(this).closest(".clip-todo").attr("data-todo-id"), 10) || 0;
			post("toggle_todo", { id: id, done: $(this).is(":checked") ? 1 : 0 }).done(refreshTodos);
		});
		/* Edit a to-do's words in place: Enter saves, Escape puts it back (its screen stays as it is). */
		$("#clipboard_modal_body").off("click.clipTodoEdit").on("click.clipTodoEdit", "[data-todo-edit]", function () {
			var $li = $(this).closest(".clip-todo");
			if ($li.hasClass("is-editing")) {
				return;
			}
			var $span = $li.find(".clip-todo-label span");
			var $edit = $('<form class="clip-todo-edit" onsubmit="return false;">' +
				'<input type="text" class="clip-input clip-todo-edit-input" maxlength="500" aria-label="' + esc(T("office.clip.todo_edit_label")) + '">' +
				'<button type="submit" class="clip-btn clip-btn--small">' + TH("office.clip.todo_save") + "</button>" +
				'<button type="button" class="clip-btn clip-btn--ghost clip-btn--small" data-todo-edit-cancel>' + TH("office.clip.todo_cancel") + "</button></form>");
			$edit.find("input").val($span.text());
			$li.addClass("is-editing").find(".clip-todo-label").after($edit);
			$edit.find("input").trigger("focus");
		});
		$("#clipboard_modal_body").off("click.clipTodoEditCancel").on("click.clipTodoEditCancel", "[data-todo-edit-cancel]", function () {
			$(this).closest(".clip-todo").removeClass("is-editing").find(".clip-todo-edit").remove();
		});
		$("#clipboard_modal_body").off("keydown.clipTodoEdit").on("keydown.clipTodoEdit", ".clip-todo-edit-input", function (e) {
			if (e.key === "Escape") {
				e.preventDefault();
				e.stopPropagation();
				$(this).closest(".clip-todo").removeClass("is-editing").find(".clip-todo-edit").remove();
			}
		});
		$("#clipboard_modal_body").off("submit.clipTodoEdit").on("submit.clipTodoEdit", ".clip-todo-edit", function (e) {
			e.preventDefault();
			var id = parseInt($(this).closest(".clip-todo").attr("data-todo-id"), 10) || 0;
			var body = String($(this).find("input").val() || "").trim();
			if (!body) {
				return;
			}
			post("edit_todo", { id: id, body: body }).done(refreshTodos);
		});
		$("#clipboard_modal_body").off("click.clipTodoDel").on("click.clipTodoDel", "[data-todo-delete]", function () {
			var id = parseInt($(this).closest(".clip-todo").attr("data-todo-id"), 10) || 0;
			post("delete_todo", { id: id }).done(refreshTodos);
		});
		$("#clipboard_modal_body").off("click.clipCheck").on("click.clipCheck", "[data-check-dismiss]", function () {
			var $item = $(this).closest(".clip-check-item");
			post("dismiss_checklist", { item_key: $item.attr("data-item-key") }).done(function (res) {
				if (!res || !res.ok) {
					return;
				}
				$item.slideUp(120, function () {
					$(this).remove();
					if (res.cleared) {
						/* Last item gone: the checklist leaves for good. */
						var $section = $("#clip_check_h").closest(".clip-section");
						$section.find(".clip-hint, #clip_checklist, .clip-empty").remove();
						$section.append('<p class="clip-empty">' +
							(res.awarded ? TH("office.clip.check_cleared_award", { degree: res.awarded }) : TH("office.clip.check_cleared")) + "</p>");
					}
				});
			});
		});
		$("#clipboard_modal_body").off("click.clipCheckDone");
		$("#clipboard_modal_body").off("click.clipNav").on("click.clipNav", "a.clip-link", function () {
			/* allow navigation; close overlay so destination is visible */
			close();
		});
	}

	function open(opts) {
		opts = opts || {};
		if (!isLoggedIn()) {
			return;
		}
		/* From the graph editor: { contextAdv: id } files new to-dos under that experiment by default. */
		contextAdv = parseInt(opts.contextAdv, 10) || 0;
		ensureModal();
		showLoadingState();
		$("#clipboard_modal").removeClass("clip-modal--hidden").attr("aria-hidden", "false");
		$("body").addClass("clipboard-modal-open");
		if (window.ChoosologyGuide) {
			window.ChoosologyGuide.signal("clipboard");
		}
		var openedAt = Date.now();
		/* Keep the spinner visible briefly so the expand animation can read on fast local loads. */
		var MIN_LOAD_MS = prefersReducedMotion() ? 0 : 320;
		function finishOpen(renderFn) {
			var wait = Math.max(0, MIN_LOAD_MS - (Date.now() - openedAt));
			window.setTimeout(function () {
				if ($("#clipboard_modal").hasClass("clip-modal--hidden")) {
					return;
				}
				renderFn();
				expandPanelAfterLoad();
			}, wait);
		}
		post("summary", opts.auto ? { auto: 1 } : {}).done(function (res) {
			finishOpen(function () {
				if (!res || !res.ok) {
					$("#clipboard_modal_body").html(
						'<p class="clip-hint">' + esc((res && res.error) || T("office.clip.load_failed")) + "</p>"
					);
					return;
				}
				renderBody(res);
				if (contextAdv > 0) {
					$("#clip_todo_input").trigger("focus");
				}
				post("visit_clipboard");
			});
		}).fail(function () {
			finishOpen(function () {
				$("#clipboard_modal_body").html('<p class="clip-hint">' + TH("office.clip.load_network") + '</p>');
			});
		});
		window.CHOOSOLOGY_CLIPBOARD_AUTO = 0;
	}

	function close() {
		var wasOpen = $("#clipboard_modal").length && !$("#clipboard_modal").hasClass("clip-modal--hidden");
		var $panel = $("#clipboard_modal .clip-modal-panel");
		$panel.off("transitionend.clipExpand").removeClass("clip-modal-panel--loading").css("max-height", "");
		$("#clipboard_modal").addClass("clip-modal--hidden").attr("aria-hidden", "true");
		$("body").removeClass("clipboard-modal-open");
		if (wasOpen) {
			$(document).trigger("choosology:clipboard-closed");
		}
		contextAdv = 0;
	}

	function shouldAutoOpen() {
		return isLoggedIn() && Number(window.CHOOSOLOGY_CLIPBOARD_AUTO) === 1;
	}

	function maybeAutoOpen() {
		if (!shouldAutoOpen()) {
			return;
		}
		window.setTimeout(function () {
			var guide = window.ChoosologyGuide;
			if (!guide) {
				open({ auto: true });
				return;
			}
			/* The Lab guide goes first. The Clipboard then waits for the next time the page is opened. */
			guide.whenDecided(function (speaking) {
				if (!speaking && shouldAutoOpen()) {
					open({ auto: true });
				}
			});
		}, 450);
	}

	window.ChoosologyClipboard = {
		open: open,
		close: close,
		post: post,
		todoItemsHtml: todoItemsHtml,
		maybeAutoOpen: maybeAutoOpen,
		shouldAutoOpen: shouldAutoOpen
	};

	$(function () {
		$(document).on("click", "#clipboard_office_btn", function (e) {
			e.preventDefault();
			e.stopPropagation();
			open({ auto: false });
		});
		maybeAutoOpen();
	});
})(window, jQuery);
