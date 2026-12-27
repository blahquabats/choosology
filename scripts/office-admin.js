/**
 * Admin → Office Shop: add and edit My Office décor and trinkets
 * (API ajax/officeadmin.php). Images are checked against the slot's exact size
 * here and again on the server.
 */
(function (window, $) {
	"use strict";

	var root = null;
	var data = null;
	var pendingImage = "";   /* data URL of a checked upload, sent with Save */

	/* Back to front, as mystuff/office.php stacks them. */
	var ORDER = ["window", "wallpaper", "flooring", "frame", "@fixtures", "bookshelf", "corner", "desk", "computer", "mascot", "@props", "lighting"];

	function api(action, payload) {
		var url = typeof window.choosologyUrl === "function" ? window.choosologyUrl("ajax/officeadmin.php") : "/ajax/officeadmin.php";
		return $.ajax({
			url: url,
			method: "POST",
			contentType: "application/json; charset=utf-8",
			dataType: "json",
			data: JSON.stringify($.extend({ action: action }, payload || {}))
		});
	}

	function $f(id) {
		return root.find(id);
	}

	function status(text, isError) {
		$f("#office_admin_status").toggleClass("is-error", !!isError).text(text || "");
	}

	function findItem(key) {
		var hit = null;
		((data && data.items) || []).some(function (item) {
			if (item.item_key === key) { hit = item; return true; }
			return false;
		});
		return hit;
	}

	function slotInfo(slot) {
		return (data && data.slots && data.slots[slot]) || null;
	}

	function reqPhrase(type, count) {
		var label = "";
		((data && data.requirements) || []).some(function (r) {
			if (r.value === type) { label = count === 1 ? r.one : r.many; return true; }
			return false;
		});
		return count + " " + label;
	}

	function renderSelect(selected) {
		var $sel = $f("#office_admin_select").empty();
		$("<option>").val("").text("New item…").appendTo($sel);
		var groups = {};
		(data.items || []).forEach(function (item) {
			var info = slotInfo(item.slot);
			var name = info ? info.label : item.slot;
			if (!groups[name]) {
				groups[name] = $("<optgroup>").attr("label", name).appendTo($sel);
			}
			var tags = [];
			if (!item.active) tags.push("not offered");
			if (item.unlock_rule === "starter") tags.push("starter");
			if (item.unlock_rule.indexOf("degree:") === 0) tags.push("Degree trinket");
			$("<option>").val(item.item_key)
				.text(item.label + (tags.length ? " (" + tags.join(", ") + ")" : ""))
				.appendTo(groups[name]);
		});
		$sel.val(selected || "");
	}

	function templateUrl(slot, key) {
		var base = typeof window.choosologyUrl === "function" ? window.choosologyUrl("ajax/officeadmin.php") : "/ajax/officeadmin.php";
		return base + "?template=" + encodeURIComponent(slot) + (key ? "&item=" + encodeURIComponent(key) : "");
	}

	/* The room in grey placeholders with only this item in color, its area outlined. */
	function renderPreview(item) {
		var slot = $f("#office_admin_slot").val();
		var info = slotInfo(slot);
		var $box = $f("#office_admin_preview").empty().attr("data-kind", info ? info.kind : "");
		var src = pendingImage || (item ? item.asset_url : "");
		$f("#office_admin_dims").text(info
			? "(" + info.width + "×" + info.height + " px PNG" + (info.kind === "decor" && (info.width !== 320 || info.height !== 200) ? ", placed at " + info.x + "," + info.y + " in the room" : "") + ")"
			: "");
		$f("#office_admin_slotnote").text(info ? info.note : "");
		$f("#office_admin_template")
			.attr("href", info ? templateUrl(slot, item ? item.item_key : "") : "#")
			.text(info ? "Download template (" + info.width + "×" + info.height + ")" : "Download template");
		if (!info || info.kind === "trinket") {
			if (src) {
				$("<img>").attr({ src: src, alt: "" }).addClass("office-admin-preview-icon").appendTo($box);
			} else {
				$("<span>").addClass("office-admin-preview-empty").text("No image yet").appendTo($box);
			}
			return;
		}
		var starter = {};
		(data.items || []).forEach(function (it) {
			if (it.unlock_rule === "starter") starter[it.slot] = it.asset_url;
		});
		ORDER.forEach(function (layer) {
			if (layer === "lighting" && slot !== "lighting") return;   /* placeholders skip the light */
			if (layer === slot) {
				if (!src) return;
				var $piece = $("<img>").attr({ src: src, alt: "" }).addClass("office-admin-preview-piece");
				if (pendingImage) {
					/* A fresh upload is slot-sized: show it at its spot. */
					$piece.css({ left: info.x + "px", top: info.y + "px", width: info.width + "px", height: info.height + "px" });
				}
				$piece.appendTo($box);
				return;
			}
			var url = layer === "@fixtures" ? data.room.fixtures : layer === "@props" ? data.room.props : starter[layer];
			if (url) {
				$("<img>").attr({ src: url, alt: "" }).addClass("is-placeholder").appendTo($box);
			}
		});
		if (info.width !== 320 || info.height !== 200) {
			$("<span>").addClass("office-admin-region").attr("title", "This slot's area")
				.css({ left: info.x + "px", top: info.y + "px", width: info.width + "px", height: info.height + "px" })
				.appendTo($box);
		}
		if (!src) {
			$("<span>").addClass("office-admin-preview-empty").text("No image yet").appendTo($box);
		}
	}

	function renderSummary() {
		var price = parseInt($f("#office_admin_price").val(), 10) || 0;
		var type = $f("#office_admin_req_type").val();
		var count = parseInt($f("#office_admin_req_count").val(), 10) || 0;
		var text;
		if (!$f("#office_admin_active").is(":checked")) {
			text = "Not offered: it stays out of the shop, nobody new receives it, and members who own it keep it.";
		} else if (price > 0 && type) {
			text = "Members can buy it for " + price + " DataScrip, or receive it free once they reach " + reqPhrase(type, count) + ".";
		} else if (price > 0) {
			text = "Members can buy it for " + price + " DataScrip.";
		} else if (type) {
			text = "Not for sale: members receive it once they reach " + reqPhrase(type, count) + ".";
		} else {
			text = "A gift: every member receives it (and sees it in the toast).";
		}
		$f("#office_admin_req_count").prop("disabled", !type);
		$f("#office_admin_summary").text(text);
	}

	function showItem(item) {
		pendingImage = "";
		$f("#office_admin_file").val("");
		$f("#office_admin_imgcheck").removeClass("is-ok is-error").text("");
		$f("#office_admin_mode").text(item ? "Edit “" + item.label + "”" : "New item");
		$f("#office_admin_save").text(item ? "Save changes" : "Add item");
		$f("#office_admin_slot").val(item ? item.slot : ($f("#office_admin_slot").val() || "wallpaper")).prop("disabled", !!item);
		$f("#office_admin_label").val(item ? item.label : "");
		$f("#office_admin_blurb").val(item ? item.blurb : "");
		$f("#office_admin_price").val(item ? item.price : 0);
		$f("#office_admin_req_type").val(item ? item.req_type : "");
		$f("#office_admin_req_count").val(item && item.req_count ? item.req_count : 1);
		$f("#office_admin_active").prop("checked", item ? !!item.active : true);
		var meta = "";
		if (item) {
			meta = (item.built_in ? "Built-in item" : "Added by an admin") + " · owned by " + item.owners + " member" + (item.owners === 1 ? "" : "s");
			if (item.unlock_rule === "starter") meta += " · every member starts with it";
			if (item.unlock_rule.indexOf("degree:") === 0) meta += " · also comes with a Degree";
			meta += ". Choose a new PNG only to replace the image.";
		}
		$f("#office_admin_meta").text(meta);
		renderPreview(item);
		renderSummary();
	}

	function load(selected) {
		return api("list").done(function (res) {
			if (!res || !res.ok) {
				status((res && res.error) || "Could not load the shop.", true);
				return;
			}
			data = res;
			var $slot = $f("#office_admin_slot").empty();
			Object.keys(res.slots).forEach(function (key) {
				$("<option>").val(key).text(res.slots[key].label + " (" + res.slots[key].width + "×" + res.slots[key].height + ")").appendTo($slot);
			});
			var $req = $f("#office_admin_req_type").empty();
			$("<option>").val("").text("None").appendTo($req);
			res.requirements.forEach(function (r) {
				$("<option>").val(r.value).text(r.label).appendTo($req);
			});
			renderSelect(selected);
			showItem(findItem(selected || ""));
		}).fail(function (xhr) {
			status((xhr.responseJSON && xhr.responseJSON.error) || "Could not load the shop.", true);
		});
	}

	function checkFile(file) {
		pendingImage = "";
		var $msg = $f("#office_admin_imgcheck").removeClass("is-ok is-error");
		var info = slotInfo($f("#office_admin_slot").val());
		if (!file) { renderPreview(findItem($f("#office_admin_select").val())); return; }
		if (file.type !== "image/png") {
			$msg.addClass("is-error").text("Choose a PNG file.");
			return;
		}
		var reader = new FileReader();
		reader.onload = function () {
			var url = String(reader.result || "");
			var img = new Image();
			img.onload = function () {
				var w = img.naturalWidth, h = img.naturalHeight;
				if (info && (w !== info.width || h !== info.height)) {
					$msg.addClass("is-error").text("✗ " + w + "×" + h + " px. " + info.label + " needs exactly " + info.width + "×" + info.height + " px.");
					return;
				}
				pendingImage = url;
				$msg.addClass("is-ok").text("✓ " + w + "×" + h + " px, the right size. It is saved with the item.");
				renderPreview(findItem($f("#office_admin_select").val()));
			};
			img.onerror = function () { $msg.addClass("is-error").text("That file could not be read as an image."); };
			img.src = url;
		};
		reader.readAsDataURL(file);
	}

	function save() {
		var key = $f("#office_admin_select").val();
		var $file = $f("#office_admin_file")[0];
		if ($file && $file.files && $file.files.length && !pendingImage) {
			status("Fix the image first, or clear the file choice.", true);
			return;
		}
		status("Saving…");
		api("save", {
			item: {
				item_key: key,
				slot: $f("#office_admin_slot").val(),
				label: $f("#office_admin_label").val(),
				blurb: $f("#office_admin_blurb").val(),
				price: parseInt($f("#office_admin_price").val(), 10) || 0,
				req_type: $f("#office_admin_req_type").val(),
				req_count: parseInt($f("#office_admin_req_count").val(), 10) || 0,
				active: $f("#office_admin_active").is(":checked") ? 1 : 0
			},
			image_data: pendingImage
		}).done(function (res) {
			if (!res || !res.ok) {
				status((res && res.error) || "Could not save.", true);
				return;
			}
			data = res;
			renderSelect(res.item_key);
			showItem(findItem(res.item_key));
			status(key ? "Saved." : "Item added.");
		}).fail(function (xhr) {
			status((xhr.responseJSON && xhr.responseJSON.error) || "Could not save.", true);
		});
	}

	function init(node) {
		root = $(node);
		if (!root.length || !root.find("#office_admin_form").length) return;
		root.off(".officeAdmin");
		root.on("change.officeAdmin", "#office_admin_select", function () { showItem(findItem($(this).val())); status(""); });
		root.on("click.officeAdmin", "#office_admin_new", function () {
			$f("#office_admin_select").val("");
			showItem(null);
			status("");
			$f("#office_admin_label").trigger("focus");
		});
		root.on("change.officeAdmin", "#office_admin_slot", function () {
			var $file = $f("#office_admin_file")[0];
			checkFile($file && $file.files ? $file.files[0] : null);
			renderPreview(null);
		});
		root.on("change.officeAdmin", "#office_admin_file", function () { checkFile(this.files && this.files[0]); });
		root.on("input.officeAdmin change.officeAdmin", "#office_admin_price, #office_admin_req_type, #office_admin_req_count, #office_admin_active", renderSummary);
		root.on("click.officeAdmin", "#office_admin_save", save);
		load("");
	}

	window.ChoosologyOfficeAdmin = { init: init };
})(window, jQuery);
