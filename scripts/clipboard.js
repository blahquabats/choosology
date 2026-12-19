/**
 * Floating lab clipboard — overlay in front of the current screen.
 * Opens by itself once per visit when the server says so (window.CHOOSOLOGY_CLIPBOARD_AUTO):
 * a first visit, or one after a few days away, unless the member turned that off
 * (lib/visit-helpers.php). Otherwise it opens from Clip in the header.
 */
(function (window, $) {
	"use strict";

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
			'        <p class="clip-modal-eyebrow">Desk clipboard <span class="clip-modal-eyebrow-tag">personal</span></p>' +
			'        <h2 class="clip-modal-title" id="clipboard_modal_title">Clipboard</h2>' +
			'      </div>' +
			'      <button type="button" class="clip-modal-x" id="clipboard_modal_close" aria-label="Close clipboard">&times;</button>' +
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
			.html('<div class="ajaxloader" role="status" aria-label="Loading"></div>');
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

	function renderTodos(todos) {
		if (!todos || !todos.length) {
			return '<p class="clip-empty" id="clip_todos_empty">No to-dos yet.</p><ul class="clip-todos" id="clip_todos"></ul>';
		}
		var html = '<ul class="clip-todos" id="clip_todos">';
		todos.forEach(function (t) {
			html +=
				'<li class="clip-todo' + (t.done ? " is-done" : "") + '" data-todo-id="' + esc(String(t.id)) + '">' +
				'<label class="clip-todo-label">' +
				'<input type="checkbox" class="clip-todo-check"' + (t.done ? " checked" : "") + ">" +
				"<span>" + esc(t.body) + "</span></label>" +
				'<button type="button" class="clip-btn clip-btn--ghost clip-btn--small" data-todo-delete>Remove</button>' +
				"</li>";
		});
		html += "</ul>";
		return html;
	}

	function renderChecklist(items) {
		var visible = (items || []).filter(function (it) {
			return !it.dismissed;
		});
		if (!visible.length) {
			return '<p class="clip-empty">Checklist clear. See Degrees for awards.</p>';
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
				html += '<span class="clip-badge">Complete</span>';
			}
			html +=
				'<button type="button" class="clip-check-x" data-check-dismiss title="Dismiss task" aria-label="Dismiss task: ' + esc(it.label) + '">&times;</button>' +
				"</div></li>";
		});
		html += "</ul>";
		return html;
	}

	function renderHighLevelResults(metrics) {
		var rows = metrics || [];
		if (!rows.length) {
			return (
				'<p class="clip-empty">No experiment results yet. ' +
				'<a class="clip-link" href="#/mystuff/office">Open My Office</a> when you have published work.</p>'
			);
		}
		var top = rows.slice(0, 3);
		var html = '<ul class="clip-results-list">';
		top.forEach(function (m) {
			html +=
				'<li class="clip-results-item">' +
				'<div class="clip-results-title">' + (m.title || "Untitled") + "</div>" +
				'<div class="clip-results-meta">' +
				esc(String(m.play_starts || 0)) + " plays · " +
				esc(String(m.comments || 0)) + " comments · avg " +
				esc(String(m.rating || "NA")) +
				' · <a class="clip-link" href="#/view/' + esc(String(m.id)) + '">View</a>' +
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
			'<p class="clip-scrip-balance">Balance: <strong>' + balHtml + "</strong></p>";
		if (!recent.length) {
			html +=
				'<p class="clip-empty">No transactions yet. Daily check-ins, Degrees, and play earn DataScrip.</p>';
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
		return $("<div/>").html(String(html || "")).text() || "Untitled";
	}

	function plural(n, one, many) {
		return n + " " + (n === 1 ? one : many);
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
					'<span class="clip-muted clip-progress-meta">edited ' + esc(it.edited || "") + "</span>" +
					'<span class="clip-progress-actions">' +
					'<a class="clip-link clip-progress-resume" href="#/edit/' + id + '">Resume</a>' +
					'<span class="clip-sep">·</span>' +
					'<a class="clip-link" href="#/view/' + id + '">Preview</a></span></li>';
			});
			html += "</ul>";
		} else if (last && last.id) {
			html +=
				'<p class="clip-empty">Nothing unpublished right now. ' +
				'<a class="clip-link" href="#/edit/' + esc(String(last.id)) + '">Return to ' + esc(titleText(last.title)) + "</a>.</p>";
		} else {
			html +=
				'<p class="clip-empty">No experiments yet. ' +
				'<a class="clip-link" href="#/mystuff/experiments">Create one</a>.</p>';
		}
		html += '<p class="clip-activity-line"><a class="clip-link" href="#/mystuff/experiments">All experiments</a></p>';
		return html;
	}

	/* After a few days away: what's new since the last visit. */
	function renderSinceVisit(sv) {
		var lines = [];
		(sv.comments || []).forEach(function (c) {
			lines.push('<li><a class="clip-link" href="#/view/' + esc(String(c.id)) + '">' +
				esc(plural(c.count, "new comment", "new comments")) + "</a> on " + esc(titleText(c.title)) + "</li>");
		});
		(sv.ratings || []).forEach(function (r) {
			lines.push('<li><a class="clip-link" href="#/view/' + esc(String(r.id)) + '">' +
				esc(plural(r.count, "new rating", "new ratings")) + "</a> on " + esc(titleText(r.title)) + "</li>");
		});
		(sv.notes || []).forEach(function (n) {
			lines.push('<li>Lab note: <a class="clip-link" href="#/news/' + esc(String(n.id)) + '">' + esc(n.headline) + "</a></li>");
		});
		var html = '<p class="clip-hint">Welcome back. Your last visit was ' + esc(sv.since || "a while ago") + ".</p>";
		html += lines.length
			? '<ul class="clip-since">' + lines.join("") + "</ul>"
			: '<p class="clip-empty">No new comments or ratings on your experiments since then.</p>';
		if (sv.editor && sv.editor.length) {
			html += '<p class="clip-since-sub">New in the editor</p><ul class="clip-since clip-since--editor">';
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
		if (data.since_visit) {
			html +=
				'<section class="clip-section clip-section--since" aria-labelledby="clip_since_h">' +
				'<h3 id="clip_since_h">Since your last visit</h3>' + renderSinceVisit(data.since_visit) + "</section>";
		}
		html +=
			'<section class="clip-section" aria-labelledby="clip_progress_h">' +
			'<h3 id="clip_progress_h">In progress</h3>' + renderInProgress(data.in_progress, data.last_edited) + "</section>" +
			'<section class="clip-section" aria-labelledby="clip_ledger_h">' +
			'<h3 id="clip_ledger_h">Ledger</h3>' +
			'<p class="clip-hint">Recent DataScrip movements.</p>' +
			renderLedger(data.datascrip) + "</section>";
		if (!data.checklist_cleared) {
			html +=
				'<section class="clip-section" aria-labelledby="clip_check_h">' +
				'<h3 id="clip_check_h">New researcher checklist</h3>' +
				'<p class="clip-hint">Complete each item by doing the task. Dismiss anything you skip.</p>' +
				renderChecklist(data.checklist) + "</section>";
		}
		html +=
			'<section class="clip-section" aria-labelledby="clip_pad_h">' +
			'<h3 id="clip_pad_h">Personal notepad</h3>' +
			'<textarea id="clip_pad" class="clip-pad" rows="5" maxlength="50000">' + esc(padBody) + "</textarea>" +
			'<div class="clip-row clip-row--pad-save">' +
			'<span id="clip_pad_status" class="clip-status" aria-live="polite"></span>' +
			'<button type="button" class="clip-btn" id="clip_pad_save">Save note</button></div></section>' +
			'<section class="clip-section" aria-labelledby="clip_todo_h">' +
			'<h3 id="clip_todo_h">To-do list</h3>' +
			'<form id="clip_todo_form" class="clip-todo-form" onsubmit="return false;">' +
			'<input type="text" id="clip_todo_input" class="clip-input" maxlength="500" placeholder="Add a lab task…" autocomplete="off">' +
			'<button type="submit" class="clip-btn" id="clip_todo_add">Add</button></form>' +
			renderTodos(data.todos) + "</section>" +
			'<section class="clip-section" aria-labelledby="clip_results_h">' +
			'<h3 id="clip_results_h">Recent results</h3>' +
			renderHighLevelResults(data.metrics) + "</section>";

		$("#clipboard_modal_body").html(html);
		bindBodyHandlers();
	}

	function refreshTodos(todos) {
		var $section = $("#clip_todo_h").closest(".clip-section");
		$section.find("#clip_todos, #clip_todos_empty").remove();
		$section.append(renderTodos(todos));
	}

	function bindBodyHandlers() {
		$("#clip_pad_save").off("click").on("click", function () {
			var $status = $("#clip_pad_status").text("Saving…");
			post("save_pad", { body: $("#clip_pad").val() }).done(function (res) {
				$status.text(res && res.ok ? "Saved." : ((res && res.error) || "Could not save."));
			}).fail(function () {
				$status.text("Could not save.");
			});
		});

		$("#clip_todo_form").off("submit").on("submit", function (e) {
			e.preventDefault();
			var body = ($("#clip_todo_input").val() || "").trim();
			if (!body) {
				return;
			}
			post("add_todo", { body: body }).done(function (res) {
				if (res && res.ok) {
					$("#clip_todo_input").val("");
					refreshTodos(res.todos || []);
				}
			});
		});

		$("#clipboard_modal_body").off("change.clipTodo").on("change.clipTodo", ".clip-todo-check", function () {
			var id = parseInt($(this).closest(".clip-todo").attr("data-todo-id"), 10) || 0;
			post("toggle_todo", { id: id, done: $(this).is(":checked") ? 1 : 0 }).done(function (res) {
				if (res && res.todos) {
					refreshTodos(res.todos);
				}
			});
		});
		$("#clipboard_modal_body").off("click.clipTodoDel").on("click.clipTodoDel", "[data-todo-delete]", function () {
			var id = parseInt($(this).closest(".clip-todo").attr("data-todo-id"), 10) || 0;
			post("delete_todo", { id: id }).done(function (res) {
				if (res && res.todos) {
					refreshTodos(res.todos);
				}
			});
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
						$section.append('<p class="clip-empty">Checklist cleared' +
							(res.awarded ? ". " + esc(res.awarded) + " added to your Degrees" : "") + ".</p>");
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
						'<p class="clip-hint">' + esc((res && res.error) || "Could not load clipboard.") + "</p>"
					);
					return;
				}
				renderBody(res);
				post("visit_clipboard");
			});
		}).fail(function () {
			finishOpen(function () {
				$("#clipboard_modal_body").html('<p class="clip-hint">Network error loading clipboard.</p>');
			});
		});
		window.CHOOSOLOGY_CLIPBOARD_AUTO = 0;
	}

	function close() {
		var $panel = $("#clipboard_modal .clip-modal-panel");
		$panel.off("transitionend.clipExpand").removeClass("clip-modal-panel--loading").css("max-height", "");
		$("#clipboard_modal").addClass("clip-modal--hidden").attr("aria-hidden", "true");
		$("body").removeClass("clipboard-modal-open");
	}

	function shouldAutoOpen() {
		return isLoggedIn() && Number(window.CHOOSOLOGY_CLIPBOARD_AUTO) === 1;
	}

	function maybeAutoOpen() {
		if (!shouldAutoOpen()) {
			return;
		}
		window.setTimeout(function () {
			open({ auto: true });
		}, 450);
	}

	/** Kept for older callers: whether the Clipboard opens is now decided per visit on the server. */
	function markForceAutoOpenOnNextLoad() {}

	window.ChoosologyClipboard = {
		open: open,
		close: close,
		maybeAutoOpen: maybeAutoOpen,
		markForceAutoOpenOnNextLoad: markForceAutoOpenOnNextLoad,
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
