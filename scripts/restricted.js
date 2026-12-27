/**
 * Classic top-level Admin hub (#/admin).
 */
(function (window, $) {
	"use strict";

	var root = null;
	var dock = null;
	var state = null;
	var poseFiles = {};
	var scanTimer = null;
	var suppressPreview = false;
	var recordUser = "";

	function $dock() {
		return dock && dock.length ? dock : root.find("#restricted_dock");
	}

	function apiUrl() {
		if (typeof window.choosologyUrl === "function") {
			return window.choosologyUrl("ajax/restricted.php");
		}
		return "/ajax/restricted.php";
	}

	function assetUrl(path) {
		if (!path) return "";
		if (typeof window.choosologyUrl === "function") {
			return window.choosologyUrl(path);
		}
		return "/" + String(path).replace(/^\//, "");
	}

	function post(action, payload) {
		return $.ajax({
			url: apiUrl(),
			method: "POST",
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify($.extend({ action: action }, payload || {}))
		});
	}

	function value(id) {
		return String(root.find(id).val() || "").trim();
	}

	function status(message, isError) {
		root.find("#restricted_global_status")
			.toggleClass("is-error", !!isError)
			.text(message || "");
	}

	function errorText(xhr, fallback) {
		return (xhr && xhr.responseJSON && xhr.responseJSON.error) || fallback;
	}

	function fillOptions($select, rows, selected, emptyLabel) {
		$select.empty();
		if (emptyLabel !== undefined) {
			$("<option>").val("").text(emptyLabel).appendTo($select);
		}
		(rows || []).forEach(function (row) {
			$("<option>").val(row.value).text(row.label).appendTo($select);
		});
		if (selected !== undefined) {
			$select.val(selected);
		}
	}

	function linesFrom(text) {
		return String(text || "").split(/\r?\n/).map(function (line) {
			return line.trim();
		}).filter(Boolean);
	}

	function hexColor(value, fallback) {
		var color = String(value || "").trim();
		return /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(color) ? color : fallback;
	}

	function activeView() {
		return String(root.find("[data-restricted-view].is-active").attr("data-restricted-view") || "mascots");
	}

	function activateView(view) {
		var $button = root.find('[data-restricted-view="' + view + '"]');
		if (!$button.length) return;
		root.find("[data-restricted-view]").removeClass("is-active");
		$button.addClass("is-active");
		root.find("[data-restricted-panel]").removeClass("is-active").prop("hidden", true);
		root.find('[data-restricted-panel="' + view + '"]').addClass("is-active").prop("hidden", false);
		if (view !== "beats") {
			$dock().find("#restricted_preview").empty();
		}
		updateMascotPreview();
	}

	function currentMascot() {
		return {
			key: value("#restricted_mascot_key"),
			display_name: value("#restricted_mascot_name"),
			enabled: root.find("#restricted_mascot_enabled").is(":checked"),
			is_default: root.find("#restricted_mascot_default").is(":checked"),
			sort_order: parseInt(value("#restricted_mascot_sort"), 10) || 0,
			theme: {
				accent: value("#restricted_theme_accent"),
				paper: value("#restricted_theme_paper"),
				ink: value("#restricted_theme_ink")
			},
			lines: {
				offer_help: linesFrom(root.find("#restricted_lines_offer").val()),
				explain: linesFrom(root.find("#restricted_lines_explain").val()),
				done: linesFrom(root.find("#restricted_lines_done").val())
			},
			choices: {
				accept: value("#restricted_choice_accept"),
				decline: value("#restricted_choice_decline"),
				later: value("#restricted_choice_later"),
				done: value("#restricted_choice_done"),
				next: value("#restricted_choice_next")
			}
		};
	}

	function blankMascot() {
		return {
			key: "",
			display_name: "",
			enabled: true,
			is_default: false,
			sort_order: 100,
			pose_files: {},
			pose_missing: (state && state.poses) ? state.poses.slice() : ["done", "explain", "idle", "offer"],
			theme: { accent: "#c4a35a", paper: "#f4ecd8", ink: "#1c1a16" },
			lines: {
				offer_help: ["Looks like this is your first time with {feature}. Want a hand?"],
				explain: ["{body}"],
				done: ["That is the lot. You can keep going from here."]
			},
			choices: {
				accept: "Show me",
				decline: "I'll manage",
				later: "Later",
				done: "Got it",
				next: "Next"
			}
		};
	}

	function renderPoseGallery(found, missing) {
		poseFiles = found || {};
		var $gallery = root.find("#restricted_pose_gallery").empty();
		var names = Object.keys(poseFiles).concat(missing || []);
		names = names.filter(function (name, index) {
			return names.indexOf(name) === index;
		}).sort();
		if (!names.length) {
			$gallery.append($("<p>").addClass("restricted-empty").text("No pose names yet."));
			return;
		}
		names.forEach(function (pose) {
			var path = poseFiles[pose];
			var $tile = $("<figure>").addClass("restricted-pose").toggleClass("is-missing", !path);
			if (path) {
				$("<img>").attr({ src: assetUrl(path), alt: "" }).appendTo($tile);
			} else {
				$("<span>").addClass("restricted-pose-missing").text("missing").appendTo($tile);
			}
			$("<figcaption>").text(pose).appendTo($tile);
			$gallery.append($tile);
		});
	}

	function updateMascotPreview() {
		var $host = $dock().find("#restricted_mascot_preview");
		if (activeView() !== "mascots") {
			$host.empty().prop("hidden", true);
			return;
		}
		var mascot = currentMascot();
		var theme = mascot.theme || {};
		var name = mascot.display_name || "Guide";
		var line = ((mascot.lines || {}).offer_help || [])[0] || "";
		line = line
			.replace(/\{feature\}/g, "the graph editor")
			.replace(/\{name\}/g, name)
			.replace(/\{body\}/g, "Each box is a screen.");
		var idle = poseFiles.idle || "";
		var $panel = $("<aside>")
			.attr({ id: "guide_mascot_preview", role: "region", "aria-label": name })
			.addClass("guide-panel guide-panel--classic");
		var panelNode = $panel.get(0);
		panelNode.style.setProperty("--guide-accent", hexColor(theme.accent, "#c4a35a"));
		panelNode.style.setProperty("--guide-paper", hexColor(theme.paper, "#f4ecd8"));
		panelNode.style.setProperty("--guide-ink", hexColor(theme.ink, "#1c1a16"));
		if (idle) {
			$("<img>").addClass("guide-portrait").attr({ src: assetUrl(idle), alt: "", width: 88, height: 106 }).appendTo($panel);
		} else {
			$("<span>").addClass("guide-portrait guide-portrait--empty").attr("aria-hidden", "true").appendTo($panel);
		}
		var $bubble = $("<div>").addClass("guide-bubble").appendTo($panel);
		$("<p>").addClass("guide-name").text(name).appendTo($bubble);
		$("<p>").addClass("guide-text").text(line).appendTo($bubble);
		var $choices = $("<div>").addClass("guide-choices").appendTo($bubble);
		["accept", "later", "decline"].forEach(function (choice) {
			var label = (mascot.choices || {})[choice];
			if (label) {
				$("<span>").addClass("guide-choice").text(label).appendTo($choices);
			}
		});
		$host.prop("hidden", false).empty().append($panel);
	}

	function showMascot(mascot) {
		mascot = mascot || blankMascot();
		root.find("#restricted_mascot_key").val(mascot.key || "");
		root.find("#restricted_mascot_name").val(mascot.display_name || "");
		root.find("#restricted_mascot_sort").val(mascot.sort_order || 0);
		root.find("#restricted_mascot_shop").text(mascot.shop || "");
		root.find("#restricted_mascot_enabled").prop("checked", !!mascot.enabled);
		root.find("#restricted_mascot_default").prop("checked", !!mascot.is_default);
		["accent", "paper", "ink"].forEach(function (token) {
			setThemeColor(root.find("#restricted_theme_" + token), (mascot.theme || {})[token] || "");
		});
		renderPoseGallery(mascot.pose_files || {}, mascot.pose_missing || blankMascot().pose_missing);
		root.find("#restricted_lines_offer").val(((mascot.lines || {}).offer_help || []).join("\n"));
		root.find("#restricted_lines_explain").val(((mascot.lines || {}).explain || []).join("\n"));
		root.find("#restricted_lines_done").val(((mascot.lines || {}).done || []).join("\n"));
		["accept", "decline", "later", "done", "next"].forEach(function (choice) {
			root.find("#restricted_choice_" + choice).val((mascot.choices || {})[choice] || "");
		});
		updateMascotPreview();
	}

	function poseNames() {
		var poses = (state && state.poses && state.poses.length)
			? state.poses.slice()
			: ["done", "explain", "idle", "offer"];
		return poses;
	}

	function formatBeatChoices(choices) {
		return (choices || []).map(function (choice) {
			if (choice && typeof choice === "object") {
				return String(choice.id || "") + (choice.label ? ": " + choice.label : "");
			}
			return String(choice == null ? "" : choice);
		}).filter(Boolean).join("\n");
	}

	/* One a line: "next", or "start_writing: start writing" for a button with words of its own. */
	function parseBeatChoices(text) {
		return String(text || "").split("\n").map(function (line) {
			var at = line.indexOf(":");
			var id = (at < 0 ? line : line.slice(0, at)).trim();
			var label = at < 0 ? "" : line.slice(at + 1).trim();
			return label ? { id: id, label: label } : id;
		}).filter(function (choice) { return choice && (choice.id !== ""); });
	}

	function beatRow(beat) {
		beat = beat || {
			id: "",
			role: "explain",
			pose: "explain",
			body: "",
			choices: ["done"]
		};
		var pose = String(beat.pose || "idle");
		var poses = poseNames();
		var known = poses.indexOf(pose) !== -1;
		var $row = $("<div>").addClass("restricted-beat");
		var $top = $("<div>").addClass("restricted-beat-top").appendTo($row);
		$("<label>").text("ID ").append($("<input>").addClass("restricted-beat-id").val(beat.id || "")).appendTo($top);
		var $role = $("<select>").addClass("restricted-beat-role");
		["offer_help", "explain", "done"].forEach(function (role) {
			$("<option>").val(role).text(role).appendTo($role);
		});
		$role.val(beat.role || "explain");
		$("<label>").text("Role ").append($role).appendTo($top);
		var $pose = $("<span>").addClass("restricted-pose-control");
		var $select = $("<select>").addClass("restricted-beat-pose-select");
		poses.forEach(function (name) {
			$("<option>").val(name).text(name).appendTo($select);
		});
		$("<option>").val("__new").text("Add new...").appendTo($select);
		var $custom = $("<input>").addClass("restricted-beat-pose-custom").attr({
			type: "text",
			maxlength: 64,
			placeholder: "new_pose"
		});
		if (known) {
			$select.val(pose);
			$custom.hide();
		} else {
			$select.val("__new");
			$custom.val(pose);
		}
		$pose.append($select, $custom);
		$("<label>").text("Pose ").append($pose).appendTo($top);
		var $point = $("<select>").addClass("restricted-beat-highlight");
		$("<option>").val("").text("Nothing").appendTo($point);
		$.each((state && state.highlights) || {}, function (key, label) {
			$("<option>").val(key).text(label).appendTo($point);
		});
		$point.val(beat.highlight || "");
		$("<label>").text("Points at ").append($point).appendTo($top);
		$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--danger restricted-beat-remove").text("Remove").appendTo($top);
		$("<label>").text("What it says ").append(
			$("<textarea>").addClass("restricted-beat-body").attr("rows", 3).val(beat.body || "")
		).appendTo($row);
		$("<label>").text("What it says in 3.1, if different ").append(
			$("<textarea>").addClass("restricted-beat-body-lite").attr("rows", 2).val(beat.body_lite || "")
		).appendTo($row);
		var choices = formatBeatChoices(beat.choices);
		$("<label>").text("Buttons, one a line (add “: words” to give one its own words) ").append(
			$("<textarea>").addClass("restricted-beat-choices").attr("rows", Math.max(1, choices.split("\n").length)).val(choices)
		).appendTo($row);
		return $row;
	}

	function renderBeats(beats) {
		var $wrap = root.find("#restricted_beats").empty();
		(beats || []).forEach(function (beat) {
			$wrap.append(beatRow(beat));
		});
		if (!$wrap.children().length) {
			$wrap.append(beatRow({
				id: "offer",
				role: "offer_help",
				pose: "offer",
				body: "",
				choices: ["accept", "later", "decline"]
			}));
		}
	}

	function beatPose($beat) {
		var selected = String($beat.find(".restricted-beat-pose-select").val() || "");
		if (selected === "__new") {
			return String($beat.find(".restricted-beat-pose-custom").val() || "").trim();
		}
		return selected;
	}

	function currentInteraction() {
		var beats = [];
		root.find(".restricted-beat").each(function () {
			var $beat = $(this);
			beats.push({
				id: String($beat.find(".restricted-beat-id").val() || "").trim() || "step_" + (beats.length + 1),
				role: String($beat.find(".restricted-beat-role").val() || "").trim(),
				pose: beatPose($beat),
				highlight: String($beat.find(".restricted-beat-highlight").val() || ""),
				body: String($beat.find(".restricted-beat-body").val() || "").trim(),
				body_lite: String($beat.find(".restricted-beat-body-lite").val() || "").trim(),
				choices: parseBeatChoices($beat.find(".restricted-beat-choices").val())
			});
		});
		var title = value("#restricted_interaction_title");
		return {
			/* A new one is keyed by its title. */
			key: value("#restricted_interaction_key") || title.toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_+|_+$/g, "").slice(0, 64),
			title: title,
			event_key: value("#restricted_interaction_event") || "feature_first_seen",
			feature_key: value("#restricted_interaction_feature"),
			surface: value("#restricted_interaction_surface"),
			audience: value("#restricted_interaction_audience"),
			mascot_key: "",
			priority: isNaN(parseInt(value("#restricted_interaction_priority"), 10)) ? 100 : parseInt(value("#restricted_interaction_priority"), 10),
			enabled: root.find("#restricted_interaction_enabled").is(":checked"),
			beats: beats
		};
	}

	function blankInteraction() {
		return {
			key: "",
			title: "",
			event_key: "feature_first_seen",
			feature_key: "browse",
			surface: "both",
			audience: "both",
			priority: 100,
			enabled: true,
			beats: [{ id: "", role: "explain", pose: "explain", body: "", choices: ["done"] }]
		};
	}

	function showInteraction(interaction) {
		interaction = interaction || blankInteraction();
		root.find("#restricted_interaction_key").val(interaction.key || "");
		root.find("#restricted_interaction_title").val(interaction.title || "");
		root.find("#restricted_interaction_event").val(interaction.event_key || "");
		root.find("#restricted_interaction_feature").val(interaction.feature_key || "");
		root.find("#restricted_interaction_surface").val(interaction.surface || "classic");
		root.find("#restricted_interaction_audience").val(interaction.audience || "both");
		root.find("#restricted_interaction_priority").val(interaction.priority == null ? 100 : interaction.priority);
		root.find("#restricted_interaction_enabled").prop("checked", !!interaction.enabled);
		renderBeats(interaction.beats || []);
	}

	function findByKey(rows, key) {
		var found = null;
		(rows || []).some(function (row) {
			if (String(row.key) === String(key)) {
				found = row;
				return true;
			}
			return false;
		});
		return found;
	}

	function newsKey(kind, id) {
		return kind + ":" + id;
	}

	function findNews(key) {
		var parts = String(key || "").split(":");
		var id = parseInt(parts[1], 10) || 0;
		var news = (state && state.news) || {};
		var found = null;
		if (parts[0] === "update") {
			(news.updates || []).some(function (row) {
				if (row.id === id) {
					found = { kind: "update", id: row.id, headline: row.text, by: "", body: "" };
					return true;
				}
				return false;
			});
			return found;
		}
		(news.posts || []).some(function (row) {
			if (row.id === id) {
				found = { kind: "news", id: row.id, headline: row.headline, by: row.by, body: row.body };
				return true;
			}
			return false;
		});
		return found;
	}

	function newsOptionLabel(when, text) {
		var label = String(text || "");
		if (label.length > 60) {
			label = label.slice(0, 57) + "…";
		}
		return (when ? when + " · " : "") + label;
	}

	function renderNewsOptions(selected) {
		var news = (state && state.news) || {};
		var $select = root.find("#restricted_news_select").empty();
		$("<option>").val("").text("New item…").appendTo($select);
		var $posts = $("<optgroup>").attr("label", "News posts");
		(news.posts || []).forEach(function (row) {
			$("<option>").val(newsKey("news", row.id)).text(newsOptionLabel(row.when_label, row.headline)).appendTo($posts);
		});
		var $updates = $("<optgroup>").attr("label", "Minor updates");
		(news.updates || []).forEach(function (row) {
			$("<option>").val(newsKey("update", row.id)).text(newsOptionLabel(row.when_label, row.text)).appendTo($updates);
		});
		if ($posts.children().length) $select.append($posts);
		if ($updates.children().length) $select.append($updates);
		$select.val(selected || "");
		if ($select.val() === null) {
			$select.val("");
		}
	}

	function newsKind() {
		return root.find("input[name='restricted_news_kind']:checked").val() === "update" ? "update" : "news";
	}

	function applyNewsKind() {
		var isUpdate = newsKind() === "update";
		var editing = value("#restricted_news_select") !== "";
		root.find("[data-restricted-news-only]").prop("hidden", !!isUpdate);
		root.find("#restricted_news_headline_label").text(isUpdate ? "Update text" : "Headline");
		root.find("#restricted_news_headline").attr("maxlength", isUpdate ? 225 : 255);
		root.find("input[name='restricted_news_kind']").prop("disabled", editing);
		root.find("#restricted_news_mode").text(
			(editing ? "Editing " : "New ") + (isUpdate ? "minor update" : "news post")
		);
		root.find("#restricted_news_save").text(editing ? "Save changes" : "Publish");
		root.find("#restricted_news_delete").prop("disabled", !editing);
	}

	function showNews(item) {
		var kind = item ? item.kind : newsKind();
		root.find("input[name='restricted_news_kind'][value='" + kind + "']").prop("checked", true);
		root.find("#restricted_news_headline").val(item ? item.headline : "");
		root.find("#restricted_news_by").val(item ? item.by : ((state && state.admin) || ""));
		root.find("#restricted_news_body").val(item ? item.body : "");
		applyNewsKind();
	}

	function currentNews() {
		var key = value("#restricted_news_select");
		return {
			kind: newsKind(),
			id: key ? (parseInt(key.split(":")[1], 10) || 0) : 0,
			headline: value("#restricted_news_headline"),
			by: value("#restricted_news_by"),
			body: value("#restricted_news_body")
		};
	}

	function degreeLevels(degree) {
		return Object.keys((degree && degree.levels) || {}).map(Number);
	}

	function renderDegreeCatalog() {
		var counts = state.degree_counts || {};
		var $body = root.find("#restricted_degree_catalog tbody").empty();
		Object.keys(state.degrees || {}).forEach(function (key) {
			var degree = state.degrees[key];
			var $row = $("<tr>").appendTo($body);
			$("<th>").attr("scope", "row").text(degree.label + (degree.active ? "" : " (not offered)")).appendTo($row);
			var totals = degreeLevels(degree).map(function (l) { return degree.levels[l]; });
			var $what = $("<td>").text(degree.blurb).appendTo($row);
			if (totals.length > 1) {
				$("<small>").text(totals.join(" · ") + " " + (state.degree_metrics[degree.metric] || "")).appendTo($what);
			}
			$("<td>").addClass("restricted-table-num").text(counts[key] || 0).appendTo($row);
			$("<button>").attr({ type: "button", "data-degree-edit": key, "aria-label": "Edit " + degree.label })
				.addClass("restricted-btn").text("Edit").appendTo($("<td>").appendTo($row));
		});
	}

	function renderDegreeLevels() {
		var degree = (state.degrees || {})[value("#restricted_degree_key")];
		var levels = degreeLevels(degree);
		root.find("#restricted_degree_level_row").prop("hidden", levels.length < 2);
		fillOptions(root.find("#restricted_degree_level"), levels.map(function (l) {
			return { value: l, label: state.degree_level_names[l] };
		}));
	}

	function renderRecord(record) {
		var $wrap = root.find("#restricted_record").empty();
		var degrees = record.degrees || [];
		var held = degrees.filter(function (degree) { return !!degree.earned_at; }).length;
		$("<p>").addClass("restricted-record-head").text(
			record.user + " holds " + held + " of " + degrees.length + " Degrees."
		).appendTo($wrap);
		var $list = $("<ul>").addClass("restricted-record-list").appendTo($wrap);
		degrees.forEach(function (degree) {
			var $item = $("<li>").toggleClass("is-held", !!degree.earned_at).appendTo($list);
			$("<span>").addClass("restricted-record-label").text(degree.label).appendTo($item);
			var level = degree.level && degree.levels.length ? degree.levels[degree.level - 1].label + ", " : "Earned ";
			$("<span>").addClass("restricted-record-state")
				.text(degree.earned_at ? level + (degree.earned_label || degree.earned_at) : "Not held").appendTo($item);
			if (degree.next_level) {
				$("<button>").attr({ type: "button", "data-degree-key": degree.key, "data-degree-level-to": degree.next_level })
					.addClass("restricted-btn restricted-record-grant")
					.text(degree.level ? "Raise to " + degree.next_label : "Grant").appendTo($item);
			}
		});
	}

	function lookupRecord(user, quiet) {
		if (!user) {
			status("Enter a researcher to look up.", true);
			return;
		}
		post("degree_record", { user: user }).done(function (res) {
			if (!res || !res.ok) {
				recordUser = "";
				root.find("#restricted_record").empty();
				status((res && res.error) || "Lookup failed.", true);
				return;
			}
			recordUser = res.user;
			renderRecord(res);
			if (!quiet) status("");
		}).fail(function (xhr) {
			status(errorText(xhr, "Lookup failed."), true);
		});
	}

	function grantDegree(to, degree, level) {
		mutate("award_degree", { to: to, degree: degree, level: parseInt(level, 10) || 1 }, "Degree granted to " + to + ".").done(function (res) {
			if (res && res.ok && recordUser) {
				lookupRecord(recordUser, true);
			}
		});
	}

	/* Reported comments come first, with why; the rest are new since anyone looked. */
	function renderComments(comments, waiting) {
		var $wrap = root.find("#restricted_comments").empty();
		var fresh = comments.filter(function (c) { return !c.reports.length; }).length;
		root.find("#restricted_comment_badge").text(waiting ? "(" + waiting + ")" : "");
		root.find("#restricted_comments_approve_all").prop("hidden", !fresh);
		root.find("#restricted_comments_more").prop("hidden", waiting <= comments.length).text("Showing " + comments.length + " of " + waiting + ". The rest appear as you clear these.");
		if (!comments.length) {
			$wrap.append($("<p>").addClass("restricted-empty").text("Review queue clear."));
			return;
		}
		function out(href, text) {
			return href ? $("<a>").attr({ href: href, target: "_blank", rel: "noopener" }).text(text) : document.createTextNode(text);
		}
		comments.forEach(function (c) {
			var reported = c.reports.length > 0;
			var $item = $("<article>").addClass("restricted-comment" + (reported ? " restricted-comment--reported" : "")).attr("data-comment-id", c.id);
			$("<p>").addClass("restricted-comment-meta").append(
				$("<b>").append(out(c.member ? "#/author/" + encodeURIComponent(c.author) : "", c.author)),
				document.createTextNode(" on "), out(c.link, c.on),
				document.createTextNode((c.answers ? " · replying to " + c.answers : "") + (c.ending ? " · at “" + c.ending + "”" : "") + " · " + c.date + (c.removed ? " · REMOVED BY THE STORY’S AUTHOR" : ""))
			).appendTo($item);
			$("<p>").addClass("restricted-comment-text").text(c.text).appendTo($item);
			c.reports.forEach(function (r) {
				$("<p>").addClass("restricted-comment-meta restricted-comment-report").text("Reported by " + r.reader + " · " + r.at + (r.note ? ": " + r.note : "")).appendTo($item);
			});
			$("<div>").addClass("restricted-actions").append(
				$("<button>").attr("type", "button").addClass("restricted-btn restricted-comment-approve").text(reported ? "Nothing wrong: keep it" : "Approve"),
				$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--danger restricted-comment-delete").text("Delete")
			).appendTo($item);
			$wrap.append($item);
		});
	}

	/* A link that opens the whole story as one document, with the decision beside it (storyreview.php). */
	function readLink(id, text) {
		return $("<a>").attr({ href: root.find("#restricted_read_first").attr("href") + "?id=" + id, target: "_blank", rel: "noopener", "data-review-read": "" }).text(text);
	}

	/* Listed since before content labels, and labelled by nobody yet. */
	function renderUnlabelled(stories) {
		root.find("#restricted_unlabelled").prop("hidden", !stories.length);
		var $table = $("<table>").addClass("restricted-unlabelled").append(
			$("<tr>").append(["Story", "Author", "Published", "Words", "Plays"].map(function (h) { return $("<th>").attr("scope", "col").text(h)[0]; }))
		);
		stories.forEach(function (s) {
			$("<tr>")
				.append($("<td>").append(readLink(s.id, s.title || "Untitled")).append(document.createTextNode(s.avail === "restricted" ? " (Restricted)" : "")))
				.append($("<td>").text(s.user), $("<td>").text(s.published), $("<td>").text(s.words ? s.words.toLocaleString() : ""), $("<td>").text(s.plays.toLocaleString()))
				.appendTo($table);
		});
		root.find(".restricted-unlabelled-list").empty().append($table);
	}

	/* Labels readers suggest: the ones to decide have the buttons, the rest are with their authors. */
	function renderLabelReports(reports) {
		root.find("#restricted_label_reports").prop("hidden", !reports.length);
		var $list = root.find(".restricted-label-reports").empty();
		reports.forEach(function (r) {
			var $item = $("<article>").addClass("restricted-comment").attr({ "data-adventure-id": r.id, "data-label": r.label }).appendTo($list);
			$("<p>").addClass("restricted-comment-text").append($("<b>").text(r.name), document.createTextNode(" for "), readLink(r.id, r.title || "Untitled"), document.createTextNode(" by " + r.user)).appendTo($item);
			$("<p>").addClass("restricted-comment-meta").text(
				(r.readers === 1 ? "1 reader" : r.readers + " readers") + " · since " + r.since + (r.needs_lab ? " · YOURS TO DECIDE" : " · waiting for the author") + (r.why ? ": " + r.why : "")
			).appendTo($item);
			if (r.needs_lab) {
				$("<div>").addClass("restricted-actions").append(
					$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--primary restricted-label-settle").attr("data-applies", "1").text("Add the label"),
					$("<button>").attr("type", "button").addClass("restricted-btn restricted-label-settle").attr("data-applies", "0").text("It doesn’t apply")
				).appendTo($item);
			}
		});
	}

	/* Stories members reported, one card each however many reported it. */
	function renderStoryReports(reports) {
		root.find("#restricted_story_reports").prop("hidden", !reports.length);
		var $list = root.find(".restricted-story-reports").empty();
		var cards = {};
		reports.forEach(function (r) {
			var $item = cards[r.adv];
			if (!$item) {
				$item = cards[r.adv] = $("<article>").addClass("restricted-comment").attr("data-adventure-id", r.adv).appendTo($list);
				$("<p>").addClass("restricted-comment-text").append(readLink(r.adv, r.title || "Untitled"), document.createTextNode(" by " + r.author + (r.held ? " (hidden from readers)" : ""))).appendTo($item);
				if (!r.held) {
					$("<div>").addClass("restricted-actions").append(
						$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--primary restricted-report-settle").attr("data-answer", "hold").text("Hide it while I decide"),
						$("<button>").attr("type", "button").addClass("restricted-btn restricted-report-settle").attr("data-answer", "close").text("Nothing wrong: close this")
					).appendTo($item);
				}
			}
			var $said = $("<p>").addClass("restricted-comment-meta").text(r.at + " · " + r.reader + (r.note ? ": " + r.note : ""));
			if ($item.children(".restricted-actions").length) {
				$said.insertBefore($item.children(".restricted-actions"));
			} else {
				$said.appendTo($item);
			}
		});
	}

	function renderSuspended(accounts) {
		var $list = root.find("#restricted_suspended").empty();
		accounts.forEach(function (a) {
			$("<div>").addClass("restricted-comment").append(
				$("<p>").addClass("restricted-comment-text").append($("<b>").text(a.name), document.createTextNode(": " + a.reason)),
				$("<p>").addClass("restricted-comment-meta").text("Suspended " + a.since + " by " + a.by),
				$("<div>").addClass("restricted-actions").append($("<button>").attr({ type: "button", "data-user": a.name }).addClass("restricted-btn restricted-unsuspend").text("Lift the suspension"))
			).appendTo($list);
		});
	}

	function renderAdventures(adventures, unlabelled, reports, toRead) {
		var $wrap = root.find("#restricted_adventures").empty();
		var waiting = toRead + reports.filter(function (r) { return r.needs_lab; }).length;
		renderLabelReports(reports);
		root.find("#restricted_adventure_badge").text(waiting ? "(" + waiting + ")" : "");
		root.find("#restricted_read_first").prop("hidden", !toRead);
		renderUnlabelled(unlabelled);
		if (!adventures.length) {
			$wrap.append($("<p>").addClass("restricted-empty").text(waiting ? "Nothing new is waiting." : "Adventure review queue clear."));
			return;
		}
		adventures.forEach(function (adv) {
			var $item = $("<article>").addClass("restricted-comment restricted-adventure").attr("data-adventure-id", adv.id);
			var holdBits = [];
			if (adv.review_hold) {
				holdBits.push("HELD");
			}
			(adv.hold_reasons || []).forEach(function (reason) {
				holdBits.push({ minor: "explicit content with someone under 18", unlabelled_explicit: "looks explicit, not labeled" }[reason] || reason);
			});
			var $row = $("<div>").addClass("restricted-adventure-row").appendTo($item);
			if (adv.pic_url) {
				$("<img>")
					.addClass("restricted-adventure-thumb")
					.attr({ src: adv.pic_url, alt: "", width: 120, height: 75, loading: "lazy" })
					.appendTo($row);
			}
			var $body = $("<div>").addClass("restricted-adventure-body").appendTo($row);
			$("<p>").addClass("restricted-comment-meta").text(
				"#" + adv.id + " · " + (adv.user || "?") + " · " + (adv.avail || "") +
				(adv.featured ? " · APPROVED FOR EXPERIMENT OF THE DAY" : "") +
				(adv.takedown_at ? " · UNPUBLISHED " + adv.takedown_at.slice(0, 10) + (adv.avail === "private" ? ", NOW PRIVATE" : ", PUBLISHED AGAIN") : "") +
				(adv.rereview_at ? " · RE-REVIEW REQUESTED " + adv.rereview_at.slice(0, 10) : "") +
				(holdBits.length ? " · " + holdBits.join(", ") : "") +
				(adv.published ? " · published " + adv.published : "")
			).appendTo($body);
			$("<p>").addClass("restricted-comment-text").css("font-weight", "bold").text(adv.title || "Untitled").appendTo($body);
			if (adv.description) {
				$("<p>").addClass("restricted-comment-text").text(adv.description).appendTo($body);
			}
			if (adv.takedown_note) {
				$("<p>").addClass("restricted-comment-meta").text("Note when it was unpublished: " + adv.takedown_note).appendTo($body);
			}
			/* What the publish check found (the author saw it, unless their labels say it). */
			(adv.publish_check || []).forEach(function (finding) {
				var names = { slur: "slurs", strong: "strong language", sexual: "sexual words", empty: "empty screens", back: "choices back to the start", minor: "EXPLICIT, WITH SOMEONE UNDER 18" };
				$("<p>").addClass("restricted-comment-meta restricted-adventure-check").text(
					"Publish check, " + (names[finding.category] || String(finding.label || finding.category).replace(/_/g, " ")) + ": " +
					(finding.items || []).map(function (item) {
						var where = (item.places || []).map(function (p) {
							return p.field === "screen" ? (p.name || "screen " + p.id) : p.field;
						}).join(", ") + (item.more_places ? " +" + item.more_places + " more" : "");
						return (item.word ? item.word + (item.count > 1 ? " ×" + item.count : "") : item.count) + " (" + where + ")";
					}).join("; ") + (finding.more ? "; +" + finding.more + " more" : "")
				).appendTo($body);
			});
			$("<p>").addClass("restricted-comment-meta").text(
				"Labels: " + (adv.content_labels ? adv.content_labels.replace(/_/g, " ").replace(/,/g, ", ") : "none") +
				(adv.labels_by ? " (labeled by " + adv.labels_by + ")" : adv.labels_stated === "all" ? " (author: that is everything)" : adv.labels_stated === "unsaid" ? " (author: rather not say)" : " (author never asked)")
			).appendTo($body);
			if ((adv.content_flags || []).length) {
				$("<p>").addClass("restricted-comment-meta").text("Flags: " + adv.content_flags.join(", ")).appendTo($body);
			}
			$("<p>").addClass("restricted-adventure-read").append(readLink(adv.id, adv.labels_stated ? "Read the whole story" : "Read the whole story and label it")).appendTo($body);
			var $note = $("<label>").text("Note to the author ").append(
				$("<input>").attr({
					type: "text",
					class: "restricted-adventure-note",
					maxlength: 500,
					placeholder: "Needed to unpublish or delete"
				})
			).appendTo($body);
			$note.css({ display: "block", margin: "8px 0" }).find("input").css({ display: "block", boxSizing: "border-box", width: "100%", marginTop: "4px" });
			var $actions = $("<div>").addClass("restricted-actions").appendTo($body);
			$("<button>").attr({
				type: "button",
				"data-featured": adv.featured ? "1" : "0"
			}).addClass("restricted-btn restricted-adventure-feature")
				.text(adv.featured ? "Take off Experiment of the Day" : "Approve for Experiment of the Day")
				.appendTo(adv.avail === "private" && !adv.featured ? $() : $actions);
			/* One nobody has labelled is accepted where it is read. */
			if (adv.avail === "private") {
				$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--primary restricted-adventure-accept").text("Accept (stays Private)").appendTo($actions);
			} else if (adv.labels_stated) {
				var marked = adv.avail === "restricted";
				$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--primary restricted-adventure-accept").text(marked ? "Accept and make it Public" : "Accept").appendTo($actions);
				$("<button>").attr("type", "button").addClass("restricted-btn restricted-adventure-restricted").text(marked ? "Keep it Restricted" : "Accept as Restricted").appendTo($actions);
			}
			$("<button>").attr("type", "button").addClass("restricted-btn restricted-adventure-unpublish").text("Unpublish").appendTo($actions);
			$("<button>").attr("type", "button").addClass("restricted-btn restricted-btn--danger restricted-adventure-reject").text("Delete").appendTo($actions);
			if (adv.user) {
				$("<button>").attr({
					type: "button",
					"data-user": adv.user,
					"data-probation": adv.author_probation ? "0" : "1"
				}).addClass("restricted-btn restricted-adventure-probation")
					.text(adv.author_probation ? "Clear author probation" : "Put author on probation")
					.appendTo($actions);
			}
			$wrap.append($item);
		});
	}

	function defaultMascotKey() {
		var key = "";
		(state.mascots || []).some(function (mascot) {
			if (mascot.is_default) {
				key = mascot.key;
				return true;
			}
			return false;
		});
		return key || ((state.mascots || [])[0] && state.mascots[0].key) || "";
	}

	function renderState(next, selection) {
		var firstRender = state === null;
		var selectedMascot = selection.mascot;
		var selectedInteraction = selection.interaction;
		state = next;
		var users = (state.users || []).map(function (name) {
			return { value: name, label: name };
		});
		var $users = root.find("#restricted_users").empty();
		users.forEach(function (user) {
			$("<option>").val(user.value).appendTo($users);
		});
		var mascotRows = (state.mascots || []).map(function (m) {
			return { value: m.key, label: m.display_name + " [" + m.key + "]" + (m.is_default ? ", the default" : "") };
		});
		selectedMascot = selectedMascot || (state.mascots[0] && state.mascots[0].key) || "";
		fillOptions(root.find("#restricted_mascot_select"), mascotRows, selectedMascot);
		var previewMascot = value("#restricted_preview_mascot") || defaultMascotKey();
		fillOptions(root.find("#restricted_preview_mascot"), mascotRows, previewMascot);
		showMascot(findByKey(state.mascots, selectedMascot) || blankMascot());

		var interactionRows = (state.interactions || []).map(function (i) {
			return { value: i.key, label: i.title + " [" + i.key + "]" };
		});
		selectedInteraction = selectedInteraction || (state.interactions[0] && state.interactions[0].key) || "";
		fillOptions(root.find("#restricted_interaction_select"), interactionRows, selectedInteraction);

		var eventRows = Object.keys(state.events || {}).map(function (key) {
			return { value: key, label: state.events[key].label + " [" + key + "]" };
		});
		fillOptions(root.find("#restricted_interaction_event"), eventRows);
		var featureRows = Object.keys(state.features || {}).map(function (key) {
			return { value: key, label: state.features[key].label };
		});
		fillOptions(root.find("#restricted_interaction_feature"), featureRows, undefined, "Anywhere");
		root.find("#restricted_choice_help").text("Buttons: " + Object.keys(state.choices || {}).map(function (id) {
			return id + " (" + state.choices[id] + ")";
		}).join(", ") + ". Every step also has an × that closes it.");
		showInteraction(findByKey(state.interactions, selectedInteraction));

		var degreeRows = Object.keys(state.degrees || {}).map(function (key) {
			return { value: key, label: state.degrees[key].label + " — " + state.degrees[key].blurb };
		});
		fillOptions(root.find("#restricted_degree_key"), degreeRows, value("#restricted_degree_key") || undefined);
		renderDegreeCatalog();
		renderDegreeLevels();

		/* An unrelated save must not wipe a half-written news item. */
		var keepDraft = !firstRender && selection.news === undefined;
		var newsSelected = keepDraft ? value("#restricted_news_select") : (selection.news || "");
		renderNewsOptions(newsSelected);
		if (!keepDraft || (newsSelected && !findNews(newsSelected))) {
			showNews(findNews(value("#restricted_news_select")));
		}

		renderComments(state.comments || [], state.comments_waiting || 0);
		renderAdventures(state.adventures || [], state.unlabelled || [], state.label_reports || [], state.to_read || 0);
		renderStoryReports(state.story_reports || []);
		renderSuspended(state.suspended || []);
		updateMascotPreview();
	}

	function reload(selection, message) {
		status(message || "Loading authorization records…");
		return post("state").done(function (res) {
			if (!res || !res.ok) {
				status((res && res.error) || "Could not load restricted records.", true);
				return;
			}
			renderState(res, selection || {});
			status(message || "");
		}).fail(function (xhr) {
			status(errorText(xhr, "Network error loading restricted records."), true);
		});
	}

	function mutate(action, payload, success, selection) {
		status("Saving…");
		return post(action, payload).done(function (res) {
			if (!res || !res.ok) {
				status((res && res.error) || "Action failed.", true);
				return;
			}
			reload(typeof selection === "function" ? selection(res) : selection, success || "Saved.");
		}).fail(function (xhr) {
			status(errorText(xhr, "Network error."), true);
		});
	}

	function scanPosesForKey(key) {
		if (!/^[a-z0-9_]{1,64}$/.test(key)) {
			renderPoseGallery({}, (state && state.poses) || ["done", "explain", "idle", "offer"]);
			updateMascotPreview();
			return;
		}
		post("scan_poses", { key: key }).done(function (res) {
			if (!res || !res.ok || value("#restricted_mascot_key") !== key) {
				return;
			}
			renderPoseGallery(res.found || {}, res.missing || []);
			updateMascotPreview();
		});
	}

	function setThemeColor($input, color) {
		var next = color || "";
		if ($input.data("minicolors-initialized")) {
			suppressPreview = true;
			$input.minicolors("value", next);
			suppressPreview = false;
			return;
		}
		$input.val(next);
	}

	function initThemePickers() {
		if (!root || typeof $.fn.minicolors !== "function") return;
		root.find("#restricted_mascot_form .adv-color").minicolors({
			change: function () {
				if (!suppressPreview) updateMascotPreview();
			},
			theme: "default"
		});
	}

	function mountDock() {
		dock = root.find("#restricted_dock");
		var $panel = root.closest(".ms-room-overlay-panel");
		if ($panel.length && dock.length) {
			$panel.children("#restricted_dock").remove();
			$panel.append(dock);
		}
	}

	function bind() {
		root.off(".restricted");
		root.on("click.restricted", "[data-restricted-view]", function () {
			activateView($(this).attr("data-restricted-view"));
		});

		root.on("change.restricted", "#restricted_mascot_select", function () {
			showMascot(findByKey(state.mascots, $(this).val()) || blankMascot());
		});
		root.on("click.restricted", "#restricted_mascot_new", function () {
			root.find("#restricted_mascot_select").val("");
			showMascot(blankMascot());
		});
		root.on("input.restricted", "#restricted_mascot_key", function () {
			var key = value("#restricted_mascot_key");
			window.clearTimeout(scanTimer);
			scanTimer = window.setTimeout(function () {
				scanPosesForKey(key);
			}, 250);
		});
		root.on("input.restricted change.restricted", "#restricted_mascot_form input, #restricted_mascot_form textarea, #restricted_mascot_form select", function () {
			if (suppressPreview || $(this).is("#restricted_mascot_select")) return;
			updateMascotPreview();
		});
		root.on("click.restricted", "#restricted_mascot_save", function () {
			var mascot = currentMascot();
			mutate("save_mascot", { mascot: mascot }, "Mascot saved.", { mascot: mascot.key });
		});
		root.on("click.restricted", "#restricted_mascot_reset", function () {
			var key = value("#restricted_mascot_key");
			if (key && window.confirm("Reset " + key + " to its built-in definition?")) {
				mutate("reset_mascot", { key: key }, "Mascot reset.", { mascot: key });
			}
		});
		root.on("click.restricted", "#restricted_mascot_delete", function () {
			var key = value("#restricted_mascot_key");
			if (key && window.confirm("Delete custom mascot " + key + "?")) {
				mutate("delete_mascot", { key: key }, "Mascot deleted.");
			}
		});

		root.on("change.restricted", "#restricted_interaction_select", function () {
			showInteraction(findByKey(state.interactions, $(this).val()));
			$dock().find("#restricted_preview").empty();
		});
		root.on("click.restricted", "#restricted_interaction_new", function () {
			root.find("#restricted_interaction_select").val("");
			showInteraction(blankInteraction());
			$dock().find("#restricted_preview").empty();
		});
		root.on("click.restricted", "#restricted_beat_add", function () {
			root.find("#restricted_beats").append(beatRow());
		});
		root.on("click.restricted", ".restricted-beat-remove", function () {
			$(this).closest(".restricted-beat").remove();
		});
		root.on("change.restricted", ".restricted-beat-pose-select", function () {
			var $custom = $(this).siblings(".restricted-beat-pose-custom");
			if ($(this).val() === "__new") {
				$custom.show().trigger("focus");
			} else {
				$custom.hide().val("");
			}
		});
		root.on("click.restricted", "#restricted_interaction_save", function () {
			var interaction = currentInteraction();
			mutate("save_interaction", { interaction: interaction }, "Saved.", {
				interaction: interaction.key,
				mascot: value("#restricted_mascot_select")
			});
		});
		root.on("click.restricted", "#restricted_interaction_reset", function () {
			var key = value("#restricted_interaction_key");
			if (key && window.confirm("Reset " + key + " to its built-in definition?")) {
				mutate("reset_interaction", { key: key }, "Interaction reset.", { interaction: key });
			}
		});
		root.on("click.restricted", "#restricted_interaction_delete", function () {
			var key = value("#restricted_interaction_key");
			if (key && window.confirm("Delete custom interaction " + key + "?")) {
				mutate("delete_interaction", { key: key }, "Interaction deleted.");
			}
		});
		/* Any button goes on to the next step, and the last one closes it. */
		var previewNext = "";
		function preview(beat) {
			status("Rendering preview…");
			post("preview_interaction", {
				interaction: currentInteraction(),
				beat_id: beat || "",
				mascot_key: value("#restricted_preview_mascot")
			}).done(function (res) {
				if (!res || !res.ok) {
					status((res && res.error) || "Preview failed.", true);
					return;
				}
				previewNext = res.next || "";
				$dock().find("#restricted_preview").html(res.html || "");
				status("Preview does not change anyone's progress.");
			}).fail(function (xhr) {
				status(errorText(xhr, "Preview failed."), true);
			});
		}
		root.on("click.restricted", "#restricted_interaction_preview", function () { preview(""); });
		$dock().off(".restrictedDock").on("click.restrictedDock", "#guide_preview_panel [data-guide-preview-choice]", function (event) {
			event.preventDefault();
			if (previewNext) {
				preview(previewNext);
				return;
			}
			$dock().find("#restricted_preview").empty();
			status("Preview closed; guide progress was not changed.");
		});
		root.on("click.restricted", "#restricted_reset_progress", function () {
			if (window.confirm("Clear your own guide history so first-visit offers can run again?")) {
				mutate("reset_my_guide_progress", {}, "Your guide history was reset. The tour starts next time you go to Home.").done(function (res) {
					if (res && res.ok) window.CHOOSOLOGY_FIRST_LOGIN = 1;
				});
			}
		});

		root.on("change.restricted", "#restricted_news_select", function () {
			showNews(findNews($(this).val()));
		});
		root.on("click.restricted", "#restricted_news_new", function () {
			root.find("#restricted_news_select").val("");
			showNews(null);
			root.find("#restricted_news_headline").trigger("focus");
		});
		root.on("change.restricted", "input[name='restricted_news_kind']", applyNewsKind);
		root.on("click.restricted", "#restricted_news_save", function () {
			var item = currentNews();
			var noun = item.kind === "update" ? "Minor update" : "News post";
			mutate("save_news", { item: item }, noun + (item.id ? " saved." : " published."), function (res) {
				return { news: newsKey(res.kind, res.id) };
			});
		});
		root.on("click.restricted", "#restricted_news_delete", function () {
			var item = currentNews();
			if (!item.id) return;
			var noun = item.kind === "update" ? "minor update" : "news post";
			if (window.confirm("Delete this " + noun + " permanently?")) {
				mutate("delete_news", { kind: item.kind, id: item.id }, "Item deleted.", { news: "" });
			}
		});

		root.on("submit.restricted", "#restricted_degree_form", function () {
			grantDegree(value("#restricted_degree_user"), value("#restricted_degree_key"), value("#restricted_degree_level"));
		});
		root.on("change.restricted", "#restricted_degree_key", renderDegreeLevels);
		/* A Degree was saved in the editor below (scripts/degree-admin.js). */
		$(document).off("choosology:degrees").on("choosology:degrees", function () {
			if (!root || !root.closest("body").length) return;
			reload({}, "Degree saved.");
			if (recordUser) lookupRecord(recordUser, true);
		});
		root.on("submit.restricted", "#restricted_record_form", function () {
			lookupRecord(value("#restricted_record_user"));
		});
		root.on("click.restricted", ".restricted-record-grant", function () {
			if (recordUser) {
				grantDegree(recordUser, String($(this).attr("data-degree-key") || ""), $(this).attr("data-degree-level-to"));
			}
		});
		root.on("change.restricted", "input[name='restricted_scrip_scope']", function () {
			var all = root.find("input[name='restricted_scrip_scope']:checked").val() === "all";
			root.find("#restricted_scrip_user").prop("disabled", all);
		});
		root.on("submit.restricted", "#restricted_scrip_form", function () {
			var scope = root.find("input[name='restricted_scrip_scope']:checked").val() || "one";
			if (scope === "all" && !window.confirm("Award DataScrip to every account?")) {
				return;
			}
			mutate("award_scrip", {
				scope: scope,
				to: value("#restricted_scrip_user"),
				amount: parseInt(value("#restricted_scrip_amount"), 10) || 0,
				memo: value("#restricted_scrip_memo")
			}, "DataScrip awarded.");
		});

		root.on("click.restricted", ".restricted-comment-approve, .restricted-comment-delete", function () {
			var $item = $(this).closest("[data-comment-id]");
			var mode = $(this).hasClass("restricted-comment-delete") ? "delete" : "approve";
			if (mode === "delete" && !window.confirm("Delete this comment permanently?")) {
				return;
			}
			mutate("moderate_comment", {
				mode: mode,
				comment_id: parseInt($item.attr("data-comment-id"), 10) || 0
			}, mode === "delete" ? "Comment deleted." : "Comment approved.");
		});
		root.on("click.restricted", "#restricted_comments_approve_all", function () {
			var shown = root.find("#restricted_comments .restricted-comment:not(.restricted-comment--reported)").map(function () {
				return parseInt($(this).attr("data-comment-id"), 10) || 0;
			}).get();
			if (shown.length && window.confirm("Approve the " + shown.length + " comments listed here?")) {
				mutate("moderate_comment", { mode: "approve_all", comment_ids: shown }, "Those comments are approved.");
			}
		});

		/* Decisions are made in the tab the story opens in: catch up when this one is back in view. */
		root.on("click.restricted auxclick.restricted", "[data-review-read]", function () {
			$(window).off("focus.review").one("focus.review", function () {
				if ($.contains(document.documentElement, root[0])) {
					reload({});
				}
			});
		});

		root.on("click.restricted", ".restricted-report-settle", function () {
			var answer = $(this).attr("data-answer");
			mutate("settle_report", {
				adventure_id: parseInt($(this).closest("[data-adventure-id]").attr("data-adventure-id"), 10) || 0,
				answer: answer
			}, answer === "hold" ? "Hidden. Accept, unpublish or delete it when you’ve decided." : "Closed.");
		});

		root.on("click.restricted", ".restricted-label-settle", function () {
			var $item = $(this).closest("[data-label]");
			var applies = $(this).attr("data-applies") === "1";
			mutate("settle_label", {
				adventure_id: parseInt($item.attr("data-adventure-id"), 10) || 0,
				label: $item.attr("data-label"),
				applies: applies ? 1 : 0
			}, applies ? "Label added, and its author told." : "Turned down. It can’t be suggested again.");
		});

		root.on("click.restricted", ".restricted-adventure-feature", function () {
			var $item = $(this).closest("[data-adventure-id]");
			var turnOn = $(this).attr("data-featured") !== "1";
			mutate("daily_approve", {
				adventure_id: parseInt($item.attr("data-adventure-id"), 10) || 0,
				on: turnOn ? 1 : 0
			}, turnOn ? "Approved for Experiment of the Day." : "Taken off Experiment of the Day.");
		});

		root.on("click.restricted", ".restricted-adventure-accept, .restricted-adventure-restricted, .restricted-adventure-unpublish, .restricted-adventure-reject", function () {
			var $item = $(this).closest("[data-adventure-id]");
			var mode = "accept";
			if ($(this).hasClass("restricted-adventure-restricted")) {
				mode = "accept_restricted";
			} else if ($(this).hasClass("restricted-adventure-unpublish")) {
				mode = "unpublish";
			} else if ($(this).hasClass("restricted-adventure-reject")) {
				mode = "reject";
			}
			var note = String($item.find(".restricted-adventure-note").val() || "").trim();
			if (!note && (mode === "reject" || mode === "unpublish")) {
				status("Write a note to the author first.", true);
				$item.find(".restricted-adventure-note").trigger("focus");
				return;
			}
			if (mode === "reject" && !window.confirm("Delete this experiment for good and send its author your note?")) {
				return;
			}
			mutate("moderate_adventure", {
				mode: mode,
				adventure_id: parseInt($item.attr("data-adventure-id"), 10) || 0,
				note: note
			}, { reject: "Deleted, and its author told.", unpublish: "Unpublished, and its author told." }[mode] || "Adventure review saved.");
		});

		root.on("click.restricted", ".restricted-adventure-probation", function () {
			var user = $(this).attr("data-user") || "";
			var on = $(this).attr("data-probation") === "1";
			mutate("set_probation", {
				user: user,
				probation: on ? 1 : 0
			}, on ? "Author placed on probation." : "Probation cleared.");
		});

		root.on("submit.restricted", "#restricted_suspend_form", function () {
			var user = value("#restricted_suspend_user");
			if (window.confirm("Suspend " + user + "? They’ll be signed out and unable to sign in until you lift it.")) {
				mutate("suspend", { user: user, reason: value("#restricted_suspend_reason") }, "Account suspended.").done(function (res) {
					if (res && res.ok) {
						root.find("#restricted_suspend_form")[0].reset();
					}
				});
			}
		});

		root.on("click.restricted", ".restricted-unsuspend", function () {
			mutate("unsuspend", { user: $(this).attr("data-user") }, "Suspension lifted.");
		});

		root.on("submit.restricted", "#restricted_probation_form", function () {
			mutate("set_probation", {
				user: value("#restricted_probation_user"),
				probation: value("#restricted_probation_state") === "1" ? 1 : 0
			}, "Probation updated.");
		});
	}

	function init(node) {
		root = $(node);
		if (!root.length) return;
		state = null;
		recordUser = "";
		/* Set by the route: #/admin/news/12 opens that post in the News Desk. */
		var focus = window.ChoosologyRestrictedFocus || null;
		window.ChoosologyRestrictedFocus = null;
		mountDock();
		initThemePickers();
		bind();
		if (focus && focus.view) {
			activateView(focus.view);
		}
		reload(focus && focus.view === "news" && focus.id ? { news: newsKey(focus.kind || "news", focus.id) } : {});
	}

	window.ChoosologyRestricted = { init: init };
})(window, jQuery);
