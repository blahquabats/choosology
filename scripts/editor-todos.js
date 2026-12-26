/**
 * The graph editor's to-do panel: the open experiment's own list from the Clipboard,
 * pinned to the corner of the graph. Three ways to have it:
 *   - mini:   this panel, with only this experiment's to-dos (the default);
 *   - full:   the whole Clipboard, opened with this experiment's list first;
 *   - hidden: gone; the toolbar's To-dos button (with the open count) brings it back.
 * Mini or hidden is remembered in this browser (localStorage). A to-do can point at one
 * of the experiment's screens (picked before typing, or when editing): hovering it
 * glows that screen's card, and its screen tag slides the graph to the card.
 * While a screen is open to write in, the same panel sits beside its choices instead
 * (attach / detach, called by scripts/screen-editor.js), with that screen picked for new
 * to-dos and its own to-dos first. It shows there even when it is hidden on the graph.
 * Loaded by vised.php;
 * vised/vised.js calls init(advid) once the graph loads. Try-it drafts have no panel.
 * Wording: lang/<locale>/editor.json (editor.todos.*).
 */
(function (window, $) {
	"use strict";

	var STORE_KEY = "choosology_vised_todos";
	var MODES = ["mini", "hidden"];
	var state = { adv: 0, mode: "mini", todos: [], loaded: false, editing: 0, pickerBefore: "0", screen: 0, graphPick: "0" };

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

	/** Pure: this experiment's to-dos, open ones first, and among those screenId's (the server's order otherwise). */
	function listFor(todos, advId, screenId) {
		function rank(t) {
			return (t.done ? 2 : 0) + (screenId > 0 && parseInt(t.screen_id, 10) === screenId ? 0 : 1);
		}
		return (todos || []).filter(function (t) {
			return (parseInt(t.adv_id, 10) || 0) === advId;
		}).map(function (t, i) { return { t: t, i: i }; }).sort(function (a, b) {
			return rank(a.t) - rank(b.t) || a.i - b.i;
		}).map(function (x) { return x.t; });
	}

	/** Pure: how many of a list are still open. */
	function openCount(list) {
		return (list || []).filter(function (t) { return !t.done; }).length;
	}

	/** The experiment's screens from the graph ([] before it loads). */
	function screens() {
		return typeof window.visedTodoScreens === "function" ? (window.visedTodoScreens() || []) : [];
	}

	/** Pure: screen id -> name, for the tags on the items. */
	function screenNames(list) {
		var map = {};
		(list || []).forEach(function (sc) { map[String(sc.id)] = sc.name; });
		return map;
	}

	function screenLabel(sc) {
		var name = sc.name || T("editor.todos.screen_unnamed", { id: sc.id });
		return sc.start ? T("editor.todos.screen_start", { name: name }) : name;
	}

	function highlight(sid, on) {
		if (sid > 0 && typeof window.visedHighlightScreen === "function") {
			window.visedHighlightScreen(sid, on);
		}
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
			'    <div class="vised-todos-row vised-todos-row--screen">' +
			'      <label class="vised-todos-screen-label" for="vised_todo_screen">' + TH("editor.todos.screen_label") + "</label>" +
			'      <select id="vised_todo_screen" class="vised-todos-screen"></select>' +
			"    </div>" +
			'    <div class="vised-todos-row">' +
			'      <input type="text" id="vised_todo_input" class="vised-todos-input" maxlength="500" autocomplete="off"' +
			'        placeholder="' + esc(T("editor.todos.placeholder")) + '" aria-label="' + esc(T("editor.todos.placeholder")) + '">' +
			'      <button type="submit" class="vised-todos-add" id="vised_todo_submit">' + TH("editor.todos.add") + "</button>" +
			'      <button type="button" class="vised-todos-cancel" id="vised_todo_cancel" hidden>' + TH("editor.todos.cancel") + "</button>" +
			"    </div>" +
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
		var names = screenNames(screens());
		var html = '<ul class="vised-todos-list">';
		list.forEach(function (t) {
			var sid = parseInt(t.screen_id, 10) || 0;
			var sname = sid > 0 ? (names[String(sid)] || t.screen_name || T("editor.todos.screen_unnamed", { id: sid })) : "";
			html +=
				'<li class="vised-todo' + (t.done ? " is-done" : "") + (state.editing === t.id ? " is-editing" : "") + '"' +
				' data-todo-id="' + esc(String(t.id)) + '" data-screen-id="' + sid + '">' +
				'<div class="vised-todo-main">' +
				'<label class="vised-todo-label"><input type="checkbox" class="vised-todo-check"' + (t.done ? " checked" : "") + ">" +
				"<span>" + esc(t.body) + "</span></label>" +
				/* While a screen is being written, the graph these slide is out of sight: names only. */
				(sid > 0 && state.screen > 0
					? '<span class="vised-todo-screen' + (sid === state.screen ? " is-here" : "") + '">' + esc(sname) + "</span>"
					: sid > 0
					? '<button type="button" class="vised-todo-screen" data-todo-screen="' + sid + '" title="' + esc(T("editor.todos.screen_jump")) + '">' + esc(sname) + "</button>"
					: "") +
				"</div>" +
				'<button type="button" class="vised-todo-edit" data-todo-edit title="' + esc(T("editor.todos.edit")) + '"' +
				' aria-label="' + esc(T("editor.todos.edit_label", { task: t.body })) + '">&#9998;</button>' +
				'<button type="button" class="vised-todo-x" data-todo-delete title="' + esc(T("editor.todos.remove")) + '"' +
				' aria-label="' + esc(T("editor.todos.remove_label", { task: t.body })) + '">&times;</button></li>';
		});
		return html + "</ul>";
	}

	function render() {
		var list = listFor(state.todos, state.adv, state.screen);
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
		fillScreens();
		if (state.mode === "mini" || state.screen > 0) {
			$p.removeAttr("hidden");
		} else {
			$p.attr("hidden", "hidden");
		}
	}

	/* The screen picker: the whole experiment, then each screen (starting screen first). Keeps the choice. */
	function fillScreens() {
		var $sel = $("#vised_todo_screen");
		if (!$sel.length) {
			return;
		}
		var keep = String($sel.val() || "0");
		var html = '<option value="0">' + TH("editor.todos.screen_whole") + "</option>";
		var found = keep === "0";
		screens().forEach(function (sc) {
			if (String(sc.id) === keep) {
				found = true;
			}
			html += '<option value="' + esc(String(sc.id)) + '">' + esc(screenLabel(sc)) + "</option>";
		});
		/* Rebuild only when the screens changed, so an open dropdown isn't disturbed. */
		if ($sel.data("sig") !== html) {
			$sel.html(html).data("sig", html);
		}
		$sel.val(found ? keep : "0");
	}

	/* Back from editing to adding: empty field, Add button. */
	function stopEditing() {
		if (state.editing) {
			/* The picker goes back to what it showed before editing began. */
			var $sel = $("#vised_todo_screen");
			$sel.val($sel.find('option[value="' + state.pickerBefore + '"]').length ? state.pickerBefore : "0");
		}
		state.editing = 0;
		$("#vised_todo_input").val("");
		$("#vised_todo_submit").html(TH("editor.todos.add"));
		$("#vised_todo_cancel").attr("hidden", "hidden");
		$("#vised_todo_panel .vised-todo").removeClass("is-editing");
	}

	function startEditing(id) {
		var todo = null;
		state.todos.forEach(function (t) {
			if (t.id === id) {
				todo = t;
			}
		});
		if (!todo) {
			return;
		}
		if (!state.editing) {
			state.pickerBefore = String($("#vised_todo_screen").val() || "0");
		}
		state.editing = id;
		fillScreens();
		var sid = String(parseInt(todo.screen_id, 10) || 0);
		var $sel = $("#vised_todo_screen");
		$sel.val($sel.find('option[value="' + sid + '"]').length ? sid : "0");
		$("#vised_todo_input").val(todo.body).trigger("focus");
		$("#vised_todo_submit").html(TH("editor.todos.save"));
		$("#vised_todo_cancel").removeAttr("hidden");
		$("#vised_todo_panel .vised-todo").removeClass("is-editing")
			.filter('[data-todo-id="' + id + '"]').addClass("is-editing");
		setStatus("");
	}

	function setStatus(text) {
		$("#vised_todo_status").text(text || "");
	}

	function apply(res) {
		if (res && res.todos) {
			state.todos = res.todos;
			state.loaded = true;
			var stillThere = state.todos.some(function (t) { return t.id === state.editing; });
			if (state.editing && !stillThere) {
				stopEditing();
			}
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
			var screenId = parseInt($("#vised_todo_screen").val(), 10) || 0;
			highlight(screenId, false);
			var req = state.editing
				? post("edit_todo", { id: state.editing, body: body, screen_id: screenId })
				: post("add_todo", { body: body, adv_id: state.adv, screen_id: screenId });
			req.done(function (res) {
				if (res && res.ok) {
					stopEditing();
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
		$(document).on("click.visedTodos", "#vised_todo_panel [data-todo-edit]", function () {
			startEditing(parseInt($(this).closest(".vised-todo").attr("data-todo-id"), 10) || 0);
		});
		$(document).on("click.visedTodos", "#vised_todo_cancel", function () {
			stopEditing();
		});
		$(document).on("keydown.visedTodos", "#vised_todo_input", function (e) {
			if (e.key === "Escape" && state.editing) {
				e.preventDefault();
				e.stopImmediatePropagation(); /* not the screen editor around it too */
				stopEditing();
			}
		});
		/* Hovering (or tabbing to) a to-do glows its screen; the screen tag slides the graph to it. */
		$(document).on("mouseenter.visedTodos focusin.visedTodos", "#vised_todo_panel .vised-todo", function () {
			highlight(parseInt($(this).attr("data-screen-id"), 10) || 0, true);
		});
		$(document).on("mouseleave.visedTodos focusout.visedTodos", "#vised_todo_panel .vised-todo", function () {
			highlight(parseInt($(this).attr("data-screen-id"), 10) || 0, false);
		});
		$(document).on("click.visedTodos", "#vised_todo_panel [data-todo-screen]", function () {
			var sid = parseInt($(this).attr("data-todo-screen"), 10) || 0;
			if (sid > 0 && typeof window.visedPanToScreen === "function") {
				window.visedPanToScreen(sid);
			}
		});
		/* Picking a screen glows it while the picker has focus. */
		$(document).on("focus.visedTodos", "#vised_todo_screen", fillScreens);
		$(document).on("change.visedTodos focus.visedTodos", "#vised_todo_screen", function () {
			highlight(parseInt($(this).val(), 10) || 0, true);
		});
		$(document).on("blur.visedTodos", "#vised_todo_screen", function () {
			highlight(parseInt($(this).val(), 10) || 0, false);
		});
		/* The graph (re)loaded: new screen names for the picker and the tags. */
		$(document).on("choosology:vised-screens.visedTodos", function () {
			if (state.adv > 0) {
				render();
			}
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

	/** A screen is open to write in: the panel moves into its #screened_todos, with that screen picked. */
	function attach(screenId) {
		var slot = document.getElementById("screened_todos");
		if (state.adv < 1 || !slot) {
			return;
		}
		var $p = ensurePanel();
		if (!state.screen) {
			stopEditing();
			state.graphPick = String($("#vised_todo_screen").val() || "0");
		}
		state.screen = parseInt(screenId, 10) || 0;
		$p.appendTo(slot);
		render();
		if (!state.editing) {
			var $sel = $("#vised_todo_screen");
			$sel.val($sel.find('option[value="' + state.screen + '"]').length ? String(state.screen) : "0");
		}
	}

	/** Back to the graph's corner. keep: the screen editor is only being drawn again. */
	function detach(keep) {
		if (!state.screen) {
			return;
		}
		$panel().appendTo("#editadvwindow");
		if (keep) {
			return;
		}
		stopEditing();
		state.screen = 0;
		render();
		var $sel = $("#vised_todo_screen");
		$sel.val($sel.find('option[value="' + state.graphPick + '"]').length ? state.graphPick : "0");
	}

	/** Called by vised.js for each experiment the editor opens; 0 (a Try-it draft) means no panel. */
	function init(advId) {
		state.adv = parseInt(advId, 10) || 0;
		state.todos = [];
		state.loaded = false;
		state.editing = 0;
		state.screen = 0;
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
		attach: attach,
		detach: detach,
		setMode: setMode,
		normalizeMode: normalizeMode,
		listFor: listFor,
		openCount: openCount,
		screenNames: screenNames,
		STORE_KEY: STORE_KEY
	};
})(window, jQuery);
