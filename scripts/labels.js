/**
 * Content labels in Classic, for readers: saving "Content and Theme Control" (labels.php), going on from
 * the notice before a story, and suggesting a label a story is missing or reporting the story. For its author, saying a
 * suggested one doesn't apply (Experiment settings). Server: ajax/labels.php.
 */
(function (root, $) {
	"use strict";

	function post(data) {
		return $.ajax({ type: "POST", url: root.choosologyUrl("ajax/labels.php"), data: data, dataType: "json" })
			.then(function (res) { return res && res.ok ? res : $.Deferred().reject({ responseJSON: res }); });
	}

	$(document)
		.on("submit", "#labelswindow .labels-form", function (e) {
			e.preventDefault();
			var $form = $(this);
			var $button = $form.find("button[type='submit']").prop("disabled", true);
			var $said = $form.find("[role='status']").text("");
			post($form.serialize()).done(function (res) {
				$said.text(res.said);
			}).fail(function (xhr) {
				$said.text(root.requestErrorText(xhr));
			}).always(function () { $button.prop("disabled", false); });
		})
		.on("change", "#labelswindow .labels-form input", function () {
			$(this).closest("form").find("[role='status']").text("");
		})
		.on("click", "[data-labels-suggest]", function () {
			var dialog = $(this).closest(".story-suggest").find("dialog")[0];
			/* The screen being read now, not the one the story opened at. */
			$(dialog).find("input[name='screen']").val($("#story_here").attr("data-screen") || 0);
			$(dialog).find("[role='status']").text("");
			dialog.showModal();
		})
		.on("click", "[data-labels-close]", function () {
			$(this).closest("dialog")[0].close();
		})
		.on("submit", ".labels-dialog form", function (e) {
			e.preventDefault();
			var $form = $(this);
			var $buttons = $form.find("button").prop("disabled", true);
			var $said = $form.find("[role='status']").text("");
			post($form.serialize()).done(function (res) {
				$form.closest("dialog")[0].close();
				$form.closest(".story-suggest").find("[data-labels-suggest]").closest("p").text(res.said);
			}).fail(function (xhr) {
				$said.text(root.requestErrorText(xhr));
			}).always(function () { $buttons.prop("disabled", false); });
		})
		.on("click", "[data-labels-decline]", function () {
			var $button = $(this).prop("disabled", true);
			post({ op: "decline", id: $("#as_advid").val(), label: $button.attr("data-labels-decline") }).done(function (res) {
				$button.replaceWith($("<p role='status'>").text(res.said));
			}).fail(function (xhr) {
				$button.prop("disabled", false);
				root.showAlert(root.requestErrorText(xhr), "error");
			});
		})
		.on("click", "[data-labels-signup]", function () {
			$("#opensignup").trigger("click");
		})
		.on("click", "[data-labels-read]", function () {
			var $button = $(this).prop("disabled", true);
			var id = $button.attr("data-labels-read");
			post({ op: "read", id: id }).done(function () {
				/* The same address again, so the router has nothing to do: the story takes the notice's place. */
				var at = root.location.hash.match(/^#\/view\/\d+\/(\d+)/);
				$button.closest(".genericwindow, #viewwindow").load("view.php?id=" + id + (at ? "&screen=" + at[1] : ""), function (html, status, xhr) {
					if (status === "error") $(this).html(root.loadErrorHtml(xhr));
				});
			}).fail(function (xhr) {
				$button.prop("disabled", false);
				root.showAlert(root.requestErrorText(xhr), "error");
			});
		});
})(window, jQuery);
