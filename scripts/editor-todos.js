/**
 * The graph editor's to-do panel: the open experiment's own list from the Clipboard,
 * pinned to the corner of the graph. Three ways to have it:
 *   - mini:   this panel, with only this experiment's to-dos (the default);
 *   - full:   the whole Clipboard, opened with this experiment's list first;
 *   - hidden: gone; the toolbar's To-dos button (with the open count) brings it back.
 * Mini or hidden is remembered in this browser (localStorage). Loaded by vised.php;
 * vised/vised.js calls init(advid) once the graph loads. Try-it drafts have no panel.
 * Wording: lang/<locale>/editor.json (editor.todos.*).
 */
(function (window, $) {
	"use strict";

	var STORE_KEY = "choosology_vised_todos";
	var MODES = ["mini", "hidden"];
	var state = { adv: 0, mode: "mini", todos: [], loaded: false };

	function T(key, params) { return window.i18n.t(key, params); }
	function TH(key, params, html) { return window.i18n.th(key, params, html); }

	function esc(s) {
		return String(s == null ? "" : s)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");
	}

	/** Pure: a stored mode, or the default when it's missing or unknown. */
	function normalizeMode(value) {
		return MODES.indexOf(String(value || "")) !== -1 ? String(value) : "mini";
	}

	function readMode() {
		try {
			return normalizeMode(window.localStorage.getItem(STORE_KEY));
		} catch (e) {
			return "mini";
		}
	}

	function saveMode(mode) {
		try {
			window.localStorage.setItem(STORE_KEY, mode);
		} catch (e) {
			/* Storage can be off; the choice then lasts until the page reloads. */
		}
	}

	/** Pure: this experiment's to-dos, open ones first (the server's order otherwise). */
	function listFor(todos, advId) {
		var mine = (todos || []).filter(function (t) {
			return (parseInt(t.adv_id, 10) || 0) === advId;
		});
		return mine.filter(function (t) { return !t.done; }).concat(mine.filter(function (t) { return !!t.done; }));
	}

	/** Pure: how many of a list are still open. */
	function openCount(list) {
		return (list || []).filter(function (t) { return !t.done; }).length;
	}

	function apiUrl() {
		if (typeof window.choosologyUrlSafeGlobal === "function") {
			return window.choosologyUrlSafeGlobal("ajax/clipboard.php");
		}
		if (typeof window.choosologyUrl === "function") {
			return window.choosologyUrl("ajax/clipboard.php");
		}
		return "ajax/clipboard.php";
	}

	function post(action, payload) {
		payload = payload || {};
		payload.action = action;
		payload.context_adv = state.adv;
		return $.ajax({
			type: "POST",
			url: apiUrl(),
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify(payload)
		});
	}

	function $panel() {
		return $("#vised_todo_panel");
	}

	function ensurePanel() {
		if ($panel().length) {
			return $panel();
		}
		var $host = $("#editadvwindow");
		if (!$host.length) {
			return $();
		}
		var html =
			'<aside id="vised_todo_panel" class="vised-todos" aria-labelledby="vised_todo_h" hidden>' +
			'  <div class="vised-todos-head">' +
			'    <h3 class="vised-todos-title" id="vised_todo_h">' + TH("editor.todos.title") +
			'      <span class="vised-todos-count" aria-hidden="true"></span></h3>' +
			'    <button type="button" class="vised-todos-full" data-todos-full title="' + esc(T("editor.todos.full_title")) + '">' + TH("editor.todos.full") + "</button>" +
			'    <button type="button" class="vised-todos-x" data-todos-hide title="' + esc(T("editor.todos.hide_title")) + '" aria-label="' + esc(T("editor.todos.hide_title")) + '">&times;</button>' +
			"  </div>" +
			'  <div class="vised-todos-body" id="vised_todo_body"></div>' +
			'  <form class="vised-todos-form" id="vised_todo_form" onsubmit="return false;">' +
			'    <input type="text" id="vised_todo_input" class="vised-todos-input" maxlength="500" autocomplete="off"' +
			'      placeholder="' + esc(T("editor.todos.placeholder")) + '" aria-label="' + esc(T("editor.todos.placeholder")) + '">' +
			'    <button type="submit" class="vised-todos-add">' + TH("editor.todos.add") + "</button>" +
			"  </form>" +
			'  <p class="vised-todos-status" id="vised_todo_status" aria-live="polite"></p>' +
			"</aside>";
		$host.append(html);
		return $panel();
	}

	function renderList(list) {
		if (!state.loaded) {
			return '<p class="vised-todos-empty">' + TH("editor.todos.loading") + "</p>";
		}
		if (!list.length) {
			return '<p class="vised-todos-empty">' + TH("editor.todos.empty") + "</p>";
		}
		var html = '<ul class="vised-todos-list">';
		list.forEach(function (t) {
			html +=
				'<li class="vised-todo' + (t.done ? " is-done" : "") + '" data-todo-id="' + esc(String(t.id)) + '">' +
				'<label class="vised-todo-label"><input type="checkbox" class="vised-todo-check"' + (t.done ? " checked" : "") + ">" +
				"<span>" + esc(t.body) + "</span></label>" +
				'<button type="button" class="vised-todo-x" data-todo-delete title="' + esc(T("editor.todos.remove")) + '"' +
				' aria-label="' + esc(T("editor.todos.remove_label", { task: t.body })) + '">&times;</button></li>';
		});
		return html + "</ul>";
	}

	function render() {
		var list = listFor(state.todos, state.adv);
		var open = openCount(list);
		var $btn = $("#vised_todos");
		$btn.attr("aria-pressed", state.mode === "mini" ? "true" : "false")
			.attr("title", T(state.mode === "mini" ? "editor.todos.toggle_hide" : "editor.todos.toggle_show"));
		$btn.find(".vised-todo-button-count").text(open > 0 ? String(open) : "");
		var $p = ensurePanel();
		if (!$p.length) {
			return;
		}
		$p.find(".vised-todos-count").text(open > 0 ? String(open) : "");
		$p.find("#vised_todo_body").html(renderList(list));
		if (state.mode === "mini") {
			$p.removeAttr("hidden");
		} else {
			$p.attr("hidden", "hidden");
		}
	}

	function setStatus(text) {
		$("#vised_todo_status").text(text || "");
	}

	function apply(res) {
		if (res && res.todos) {
			state.todos = res.todos;
			state.loaded = true;
			render();
		}
	}

	function load() {
		post("todos").done(apply).fail(function () {
			state.loaded = true;
			render();
			setStatus(T("editor.todos.load_failed"));
		});
	}

	function setMode(mode) {
		state.mode = normalizeMode(mode);
		saveMode(state.mode);
		render();
	}

	function bind() {
		$(document).off(".visedTodos");
		$(document).on("click.visedTodos", "#vised_todos", function () {
			setMode(state.mode === "mini" ? "hidden" : "mini");
			if (state.mode === "mini") {
				$("#vised_todo_input").trigger("focus");
			}
		});
		$(document).on("keydown.visedTodos", "#vised_todos", function (e) {
			if (e.key === "Enter" || e.key === " ") {
				e.preventDefault();
				$(this).trigger("click");
			}
		});
		$(document).on("click.visedTodos", "#vised_todo_panel [data-todos-hide]", function () {
			setMode("hidden");
			$("#vised_todos").trigger("focus");
		});
		$(document).on("click.visedTodos", "#vised_todo_panel [data-todos-full]", function () {
			if (window.ChoosologyClipboard) {
				window.ChoosologyClipboard.open({ contextAdv: state.adv });
			}
		});
		$(document).on("submit.visedTodos", "#vised_todo_form", function (e) {
			e.preventDefault();
			var $in = $("#vised_todo_input");
			var body = String($in.val() || "").trim();
			if (!body) {
				setStatus(T("editor.todos.need_text"));
				return;
			}
			setStatus("");
			post("add_todo", { body: body, adv_id: state.adv }).done(function (res) {
				if (res && res.ok) {
					$in.val("");
					apply(res);
				} else {
					setStatus((res && res.error) || T("editor.todos.save_failed"));
				}
			}).fail(function () {
				setStatus(T("editor.todos.save_failed"));
			});
		});
		$(document).on("change.visedTodos", "#vised_todo_panel .vised-todo-check", function () {
			var id = parseInt($(this).closest(".vised-todo").attr("data-todo-id"), 10) || 0;
			post("toggle_todo", { id: id, done: $(this).is(":checked") ? 1 : 0 }).done(apply).fail(function () {
				setStatus(T("editor.todos.save_failed"));
			});
		});
		$(document).on("click.visedTodos", "#vised_todo_panel [data-todo-delete]", function () {
			var id = parseInt($(this).closest(".vised-todo").attr("data-todo-id"), 10) || 0;
			post("delete_todo", { id: id }).done(apply).fail(function () {
				setStatus(T("editor.todos.save_failed"));
			});
		});
		/* The full Clipboard changed to-dos: show the same lists here. */
		$(document).on("choosology:todos.visedTodos", function (e, todos) {
			if (state.adv > 0 && todos) {
				state.todos = todos;
				state.loaded = true;
				render();
			}
		});
	}

	/** Called by vised.js for each experiment the editor opens; 0 (a Try-it draft) means no panel. */
	function init(advId) {
		state.adv = parseInt(advId, 10) || 0;
		state.todos = [];
		state.loaded = false;
		if (state.adv < 1) {
			$panel().remove();
			$("#vised_todos").hide();
			$(document).off(".visedTodos");
			return;
		}
		state.mode = readMode();
		bind();
		render();
		load();
	}

	window.ChoosologyEditorTodos = {
		init: init,
		setMode: setMode,
		normalizeMode: normalizeMode,
		listFor: listFor,
		openCount: openCount,
		STORE_KEY: STORE_KEY
	};
})(window, jQuery);
