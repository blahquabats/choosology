/**
 * The warning an author sees when publishing an experiment in which the publish
 * check found something (server: lib/publish-check.php, ajax/saveadvmeta.php).
 * It takes the place of the settings form inside the Experiment settings panel
 * (#as_check in vised/advsettings.php); scripts/adv-settings.js opens it.
 * A new category needs its heading and note in heading() and note(). A finding with a content
 * label (f.label, f.label_name) offers to add it.
 */
(function (root) {
    "use strict";
    var $ = root.jQuery;
    var current = null;

    function T(key, params) { return root.i18n.t(key, params); }

    function heading(f) {
        switch (f.category) {
        case "label": return f.label_name;
        case "minor": return T("editor.publish_check.minor");
        case "slur": return T("editor.publish_check.slur");
        case "strong": return T("editor.publish_check.strong");
        case "sexual": return T("editor.publish_check.sexual");
        case "empty": return T("editor.publish_check.empty");
        case "back": return T("editor.publish_check.back_to_start");
        default: return T("editor.publish_check.other");
        }
    }

    function note(f) {
        switch (f.category) {
        case "label": return T(f.label === "explicit" && f.sure ? "editor.publish_check.label_hold" : "editor.publish_check.label_note");
        case "minor": return T("editor.publish_check.minor_note");
        case "slur": return T("editor.publish_check.slur_note");
        case "strong": return T("editor.publish_check.strong_note");
        case "sexual": return T("editor.publish_check.sexual_note");
        case "empty": return T("editor.publish_check.empty_note");
        case "back": return T("editor.publish_check.back_to_start_note");
        default: return "";
        }
    }

    /** Pure: one place a word was found, in words. */
    function placeText(place) {
        switch (place.field) {
        case "title": return T("editor.publish_check.place_title");
        case "description": return T("editor.publish_check.place_description");
        case "tags": return T("editor.publish_check.place_tags");
        default:
            return place.name
                ? T("editor.publish_check.place_screen", { name: place.name })
                : T("editor.publish_check.place_screen_unnamed", { id: place.id });
        }
    }

    /** Pure: every place for one word, with how many were left out. */
    function placesText(item) {
        var parts = (item.places || []).map(placeText);
        if (item.more_places > 0) {
            parts.push(T(item.word ? "editor.publish_check.more_places" : "editor.publish_check.more_screens", { n: item.more_places }));
        }
        return parts.join(", ");
    }

    function build(check) {
        var $out = $("<div class='pubcheck-inner'/>");
        $out.append($("<h3 class='pubcheck-title' id='as_check_title' tabindex='-1'/>").text(T("editor.publish_check.title")));
        $out.append($("<p class='pubcheck-intro' id='as_check_intro'/>").text(T("editor.publish_check.intro")));
        (check.findings || []).forEach(function (f) {
            var $g = $("<section class='pubcheck-group'/>").attr("data-category", f.category);
            $g.append($("<h4 class='pubcheck-group-title'/>").text(heading(f)));
            if (note(f)) {
                $g.append($("<p class='pubcheck-note'/>").text(note(f)));
            }
            var $list = $("<ul class='pubcheck-words'/>").appendTo($g);
            (f.items || []).forEach(function (item) {
                if (!item.word) {
                    $("<li/>").text(T("editor.publish_check.screens", { n: item.count, places: placesText(item) })).appendTo($list);
                    return;
                }
                $("<li/>")
                    .append($("<b class='pubcheck-word'/>").text(item.word))
                    .append($("<span class='pubcheck-places'/>").text(T("editor.publish_check.where", { n: item.count, places: placesText(item) })))
                    .appendTo($list);
            });
            if (f.more > 0) {
                $("<li class='pubcheck-more'/>").text(T("editor.publish_check.more_words", { n: f.more })).appendTo($list);
            }
            if (f.label) {
                $g.append($("<label class='labpanel-check pubcheck-add'/>")
                    .append($("<input type='checkbox' class='pubcheck-label'>").val(f.label))
                    .append($("<span/>").text(T("editor.publish_check.add_label", { label: f.label_name }))));
            }
            $out.append($g);
        });
        $out.append(
            $("<div class='pubcheck-actions'/>")
                .append($("<button type='button' class='labpanel-btn labpanel-btn--primary' id='as_check_back'/>").text(T("editor.publish_check.back")))
                .append($("<button type='button' class='labpanel-btn' id='as_check_publish'/>").text(T("editor.publish_check.publish")))
        );
        return $out;
    }

    function isOpen() {
        return !!current;
    }

    function hide() {
        current = null;
        $("#as_check").prop("hidden", true).empty();
        $("#advsettingsform, #advsettings_panel > .labpanel-foot").prop("hidden", false);
    }

    /** opts: { onBack(), onPublish(labels) }: labels are the ones the author chose to add */
    function open(check, opts) {
        current = opts || {};
        $("#advsettingsform, #advsettings_panel > .labpanel-foot").prop("hidden", true);
        $("#as_check").empty().append(build(check)).prop("hidden", false).scrollTop(0);
        $("#as_check_back").on("click", back);
        $("#as_check_publish").on("click", function () {
            var done = current;
            var labels = $("#as_check .pubcheck-label:checked").map(function () { return this.value; }).get();
            hide();
            if (done && done.onPublish) {
                done.onPublish(labels);
            }
        });
        $("#as_check_title").trigger("focus");
    }

    function back() {
        var done = current;
        hide();
        if (done && done.onBack) {
            done.onBack();
        }
    }

    root.ChoosologyPublishCheck = {
        open: open,
        back: back,
        isOpen: isOpen,
        placesText: placesText
    };
})(window);
