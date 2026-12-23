/**
 * Admin → Degrees: add or change a Degree, its up to four levels and a trinket picture for
 * each (API ajax/degreeadmin.php). Saving fires "choosology:degrees" so the grant form, the
 * catalog and the records beside it (scripts/restricted.js) reload.
 */
(function (window, $) {
	"use strict";

	var LEVELS = [1, 2, 3, 4];
	var root = null;
	var data = null;
	var pending = {};   /* level → data URL of a checked PNG */
	var reset = {};     /* level → true: back to its default picture */

	function api(action, payload) {
		var url = typeof window.choosologyUrl === "function" ? window.choosologyUrl("ajax/degreeadmin.php") : "/ajax/degreeadmin.php";
		return $.ajax({
			url: url,
			method: "POST",
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify($.extend({ action: action }, payload || {}))
		});
	}

	function $f(name) { return root.find("#degree_admin_" + name); }
	function status(text, isError) { $f("status").toggleClass("is-error", !!isError).text(text || ""); }
	function failed(xhr, fallback) { status((xhr.responseJSON && xhr.responseJSON.error) || fallback, true); }
	function current() {
		var key = $f("select").val();
		return data ? data.degrees.filter(function (d) { return d.key === key; })[0] || null : null;
	}
	function total(level) { return String(root.find("[data-degree-total='" + level + "']").val() || "").trim(); }

	/* A level is in use once it has a total (the first always is). */
	function used(level) { return level === 1 || (!!$f("metric").val() && total(level) !== ""); }

	/* The picture a level shows: its own, else the nearest one below. */
	function picture(level) {
		var d = current();
		if (pending[level]) return pending[level];
		if (level === 1) return d ? d.pictures[1] : "";
		if (d && !reset[level] && d.levels[level] && (d.own_pictures[level] || d.images[level])) return d.pictures[level];
		return picture(level - 1);
	}

	function paint() {
		var d = current();
		var metric = $f("metric").val();
		var reward = parseInt($f("reward").val(), 10) || 0;
		LEVELS.forEach(function (l) {
			var $row = root.find("[data-degree-level='" + l + "']");
			var on = used(l);
			var src = on ? picture(l) : "";
			$row.toggleClass("is-off", !on);
			$row.find("[data-degree-total]").prop("disabled", !metric || (l === 1 && !!d && d.built_in));
			$row.find(".degree-admin-first").prop("hidden", l !== 1 || !(d && d.built_in) && !!metric)
				.text(d && d.built_in ? "The first time" : "Granted by an admin");
			$row.find("[data-degree-total='1']").prop("hidden", l === 1 && (!metric || !!(d && d.built_in)));
			$row.find(".degree-admin-scrip").text(on ? reward * l : "–");
			$row.find("input[type=file]").prop("disabled", !on).parent().toggleClass("is-disabled", !on);
			$row.find("[data-degree-reset]").text(pending[l] ? "Undo picture" : "Remove picture").prop("hidden", !(pending[l] || (d && l > 1 && d.own_pictures[l] && !reset[l])));
			$row.find(".degree-admin-trinket").attr("src", src || null).prop("hidden", !src);
			$row.find(".degree-admin-stand").attr("src", (data.pedestals && data.pedestals[l]) || null).prop("hidden", !on || !data.pedestals[l]);
			$row.find(".degree-admin-plain").prop("hidden", !on || l !== 1);
			var n = d && d.holders ? d.holders[l] || 0 : 0;
			$row.find(".degree-admin-holders").text(d ? n : "–");
		});
	}

	function show(d) {
		pending = {};
		reset = {};
		$f("mode").text(d ? "Edit “" + d.label + "”" : "New Degree");
		$f("save").text(d ? "Save changes" : "Add Degree");
		$f("label").val(d ? d.label : "");
		$f("blurb").val(d ? d.blurb : "");
		$f("group").val(d ? d.group : "authoring");
		$f("metric").find("option[value='']").text(d && d.built_in ? "Nothing (one level only)" : "Nothing: admins grant it");
		$f("metric").val(d ? d.metric : (data.metrics[0] || {}).value);
		$f("reward").val(d ? d.reward : 15);
		$f("trinket_label").val(d && d.trinket ? d.trinket.label : "");
		$f("trinket_blurb").val(d && d.trinket ? d.trinket.blurb : "");
		$f("active").prop("checked", !d || d.active).closest("label").prop("hidden", !!d && d.built_in);
		LEVELS.forEach(function (l) {
			root.find("[data-degree-total='" + l + "']").val(d && d.levels[l] ? d.levels[l] : "");
		});
		root.find("[data-degree-file]").val("");
		$f("imgcheck").removeClass("is-error is-ok").text("");
		$f("note").text(d && d.built_in
			? "A Degree that comes with the site: its first level always comes from doing the thing once."
			: "Members receive each level once their count reaches its total. Raising a total later never takes a level away.");
		paint();
	}

	function take(res, key) {
		data = res;
		var $sel = $f("select").empty();
		$("<option>").val("").text("New Degree…").appendTo($sel);
		res.degrees.forEach(function (d) {
			$("<option>").val(d.key).text(d.label + (d.active ? "" : " (not offered)")).appendTo($sel);
		});
		var $metric = $f("metric").empty();
		$("<option>").val("").text("Nothing").appendTo($metric);
		res.metrics.forEach(function (m) { $("<option>").val(m.value).text(m.label).appendTo($metric); });
		LEVELS.forEach(function (l) { root.find("[data-degree-level='" + l + "'] .degree-admin-name").text(res.level_names[l]); });
		$sel.val(key || "");
		show(current());
	}

	function pick(level, file) {
		var $msg = $f("imgcheck").removeClass("is-ok is-error").text("");
		var name = data.level_names[level];
		if (!file) return;
		if (file.type !== "image/png") {
			$msg.addClass("is-error").text(name + ": choose a PNG file.");
			return;
		}
		var reader = new FileReader();
		reader.onload = function () {
			var img = new Image();
			img.onload = function () {
				if (img.naturalWidth !== 32 || img.naturalHeight !== 32) {
					$msg.addClass("is-error").text(name + ": the picture is " + img.naturalWidth + "×" + img.naturalHeight + " px. Trinkets need exactly 32×32 px.");
					return;
				}
				pending[level] = String(reader.result);
				delete reset[level];
				$msg.addClass("is-ok").text(name + ": picture ready. It is saved with the Degree.");
				paint();
			};
			img.onerror = function () { $msg.addClass("is-error").text(name + ": that file could not be read as an image."); };
			img.src = String(reader.result || "");
		};
		reader.readAsDataURL(file);
	}

	function save() {
		var key = $f("select").val();
		var levels = {};
		var images = {};
		LEVELS.forEach(function (l) {
			levels[l] = total(l);
			if (pending[l] && used(l)) images[l] = pending[l];
		});
		status("Saving…");
		api("save", {
			degree: {
				key: key,
				label: $f("label").val(),
				blurb: $f("blurb").val(),
				group: $f("group").val(),
				metric: $f("metric").val(),
				levels: levels,
				reward: parseInt($f("reward").val(), 10) || 0,
				trinket_label: $f("trinket_label").val(),
				trinket_blurb: $f("trinket_blurb").val(),
				active: $f("active").is(":checked") ? 1 : 0
			},
			images: images,
			reset_images: Object.keys(reset).map(Number)
		}).done(function (res) {
			if (!res || !res.ok) {
				status((res && res.error) || "Could not save.", true);
				return;
			}
			take(res, res.key);
			status(key ? "Saved." : "Degree added.");
			$(document).trigger("choosology:degrees");
		}).fail(function (xhr) { failed(xhr, "Could not save."); });
	}

	function init(node) {
		root = $(node);
		if (!root.length || !$f("form").length) return;
		root.off(".degreeAdmin")
			.on("change.degreeAdmin", "#degree_admin_select", function () { show(current()); status(""); })
			.on("click.degreeAdmin", "#degree_admin_new", function () {
				$f("select").val("");
				show(null);
				status("");
				$f("label").trigger("focus");
			})
			.on("click.degreeAdmin", "[data-degree-edit]", function () {
				$f("select").val($(this).attr("data-degree-edit"));
				show(current());
				status("");
				if ($f("form")[0].scrollIntoView) $f("form")[0].scrollIntoView({ block: "start" });
				$f("label").trigger("focus");
			})
			.on("input.degreeAdmin change.degreeAdmin", "#degree_admin_metric, #degree_admin_reward, [data-degree-total]", paint)
			.on("change.degreeAdmin", "[data-degree-file]", function () {
				pick(parseInt($(this).attr("data-degree-file"), 10), this.files && this.files[0]);
				this.value = "";
			})
			.on("click.degreeAdmin", "[data-degree-reset]", function () {
				var l = parseInt($(this).attr("data-degree-reset"), 10);
				if (pending[l]) delete pending[l];
				else reset[l] = true;
				paint();
			})
			.on("click.degreeAdmin", "#degree_admin_save", save);
		api("list").done(function (res) {
			if (res && res.ok) take(res, "");
			else status((res && res.error) || "Could not load the Degrees.", true);
		}).fail(function (xhr) { failed(xhr, "Could not load the Degrees."); });
	}

	window.ChoosologyDegreeAdmin = { init: init };
})(window, jQuery);
