/**
 * Choosology messaging UI — inbox center + slim recent-messages modal.
 */
(function (window, $) {
	"use strict";

	function apiUrl() {
		if (typeof choosologyUrlSafe === "function") {
			return choosologyUrlSafe("ajax/messages.php");
		}
		if (typeof choosologyUrl === "function") {
			return choosologyUrl("ajax/messages.php");
		}
		return "ajax/messages.php";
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

	function T(key, params) {
		return window.i18n.t(key, params);
	}

	/* Plain-text label for a message type pill; unknown types show as stored. */
	function typeLabel(type) {
		switch (type) {
			case "system":
				return T("messages.clic.type.system");
			case "digest":
				return T("messages.clic.type.digest");
			case "report":
				return T("messages.clic.type.report");
			case "follow":
				return T("messages.clic.type.follow");
		}
		return String(type || "");
	}

	/* "Re: <subject>", unless the subject already starts with the reply prefix (or English "Re:"). */
	function replySubject(subject) {
		var prefix = T("messages.compose.reply_subject", { subject: "" }).trim().toLowerCase();
		var lower = String(subject).toLowerCase();
		if ((prefix && lower.indexOf(prefix) === 0) || lower.indexOf("re:") === 0) {
			return subject;
		}
		return T("messages.compose.reply_subject", { subject: subject });
	}

	var CLIC_THEMES = (window.ChoosologyUtils && window.ChoosologyUtils.CLIC_THEMES)
		? window.ChoosologyUtils.CLIC_THEMES.slice()
		: ["amber", "violet", "slate"];

	function getClicTheme() {
		try {
			var stored = localStorage.getItem("clicTheme");
			if (window.ChoosologyUtils && window.ChoosologyUtils.normalizeClicTheme) {
				return window.ChoosologyUtils.normalizeClicTheme(stored);
			}
			if (stored && CLIC_THEMES.indexOf(stored) >= 0) {
				return stored;
			}
		} catch (ignore) {}
		return "amber";
	}

	function applyClicTheme(theme) {
		if (window.ChoosologyUtils && window.ChoosologyUtils.normalizeClicTheme) {
			theme = window.ChoosologyUtils.normalizeClicTheme(theme);
		} else {
			theme = CLIC_THEMES.indexOf(theme) >= 0 ? theme : "amber";
		}
		try {
			localStorage.setItem("clicTheme", theme);
		} catch (ignore) {}
		$("#msg_center, #msg_quick_modal, #msg_login_notify_btn").attr("data-clic-theme", theme);
		$(".clic-theme-opt").removeClass("is-active").filter('[data-clic-theme="' + theme + '"]').addClass("is-active");
	}

	function bindClicThemePicker(root) {
		if (!root) {
			return;
		}
		root.addEventListener("click", function (e) {
			var btn = e.target.closest(".clic-theme-opt");
			if (!btn) {
				return;
			}
			applyClicTheme(btn.getAttribute("data-clic-theme"));
		});
	}

	function updateBadges(unread) {
		var info = (window.ChoosologyUtils && window.ChoosologyUtils.formatUnreadBadge)
			? window.ChoosologyUtils.formatUnreadBadge(unread)
			: null;
		var n = info ? info.count : (parseInt(unread, 10) || 0);
		var $badge = $("#msg_unread_badge");
		if (!$badge.length) {
			return;
		}
		if (n > 0) {
			var badgeText = info ? info.badgeText : (n > 99 ? "99+" : String(n));
			$badge.text(badgeText).removeAttr("hidden");
			$badge.closest(".msg-login-notify").attr("data-unread", String(n));
		} else {
			$badge.attr("hidden", "hidden").text("");
			$badge.closest(".msg-login-notify").attr("data-unread", "0");
		}
		$badge.closest(".msg-login-notify").attr("aria-label", T("common.header.clic_label", { n: n }));
	}

	function refreshUnread() {
		return post("unread").done(function (res) {
			if (res && res.ok) {
				updateBadges(res.unread);
			}
		});
	}

	var activeCenter = null;

	function refreshMountedCenter() {
		if (activeCenter && activeCenter.root && $.contains(document.documentElement, activeCenter.root)) {
			activeCenter.reload();
		}
	}

	/* ---------- Full Messages center (My Office / CLIC) ---------- */
	function initCenter(root) {
		if (!root || root.getAttribute("data-msg-bound") === "1") {
			return;
		}
		root.setAttribute("data-msg-bound", "1");
		applyClicTheme(getClicTheme());
		bindClicThemePicker(root);
		var state = {
			folder: "inbox",
			page: 1,
			q: "",
			selectedId: 0,
			current: null
		};

		function loadList() {
			$("#msg_list_status").text(T("messages.clic.loading"));
			post("list", { folder: state.folder, page: state.page, q: state.q }).done(function (res) {
				if (!res || !res.ok) {
					$("#msg_list_status").text((res && res.error) || T("messages.clic.load_failed"));
					return;
				}
				updateBadges(res.unread);
				var items = res.items || [];
				var $ul = $("#msg_list").empty();
				if (!items.length) {
					$("#msg_list_status").text(state.q ? T("messages.clic.no_matches") : T("messages.clic.empty"));
				} else {
					var total = res.total || items.length;
					$("#msg_list_status").text(state.folder === "inbox" && res.unread
						? T("messages.clic.count_unread", { total: total, unread: res.unread })
						: T("messages.clic.count", { total: total }));
					items.forEach(function (it) {
						var $li = $("<li/>")
							.addClass("msg-list-item" + (!it.seen && state.folder === "inbox" ? " is-unread" : "") + (it.id === state.selectedId ? " is-selected" : ""))
							.attr("data-id", it.id)
							.append($("<span class='msg-list-from'/>").text(state.folder === "sent" ? T("messages.clic.to", { name: it.to }) : it.from))
							.append($("<button type='button' class='msg-list-title'/>").text(it.title || T("messages.clic.no_subject"))
								.attr({ "aria-label": !it.seen && state.folder === "inbox" ? T("messages.clic.unread_item", { title: it.title || T("messages.clic.no_subject") }) : null, "aria-current": it.id === state.selectedId ? "true" : null }))
							.append($("<span class='msg-list-preview'/>").text(it.preview || ""))
							.append($("<time class='msg-list-time'/>").text(it.sent || ""));
						$ul.append($li);
					});
				}
				var pages = Math.max(1, Math.ceil((res.total || 0) / 25));
				if (pages > 1) {
					$("#msg_pager").removeAttr("hidden");
					$("#msg_page_label").text(T("messages.clic.page", { page: state.page, pages: pages }));
					$("#msg_prev").prop("disabled", state.page <= 1);
					$("#msg_next").prop("disabled", state.page >= pages);
				} else {
					$("#msg_pager").attr("hidden", "hidden");
				}
			}).fail(function () {
				$("#msg_list_status").text(T("common.network_error"));
			});
		}

		function showRead(msg) {
			state.current = msg;
			$("#msg_read_empty").attr("hidden", "hidden");
			$("#msg_read").removeAttr("hidden");
			$("#msg_read_meta").html(
				esc(msg.from) + " → " + esc(msg.to) + " · " + esc(msg.sent) +
				(msg.type && msg.type !== "normal" ? (" · <span class='msg-type-pill'>" + esc(typeLabel(msg.type)) + "</span>") : "")
			);
			$("#msg_read_title").text(msg.title || T("messages.clic.no_subject"));
			$("#msg_read_body").html(msg.body || "");
			$("#msg_reply_btn").toggle(!!msg.can_reply);
			$("#msg_report_btn").toggle(!!msg.can_report);
		}

		function openMessage(id, andReport, moveFocus) {
			state.selectedId = id;
			post("get", { id: id }).done(function (res) {
				if (!res || !res.ok) {
					if (typeof showAlert === "function") {
						showAlert((res && res.error) || T("messages.clic.open_failed"), "error");
					}
					return;
				}
				updateBadges(res.unread);
				showRead(res.message);
				/* The list is drawn again; the message itself is what comes next. */
				if (moveFocus) $("#msg_read").addClass("focus-quiet").attr("tabindex", "-1")[0].focus({ preventScroll: true });
				if (andReport && res.message && res.message.can_report) {
					openReport(id);
				}
				loadList();
			});
		}

		function openCompose(opts) {
			opts = opts || {};
			$("#msg_reply_to").val(opts.replyTo || "");
			$("#msg_to").val(opts.to || "").prop("readonly", !!opts.replyTo);
			$("#msg_title").val(opts.title || "");
			$("#msg_body").val(opts.body || "");
			$("#msg_compose_status").text("");
			$("#msg_compose_title").text(opts.replyTo ? T("messages.clic.reply") : T("messages.clic.compose"));
			$("#msg_compose").removeClass("msg-compose--hidden").attr("aria-hidden", "false");
			window.dialogOpened($("#msg_compose [role=dialog]")[0], closeCompose, $(opts.replyTo ? "#msg_body" : "#msg_to")[0]);
		}

		function closeCompose() {
			$("#msg_compose").addClass("msg-compose--hidden").attr("aria-hidden", "true");
			window.dialogClosed($("#msg_compose [role=dialog]")[0]);
		}

		function openReport(id) {
			$("#msg_report_id").val(String(id));
			$("#msg_report_note").val("");
			$("#msg_report").removeClass("msg-report--hidden").attr("aria-hidden", "false");
			window.dialogOpened($("#msg_report [role=dialog]")[0], closeReport, $("#msg_report_note")[0]);
		}

		function closeReport() {
			$("#msg_report").addClass("msg-report--hidden").attr("aria-hidden", "true");
			window.dialogClosed($("#msg_report [role=dialog]")[0]);
		}

		$(".msg-folder", root).on("click", function () {
			$(".msg-folder", root).removeClass("is-active").attr("aria-selected", "false");
			$(this).addClass("is-active").attr("aria-selected", "true");
			state.folder = $(this).attr("data-folder") || "inbox";
			state.page = 1;
			loadList();
		});

		var searchTimer = null;
		$("#msg_search").on("input", function () {
			var v = String($(this).val() || "");
			clearTimeout(searchTimer);
			searchTimer = setTimeout(function () {
				state.q = v.trim();
				state.page = 1;
				loadList();
			}, 280);
		});

		$("#msg_list").on("click", ".msg-list-item", function () {
			var id = parseInt($(this).attr("data-id"), 10) || 0;
			if (id) {
				openMessage(id, false, true);
			}
		});

		$("#msg_prev").on("click", function () {
			if (state.page > 1) {
				state.page--;
				loadList();
			}
		});
		$("#msg_next").on("click", function () {
			state.page++;
			loadList();
		});

		$("#msg_compose_open").on("click", function () {
			openCompose({});
		});
		$("#msg_compose_close, #msg_compose_cancel, #msg_compose_backdrop").on("click", closeCompose);

		function openScripAward() {
			$("#msg_scrip_status").text("");
			$("#msg_scrip_to").val("");
			$("#msg_scrip_amount").val("10");
			$("#msg_scrip_memo").val("");
			$("#msg_scrip_scope_one").prop("checked", true);
			$("#msg_scrip_to").prop("disabled", false);
			$("#msg_scrip").removeClass("msg-compose--hidden").attr("aria-hidden", "false");
			window.dialogOpened($("#msg_scrip [role=dialog]")[0], closeScripAward, $("#msg_scrip_to")[0]);
		}
		function closeScripAward() {
			$("#msg_scrip").addClass("msg-compose--hidden").attr("aria-hidden", "true");
			window.dialogClosed($("#msg_scrip [role=dialog]")[0]);
		}
		$("#msg_scrip_open").on("click", openScripAward);
		$("#msg_scrip_close, #msg_scrip_cancel, #msg_scrip_backdrop").on("click", closeScripAward);
		$(document)
			.off("change.msgScripScope")
			.on("change.msgScripScope", "input[name='msg_scrip_scope']", function () {
				var all = $("#msg_scrip_scope_all").is(":checked");
				$("#msg_scrip_to").prop("disabled", all);
			});
		$("#msg_scrip_send").on("click", function () {
			var all = $("#msg_scrip_scope_all").is(":checked");
			var payload = {
				scope: all ? "all" : "one",
				to: String($("#msg_scrip_to").val() || "").trim(),
				amount: parseInt($("#msg_scrip_amount").val(), 10) || 0,
				memo: String($("#msg_scrip_memo").val() || "").trim()
			};
			if (!all && !payload.to) {
				$("#msg_scrip_status").text("Enter a username.");
				return;
			}
			if (payload.amount < 1) {
				$("#msg_scrip_status").text("Enter a positive amount.");
				return;
			}
			if (all && !window.confirm("Award DataScrip to ALL users?")) {
				return;
			}
			$("#msg_scrip_status").text("Awarding…");
			post("award_scrip", payload).done(function (res) {
				if (!res || !res.ok) {
					$("#msg_scrip_status").text((res && res.error) || "Award failed.");
					return;
				}
				closeScripAward();
				if (typeof showAlert === "function") {
					showAlert(
						"Awarded " + (res.formatted || res.amount) + " to " + res.granted + " researcher(s).",
						"success"
					);
				}
			}).fail(function () {
				$("#msg_scrip_status").text("Network error.");
			});
		});

		$("#msg_reply_btn").on("click", function () {
			if (!state.current) {
				return;
			}
			openCompose({
				replyTo: state.current.id,
				to: state.current.from,
				title: replySubject(state.current.title || "")
			});
		});

		$("#msg_report_btn").on("click", function () {
			if (!state.current) {
				return;
			}
			openReport(state.current.id);
		});
		$("#msg_report_close, #msg_report_cancel, #msg_report_backdrop").on("click", closeReport);

		$("#msg_send").on("click", function () {
			var payload = {
				to: String($("#msg_to").val() || "").trim(),
				title: String($("#msg_title").val() || "").trim(),
				body: String($("#msg_body").val() || "").trim(),
				reply_to: parseInt($("#msg_reply_to").val(), 10) || 0
			};
			$("#msg_compose_status").text(T("common.sending"));
			post("send", payload).done(function (res) {
				if (!res || !res.ok) {
					$("#msg_compose_status").text((res && res.error) || T("messages.compose.failed"));
					return;
				}
				$("#msg_compose_status").text(T("messages.compose.sent"));
				closeCompose();
				if (typeof showAlert === "function") {
					showAlert(T("messages.compose.sent_alert"), "success");
				}
				state.folder = "sent";
				$(".msg-folder", root).removeClass("is-active").attr("aria-selected", "false");
				$(".msg-folder[data-folder='sent']", root).addClass("is-active").attr("aria-selected", "true");
				loadList();
			}).fail(function () {
				$("#msg_compose_status").text(T("common.network_error"));
			});
		});

		$("#msg_report_send").on("click", function () {
			var id = parseInt($("#msg_report_id").val(), 10) || 0;
			post("report", { id: id, note: String($("#msg_report_note").val() || "").trim() }).done(function (res) {
				if (!res || !res.ok) {
					if (typeof showAlert === "function") {
						showAlert((res && res.error) || T("messages.report.failed"), "error");
					}
					return;
				}
				closeReport();
				if (typeof showAlert === "function") {
					showAlert(T("messages.report.sent"), "success");
				}
			});
		});

		// Deep-link ?id= / hash query
		var m = (window.location.hash || "").match(/[?&]id=(\d+)/);
		var wantReport = /[?&]report=1(?:&|$)/.test(window.location.hash || "");
		if (m) {
			state.selectedId = parseInt(m[1], 10) || 0;
		}

		activeCenter = {
			root: root,
			reload: loadList,
			openMessage: openMessage
		};

		loadList();
		if (state.selectedId) {
			openMessage(state.selectedId, wantReport);
		}
	}

	/* ---------- Slim notification dropdown ---------- */
	var QUICK_LIMIT = 20;
	var quickState = {
		items: [],
		unread: 0
	};

	function syncQuickHeader() {
		var n = parseInt(quickState.unread, 10) || 0;
		$("#msg_quick_title").text(n > 0 ? T("messages.quick.new_count", { count: n }) : T("messages.quick.new"));
		var $markAll = $("#msg_quick_mark_all");
		if (n > 0) {
			$markAll.removeAttr("hidden").prop("disabled", false);
		} else {
			$markAll.attr("hidden", "hidden").prop("disabled", true);
		}
	}

	function renderQuickModal() {
		syncQuickHeader();
		var $body = $("#msg_quick_body");
		if (!$body.length) {
			return;
		}
		var items = quickState.items || [];
		if (!items.length) {
			$body.html("<p class='msg-hint msg-quick-empty'>" + esc(T("messages.quick.empty")) + "</p>");
			return;
		}
		var prevScroll = $body.scrollTop();
		var $list = $("<ul class='msg-quick-list' id='msg_quick_list'/>");
		items.forEach(function (it) {
			var id = parseInt(it.id, 10) || 0;
			var isReplyable = !it.type || it.type === "normal";
			var canReport = it.from && it.from !== "Choosology";
			var $li = $("<li class='msg-quick-item is-unread'/>").attr("data-id", String(id));
			var $main = $("<div class='msg-quick-item-main' role='button' tabindex='0'/>").attr("title", T("messages.quick.mark_read"));
			$main.append($("<div class='msg-quick-item-top'/>")
				.append($("<strong/>").text(it.from))
				.append($("<time/>").text(it.sent || "")));
			$main.append($("<div class='msg-quick-item-title'/>").text(it.title || T("messages.clic.no_subject")));
			$main.append($("<div class='msg-quick-item-preview'/>").text(it.preview || ""));
			$li.append($main);
			var $actions = $("<div class='msg-quick-item-actions'/>");
			$actions.append(
				$("<a class='msg-quick-link'/>")
					.attr("href", "#/mystuff/messages?id=" + id)
					.attr("data-quick-nav", "open")
					.text(isReplyable ? T("messages.quick.open_reply") : T("messages.quick.open"))
			);
			if (canReport) {
				$actions.append($("<span class='msg-quick-sep'/>").text("·"));
				$actions.append(
					$("<a class='msg-quick-link msg-quick-link--danger'/>")
						.attr("href", "#/mystuff/messages?id=" + id + "&report=1")
						.attr("data-quick-nav", "report")
						.text(T("messages.clic.report"))
				);
			}
			$li.append($actions);
			$list.append($li);
		});
		$body.empty().append($list);
		$body.scrollTop(prevScroll);
	}

	function loadQuickItems() {
		return post("recent", { limit: QUICK_LIMIT, unread_only: 1 }).done(function (res) {
			if (!res || !res.ok) {
				$("#msg_quick_body").html("<p class='msg-hint msg-quick-empty'>" + esc((res && res.error) || T("messages.quick.load_failed")) + "</p>");
				return;
			}
			var rawItems = res.items || [];
			quickState.items = (window.ChoosologyUtils && window.ChoosologyUtils.filterUnreadQuickItems)
				? window.ChoosologyUtils.filterUnreadQuickItems(rawItems)
				: rawItems.filter(function (it) { return it && !it.seen; });
			quickState.unread = parseInt(res.unread, 10) || 0;
			updateBadges(quickState.unread);
			renderQuickModal();
		}).fail(function () {
			$("#msg_quick_body").html("<p class='msg-hint msg-quick-empty'>" + esc(T("common.network_error")) + "</p>");
		});
	}

	function dismissQuickItem(id, opts) {
		opts = opts || {};
		var targetId = parseInt(id, 10) || 0;
		if (targetId < 1) {
			return;
		}
		var result = (window.ChoosologyUtils && window.ChoosologyUtils.removeQuickItemById)
			? window.ChoosologyUtils.removeQuickItemById(quickState.items, targetId)
			: (function () {
				var removed = false;
				var next = (quickState.items || []).filter(function (it) {
					if (it && (parseInt(it.id, 10) || 0) === targetId) {
						removed = true;
						return false;
					}
					return true;
				});
				return { items: next, removed: removed };
			})();
		if (!result.removed) {
			return;
		}
		quickState.items = result.items;
		quickState.unread = Math.max(0, (parseInt(quickState.unread, 10) || 0) - 1);
		updateBadges(quickState.unread);
		if (!opts.closing) {
			renderQuickModal();
		}
		post("mark_seen", { id: targetId }).done(function (res) {
			if (!res || !res.ok) {
				if (!opts.closing) {
					loadQuickItems();
				}
				return;
			}
			quickState.unread = parseInt(res.unread, 10) || 0;
			updateBadges(quickState.unread);
			if (!opts.closing) {
				if (!quickState.items.length && quickState.unread > 0) {
					loadQuickItems();
				} else {
					syncQuickHeader();
				}
			}
			refreshMountedCenter();
		}).fail(function () {
			if (!opts.closing) {
				loadQuickItems();
			}
		});
	}

	function markAllQuickSeen() {
		if ((parseInt(quickState.unread, 10) || 0) < 1 && !quickState.items.length) {
			return;
		}
		quickState.items = [];
		quickState.unread = 0;
		updateBadges(0);
		renderQuickModal();
		post("mark_seen", {}).done(function (res) {
			if (!res || !res.ok) {
				loadQuickItems();
				return;
			}
			quickState.unread = parseInt(res.unread, 10) || 0;
			updateBadges(quickState.unread);
			syncQuickHeader();
			refreshMountedCenter();
		}).fail(function () {
			loadQuickItems();
		});
	}

	function ensureModal() {
		if ($("#msg_quick_modal").length) {
			return;
		}
		var html =
			'<div id="msg_quick_modal" class="msg-quick msg-quick--hidden" aria-hidden="true">' +
			'  <div class="msg-quick-backdrop" tabindex="-1"></div>' +
			'  <div class="msg-quick-panel" role="dialog" aria-modal="true" aria-labelledby="msg_quick_title">' +
			'    <div class="msg-quick-header">' +
			'      <div><p class="clic-legend clic-legend--compact">' + esc(T("messages.clic.wordmark")) + '</p>' +
			'      <p class="msg-quick-title" id="msg_quick_title" role="heading" aria-level="2">' + esc(T("messages.quick.new")) + '</p></div>' +
			'      <div class="msg-quick-header-actions">' +
			'        <button type="button" class="msg-quick-mark-all" id="msg_quick_mark_all" hidden>' + esc(T("messages.quick.mark_all")) + '</button>' +
			'        <button type="button" class="msg-compose-x" id="msg_quick_close" aria-label="' + esc(T("common.close")) + '">&times;</button>' +
			'      </div>' +
			'    </div>' +
			'    <div class="msg-quick-body" id="msg_quick_body"></div>' +
			'    <div class="msg-quick-footer">' +
			'      <a class="msg-quick-link" id="msg_quick_inbox" href="#/mystuff/messages">' + esc(T("messages.quick.inbox")) + '</a>' +
			'    </div>' +
			'  </div>' +
			'</div>';
		$("body").append(html);
		$("#msg_quick_close, #msg_quick_modal .msg-quick-backdrop, #msg_quick_inbox").on("click", closeModal);
		$("#msg_quick_mark_all").on("click", function (e) {
			e.preventDefault();
			markAllQuickSeen();
		});
		$("#msg_quick_body")
			.on("click", ".msg-quick-item", function (e) {
				if ($(e.target).closest(".msg-quick-item-actions a").length) {
					return;
				}
				var id = parseInt($(this).attr("data-id"), 10) || 0;
				dismissQuickItem(id);
			})
			.on("keydown", ".msg-quick-item-main", function (e) {
				if (e.key === "Enter" || e.key === " ") {
					e.preventDefault();
					var id = parseInt($(this).closest(".msg-quick-item").attr("data-id"), 10) || 0;
					dismissQuickItem(id);
				}
			})
			.on("click", "[data-quick-nav]", function () {
				var $link = $(this);
				var targetHash = String($link.attr("href") || "");
				var id = parseInt($link.closest(".msg-quick-item").attr("data-id"), 10) || 0;
				var wantReport = $link.attr("data-quick-nav") === "report";
				dismissQuickItem(id, { closing: true });
				closeModal();
				if (targetHash && window.location.hash === targetHash) {
					if (activeCenter && activeCenter.root && $.contains(document.documentElement, activeCenter.root)) {
						activeCenter.openMessage(id, wantReport);
					} else if (typeof window.openOffice === "function") {
						window.openOffice("messages");
					}
				}
			});
	}

	function openModal() {
		ensureModal();
		applyClicTheme(getClicTheme());
		syncQuickHeader();
		$("#msg_quick_body").html("<p class='msg-hint msg-quick-empty'>" + esc(T("messages.clic.loading")) + "</p>");
		$("#msg_quick_modal").removeClass("msg-quick--hidden").attr("aria-hidden", "false");
		$("body").addClass("msg-quick-open");
		window.dialogOpened($("#msg_quick_modal .msg-quick-panel")[0], closeModal);
		loadQuickItems();
	}

	function closeModal() {
		$("#msg_quick_modal").addClass("msg-quick--hidden").attr("aria-hidden", "true");
		$("body").removeClass("msg-quick-open");
		window.dialogClosed($("#msg_quick_modal .msg-quick-panel")[0]);
	}

	/* A new message to one member, wherever you are: their card and their profile ([data-message-to]). */
	function composeTo(name) {
		$("#msgto").remove();
		var $box = $(
			'<div class="msg-compose" id="msgto"><div class="msg-compose-backdrop"></div>' +
			'<div class="msg-compose-panel" role="dialog" aria-modal="true" aria-labelledby="msgto_heading">' +
			'<header class="msg-compose-header"><div><p class="clic-legend clic-legend--compact">' + esc(T("messages.compose.legend")) + '</p>' +
			'<h3 class="msg-compose-title" id="msgto_heading">' + esc(T("messages.clic.compose")) + '</h3></div>' +
			'<button type="button" class="msg-compose-x" aria-label="' + esc(T("common.close")) + '">&times;</button></header>' +
			'<form class="msg-compose-form">' +
			'<label class="msg-label" for="msgto_to">' + esc(T("messages.compose.to")) + '</label><input type="text" id="msgto_to" class="msg-input" readonly>' +
			'<label class="msg-label" for="msgto_title">' + esc(T("messages.compose.subject")) + '</label><input type="text" id="msgto_title" class="msg-input" maxlength="55">' +
			'<label class="msg-label" for="msgto_body">' + esc(T("messages.compose.message")) + '</label><textarea id="msgto_body" class="msg-textarea" rows="7" maxlength="4000" required></textarea>' +
			'<div class="msg-compose-actions"><button type="submit" class="msg-btn msg-btn--primary">' + esc(T("messages.compose.send")) + '</button>' +
			'<button type="button" class="msg-btn msgto-cancel">' + esc(T("common.cancel")) + '</button><span class="msg-compose-status" aria-live="polite"></span></div></form></div></div>'
		).appendTo("body");
		var panel = $box.find("[role=dialog]")[0];
		var $send = $box.find("[type=submit]");
		function close() {
			$box.remove();
			window.dialogClosed(panel);
		}
		function say(text) {
			$send.prop("disabled", false);
			$box.find(".msg-compose-status").text(text);
		}
		$box.find("#msgto_to").val(name);
		$box.find(".msg-compose-backdrop, .msg-compose-x, .msgto-cancel").on("click", close);
		$box.find("form").on("submit", function (e) {
			e.preventDefault();
			say(T("common.sending"));
			$send.prop("disabled", true);
			post("send", { to: name, title: $("#msgto_title").val().trim(), body: $("#msgto_body").val().trim() }).done(function (res) {
				if (!res || !res.ok) return say((res && res.error) || T("messages.compose.failed"));
				close();
				window.showAlert(T("messages.compose.sent_alert"), "success");
			}).fail(function (xhr) { say(window.requestErrorText(xhr)); });
		});
		applyClicTheme(getClicTheme());
		window.dialogOpened(panel, close, $("#msgto_title")[0]);
	}

	window.ChoosologyMessages = {
		composeTo: composeTo,
		initCenter: initCenter,
		openModal: openModal,
		closeModal: closeModal,
		refreshUnread: refreshUnread,
		updateBadges: updateBadges,
		post: post
	};

	$(function () {
		applyClicTheme(getClicTheme());
		$(document).on("click", "#msg_unread_badge, #msg_login_notify_btn", function (e) {
			e.preventDefault();
			e.stopPropagation();
			openModal();
		});
		$(document).on("click", "[data-message-to]", function () {
			composeTo(this.getAttribute("data-message-to"));
		});
		if ($("body").attr("data-logged-in") === "1") {
			refreshUnread();
		}
	});
})(window, jQuery);
