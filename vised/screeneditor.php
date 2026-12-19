<?php
require_once("../connect.php");
require_once("../auxfuncs.php");
require_once dirname(__DIR__) . "/lib/try-draft.php";
$choosologyTryEditor = isset($_GET['try']) && (string) $_GET['try'] === '1';
if ($choosologyTryEditor) {
	if (choosology_try_visitor_is_logged_in()) {
		echo "<p class='home-copy-card'>Try it yourself is only for visitors who are not signed in.</p>";
		exit;
	}
	$sid = (string) ($_GET['screenid'] ?? '');
	$draft = choosology_try_draft_get(true);
	if (!isset($draft['screens'][$sid])) {
		echo "<div class='error'>Screen could not be found!</div>";
		exit;
	}
	$screen = $draft['screens'][$sid];
	$advid = 'try';
	$adv = array('advbg' => (string) ($draft['adv']['bg'] ?? '#FFFFFF'), 'advfont' => '', 'advtextstyle' => '');
	$allscreens = array();
	foreach ($draft['screens'] as $v) {
		if ((string) ($v['deleted'] ?? '0') === '1') {
			continue;
		}
		$allscreens[$v['id']] = array('screenid' => $v['id'], 'screenname' => $v['name']);
	}
} else {
$sid = (int) ($_GET['screenid'] ?? 0);
$res = runquery_assoc("Select * from advscreens where id = '$sid'");
$screen = is_array($res) && isset($res[0]) ? $res[0] : null;
/* Only the experiment's author (or an admin) may open its screens in the editor. */
$editorOwner = $screen ? runquery_assoc("SELECT user FROM advs WHERE id = '" . (int) $screen['advused'] . "' LIMIT 1") : null;
$editorIsAdmin = !empty($_SESSION['usertype']) && (int) $_SESSION['usertype'] >= 1;
if (!$screen || !is_array($editorOwner) || !isset($editorOwner[0])
	|| (!$editorIsAdmin && (empty($_SESSION['user']) || (string) $editorOwner[0]['user'] !== (string) $_SESSION['user']))) {
	echo "<div class='error'>Screen could not be found!</div>";
	exit;
}
$advid = (int) $screen['advused'];
$advres = runquery_assoc("Select advs.bg as advbg, advs.font as advfont, advs.textstyle as advtextstyle, advscreens.id as screenid, advscreens.name as screenname from advs join advscreens on advscreens.advused=advs.id where advs.id = '$advid'");
$allscreens = array();
foreach ($advres as $v)
{
    $allscreens[$v['screenid']] = $v;
}
$adv = $advres[0];
}
// Match ajax/screenajax.php: DB may store entity-encoded HTML (once or twice from legacy saves).
$editor_body_html = choosology_screen_body_html($screen['text'] ?? '');
$editor_screen_name = choosology_plain_text_html($screen['name'] ?? '');
//echoPre($advres);
echo "<style>
#editscreenwindow
{
    background-color: ".preg_replace('/\s+/', ' ', (string)($adv['advbg'] ?? '')).";
}
#editscreenwindow.editscreenopen
{
    overflow: hidden;
    box-sizing: border-box;
}
.screeneditor-maintext
{
    width: 90%;
    max-width: 100%;
    display: inline-block;
    margin-left: 50px;
    margin-right: auto;
    cursor: text;
    border-radius: 4px;
    border: 1px solid transparent;
    vertical-align: top;
    box-sizing: border-box;
}
.screeneditor-maintext .tox-tinymce
{
    box-sizing: border-box;
    max-width: 100%;
}
.screeneditor-name
{
    width:30%;
    display: inline-block;
    margin: 50px 0 10px 5px;
    padding: 2px;
    cursor: text;
    border-radius: 4px;
    border: 1px solid #aaaaaa;
}

.screeneditor-name:focus
{
    background-color: #eeeeff;
    border-color: #666666;
    
}
.screeneditor-label
{
    display:inline-block;
    clear:left;
    margin-left: 50px;
    width:140px;
    font-weight: bold;
    text-align: right;
    overflow: visible;
    white-space: nowrap;
}
.choicecontainer
{
    width:22%;
    display: inline-block;
}
.choicetext
{
    margin: 10px 0 10px 5px;
    padding: 5px;
    cursor: text;
    border-radius: 4px;
    border: 1px solid #aaaaaa;   
    text-align: center;
}
.choiceinfo
{
font-size:small;
    text-align:center;
}
.choicetext:focus
{
    background-color: #eeeeff;
    border-color: #666666;
    
}

.screeneditor-savebar
{
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    clear: left;
}
.screeneditor-savetime
{
    font-size: 11px;
    color: #6b7280;
}
.screeneditor-savestatus
{
    font-size: 12px;
    color: #4b5563;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.screeneditor-savestatus:empty
{
    display: none;
}
.screeneditor-savestatus.is-saving::before
{
    content: '';
    width: 12px;
    height: 12px;
    border: 2px solid rgba(75, 85, 99, 0.25);
    border-top-color: #4b5563;
    border-radius: 50%;
    animation: screeneditor-spin 0.8s linear infinite;
}
.screeneditor-savestatus.is-dirty
{
    color: #6b7280;
    font-style: italic;
}
.screeneditor-savestatus.is-saved
{
    color: #3f6b3f;
}
.screeneditor-savestatus.is-error
{
    color: #b42318;
}
@keyframes screeneditor-spin
{
    to { transform: rotate(360deg); }
}
@media (prefers-reduced-motion: reduce)
{
    .screeneditor-savestatus.is-saving::before { animation-duration: 2.4s; }
}
.choosology-imglib-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 100050;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 12px;
    box-sizing: border-box;
}
.choosology-imglib-panel {
    background: #fff;
    color: #222;
    border-radius: 8px;
    max-width: 920px;
    width: 100%;
    max-height: 85vh;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 8px 32px rgba(0,0,0,0.35);
}
.choosology-imglib-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 14px;
    border-bottom: 1px solid #ccc;
    font-weight: bold;
}
.choosology-imglib-close {
    cursor: pointer;
    font-size: 22px;
    line-height: 1;
    padding: 4px 8px;
}
.choosology-imglib-close:hover { color: #c00; }
.choosology-imglib-grid {
    padding: 12px;
    overflow-y: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-content: flex-start;
}
.choosology-imglib-tile {
    width: 100px;
    cursor: pointer;
    text-align: center;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 4px;
    background: #fafafa;
}
.choosology-imglib-tile:hover {
    border-color: #4488cc;
    background: #eef6ff;
}
.choosology-imglib-tile img {
    max-width: 92px;
    max-height: 92px;
    display: block;
    margin: 0 auto 4px;
    object-fit: contain;
}
.choosology-imglib-caption {
    font-size: 11px;
    line-height: 1.2;
    word-break: break-word;
    max-height: 2.4em;
    overflow: hidden;
}
.choosology-imglib-msg {
    padding: 20px;
    color: #555;
}

</style>";
/*

   .choicetext {
        white-space: nowrap;
        width:200px;
        overflow: hidden;
    } 
    .choicetext br {
        display:none;

    }
    .choicetext * {
        display:inline;
        white-space:nowrap;
    }

*/
echo "
<div class='ajaxloader' id='screenal'></div>
<div class='closewindow' title='Close Screen Editor'>X</div>
<div id='editorcontents' style='display:none'>
<div class='screeneditor-label'>Label:</div>
<div class='screeneditor-name' id='screenlabel' contentEditable='true'>
";

echo $editor_screen_name;
echo "</div>
<br/>
<div class='screeneditor-label'>Page Contents:</div>
<div class='screeneditor-maintext'>
<textarea id='bodytext'>";
/* Escaped for the textarea; TinyMCE reads it back as HTML. */
echo htmlspecialchars($editor_body_html, ENT_QUOTES, 'UTF-8')."
</textarea>

<div class='screeneditor-label'>Connected Screens:</div><br/>";

$connectionCount = 0;
for($c = 1; $c <= 8; $c++)
{
    if($screen["choice$c"] != "")
    {
        $connectionCount++;
        $choice = explode("|Q-D-|", $screen["choice$c"]);
        $choice_label = choosology_choice_label_html($choice[0] ?? '');
        $targetId = isset($choice[1]) ? (string) $choice[1] : '';
        $targetMeta = ($targetId !== '' && isset($allscreens[$targetId])) ? $allscreens[$targetId] : null;
        if ($targetMeta) {
            $destLabel = strip_tags((string) ($targetMeta['screenname'] ?? ''));
        } else {
            $destLabel = $targetId !== '' ? ('(missing screen #' . $targetId . ')') : '(not connected)';
        }
        echo "<div class='choicecontainer'> 
            <div class='choicetext' id='choice$c'>".$choice_label."</div>
            <div class='choiceinfo'>Leads to \"".htmlspecialchars($destLabel, ENT_QUOTES, 'UTF-8')."\"</div>
        <input type='hidden' id = 'choice".$c."id' value='".htmlspecialchars($targetId, ENT_QUOTES, 'UTF-8')."'>
        </div>
        
        ";
    }
}
if ($connectionCount === 0) {
    echo "<p class='screeneditor-noconnections'>No connections yet. Create additional screens and connect from the Visual Editor.</p>";
}

$savedLabel = choosology_last_saved_label($screen['edited'] ?? '');
echo "<br/><div class='screeneditor-savebar'><div class='fakebutton fgreen' id = 'savescreen' >" . ($choosologyTryEditor ? "Update draft" : "Save") . "</div>
<span id='savestatus' class='screeneditor-savestatus' role='status' aria-live='polite'></span>
<span id='savetime' class='screeneditor-savetime'>" . htmlspecialchars($savedLabel, ENT_QUOTES, 'UTF-8') . "</span></div>


<input type='hidden' id='screenid' value='$sid' />
<input type='hidden' id='advid' value='$advid' />
";

// choices
// all in one? assign choices externally?
// or just another eight possibilities (or however many connections there are)
//(probably sitll eight but grey out the ones that don't show up yet)
// still rather have a little paragraph where words can be selected as the links
?>

</div>
</div>


<script>
(function () {
function alertready()
{
 $("#editorcontents").css("display", "block");  
 $("#screenal").hide();
}

function updateSaveTime()
{
    var nicedate = nicedatetime(new Date());
    $("#savetime").text("Last Saved: "+nicedate);
}

function choosologyUrlSafe(path) {
    if (typeof choosologyUrl === "function") {
        return choosologyUrl(path);
    }
    path = String(path || "").replace(/^\//, "");
    return path ? ("/" + path) : "/";
}

function choosologyOpenImageLibrary(callback) {
    var advid = $("#advid").val();
    if (!advid) {
        if (typeof showAlert === "function") {
            showAlert("Missing experiment id for image list.", "error");
        }
        return;
    }
    var $ov = $("<div class=\"choosology-imglib-overlay\" role=\"dialog\" aria-modal=\"true\">" +
        "<div class=\"choosology-imglib-panel\">" +
        "<div class=\"choosology-imglib-head\"><span>Your Choosology images</span>" +
        "<span class=\"choosology-imglib-close\" title=\"Close\">&times;</span></div>" +
        "<div class=\"choosology-imglib-body choosology-imglib-msg\">Loading…</div></div></div>");
    $("body").append($ov);

    function close() {
        $ov.remove();
        $(document).off("keydown.choosology-imglib");
    }
    $ov.on("click", function (e) {
        if (e.target === $ov[0]) {
            close();
        }
    });
    $ov.find(".choosology-imglib-close").on("click", close);
    $(document).on("keydown.choosology-imglib", function (e) {
        if (e.keyCode === 27) {
            close();
        }
    });

    var $body = $ov.find(".choosology-imglib-body");
    $.getJSON(choosologyUrlSafe("ajax/listuserpics.php"), { advid: advid })
        .done(function (data) {
            if (!data || !data.ok) {
                $body.removeClass("choosology-imglib-grid").addClass("choosology-imglib-msg").text(
                    (data && data.error) ? data.error : "Could not load images."
                );
                return;
            }
            var items = data.items || [];
            $body.removeClass("choosology-imglib-msg").addClass("choosology-imglib-grid").empty();
            if (!items.length) {
                $body.append($("<p/>").css({ width: "100%", textAlign: "center", color: "#666", margin: "12px 0" })
                    .text("No uploaded images yet. Add pictures elsewhere on the site, then reopen this picker."));
                return;
            }
            items.forEach(function (it) {
                var url = it.imageUrl || "";
                var title = it.title || ("Image #" + it.id);
                var thumb = it.thumbUrl || url;
                var $t = $("<div class=\"choosology-imglib-tile\"/>");
                $t.append($("<img/>").attr({ src: thumb, alt: title }));
                $t.append($("<div class=\"choosology-imglib-caption\"/>").text(title));
                $t.on("click", function () {
                    if (typeof callback === "function") {
                        callback(url, { alt: title });
                    }
                    close();
                });
                $body.append($t);
            });
        })
        .fail(function () {
            $body.removeClass("choosology-imglib-grid").addClass("choosology-imglib-msg")
                .text("Network error loading your images.");
            if (typeof showAlert === "function") {
                showAlert("Could not load image library.", "error");
            }
        });
}

if (typeof tinymce === "undefined") {
    alertready();
    return;
}

<?php
$advFontRow = array(
	'font' => (string) ($adv['advfont'] ?? ''),
	'textstyle' => (string) ($adv['advtextstyle'] ?? ''),
);
$editorFontStack = choosology_font_stack_for_key(choosology_adv_default_font_key($advFontRow));
?>

var advBg = <?php echo json_encode(preg_replace('/\s+/', ' ', (string)($adv['advbg'] ?? '')), JSON_UNESCAPED_UNICODE); ?>;
var editorDefaultFont = <?php echo json_encode($editorFontStack, JSON_UNESCAPED_UNICODE); ?>;
var editorFontFormats = <?php echo json_encode(choosology_font_tinymce_formats(), JSON_UNESCAPED_UNICODE); ?>;
/* The editor keeps what the server keeps (lib/html-sanitizer.php), source-code view included. */
var editorBodyRules = <?php echo json_encode(choosology_html_editor_config('block'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
var editorChoiceRules = <?php echo json_encode(choosology_html_editor_config('inline'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
var editorContentCss = (typeof choosologyUrlSafe === "function")
    ? choosologyUrlSafe("style/editor-fonts.css")
    : "style/editor-fonts.css";
var contentStyle = (advBg ? ("body { background-color: " + advBg + "; }") : "")
    + " body { margin: 8px; font-family: " + editorDefaultFont + "; font-size: 16px; line-height: 1.45; }";

var baseInit = {
    license_key: "gpl",
    promotion: false,
    branding: false,
    content_style: contentStyle,
    font_css: editorContentCss,
    font_family_formats: editorFontFormats,
    font_size_formats: "12px 14px 16px 18px 20px 24px 28px 32px 36px 48px",
    base_url: (typeof window.__choosologyTinyMceBaseUrl === "string" && window.__choosologyTinyMceBaseUrl)
        ? window.__choosologyTinyMceBaseUrl
        : (window.CHOOSOLOGY_TINYMCE_BASE || "/scripts/vendor/tinymce-7.6.1"),
    suffix: ".min"
};

var bodyPromise = tinymce.init(Object.assign({}, baseInit, editorBodyRules, {
    selector: "#bodytext",
    height: 360,
    max_height: 520,
    resize: false,
    plugins: "lists link image table code wordcount",
    toolbar: "undo redo | blocks fontfamily fontsize | bold italic underline forecolor backcolor | alignleft aligncenter alignright | bullist numlist | outdent indent | link image table | removeformat code",
    menubar: "edit view insert tools table help",
    file_picker_callback: function (cb, value, meta) {
        if (meta.filetype === "image") {
            choosologyOpenImageLibrary(cb);
        }
    }
}));

var choicePromise = tinymce.init(Object.assign({}, baseInit, editorChoiceRules, {
    selector: ".choicetext",
    inline: true,
    plugins: "lists link wordcount",
    toolbar: "fontfamily | bold italic underline forecolor backcolor | removeformat",
    menubar: false,
    setup: function (editor) {
        editor.on("keydown", function (e) {
            if (e.keyCode === 13) {
                e.preventDefault();
            }
        });
    }
}));

Promise.all([bodyPromise, choicePromise]).then(function () {
    alertready();
    if (typeof visedFitScreenEditor === "function") visedFitScreenEditor();
}).catch(function (err) {
    if (window.console) console.error(err);
    alertready();
});

$(document).ready(function(){
    var tryEditor = <?php echo $choosologyTryEditor ? 'true' : 'false'; ?>;
    var isMac = /Mac|iPhone|iPad/.test(navigator.platform || "");
    $("#savescreen").attr("title", "Save (" + (isMac ? "⌘" : "Ctrl") + "+S). Changes also save on their own a few seconds after you stop typing.");

    var screenId = String($("#screenid").val());
    var choiceTargets = {};
    $(".choicetext").each(function () {
        var cid = $(this).attr("id");
        choiceTargets[cid] = $("#" + cid + "id").val();
    });

    /* The editor is still on the page (not closed, not replaced by another page or screen). */
    function alive() {
        return $("#editorcontents").length > 0 && String($("#screenid").val()) === screenId;
    }

    /* Current screen state: label, body, and each choice label. */
    function readState() {
        var ed = tinymce.get("bodytext");
        var state = {
            label: $("#screenlabel").text(),
            content: ed ? ed.getContent() : $("#bodytext").val(),
            choices: {}
        };
        $(".choicetext").each(function () {
            var cid = $(this).attr("id");
            var choiceEd = tinymce.get(cid);
            state.choices[cid] = choiceEd ? choiceEd.getContent() : $(this).html();
        });
        return state;
    }

    var lastSaved = null;
    var latest = null;
    var autosave = null;

    var savingSince = 0;
    var statusTimer = null;
    function setStatus(kind, text) {
        var $s = $("#savestatus");
        window.clearTimeout(statusTimer);
        /* A fast save would only flash the spinner: keep it up briefly, then say "Saved". */
        if (kind === "saved" && savingSince) {
            var wait = Math.max(0, 450 - (Date.now() - savingSince));
            savingSince = 0;
            statusTimer = window.setTimeout(function () {
                setStatus("saved", text);
            }, wait);
            return;
        }
        savingSince = kind === "saving" ? (savingSince || Date.now()) : 0;
        $s.removeClass("is-saving is-dirty is-error is-saved").text(text || "");
        if (kind) $s.addClass("is-" + kind);
        if (kind === "saved") {
            statusTimer = window.setTimeout(function () {
                $s.removeClass("is-saved").text("");
            }, 2000);
        }
    }

    function emptyChoice(state) {
        for (var cid in state.choices) {
            if (Object.prototype.hasOwnProperty.call(state.choices, cid) && !$("<div>").html(state.choices[cid]).text().trim()) {
                return true;
            }
        }
        return false;
    }

    function graphNeedsReload(state) {
        if (state.label !== lastSaved.label) return true;
        for (var cid in state.choices) {
            if (state.choices[cid] !== lastSaved.choices[cid]) return true;
        }
        return false;
    }

    function postData(state) {
        var data = { sid: screenId, content: state.content, screenlabel: state.label };
        for (var cid in choiceTargets) {
            if (Object.prototype.hasOwnProperty.call(choiceTargets, cid)) {
                data[cid] = state.choices[cid];
                data[cid + "id"] = choiceTargets[cid];
            }
        }
        return data;
    }

    function tryPayload(state) {
        return JSON.stringify({ op: "savetext", id: screenId, name: state.label, text: state.content, choices: state.choices });
    }

    function saved(state, done) {
        var reload = graphNeedsReload(state);
        lastSaved = state;
        updateSaveTime();
        if (typeof window.visedScreenTextSaved === "function") {
            window.visedScreenTextSaved(screenId, state.content);
        }
        done(true);
        if (reload && typeof loadAdv === "function" && $("#visedcontainer").length) {
            loadAdv(tryEditor ? "try" : "<?php echo htmlspecialchars((string) $advid, ENT_QUOTES, 'UTF-8'); ?>");
        }
    }

    function saveState(raw, reason, done) {
        var state = JSON.parse(raw);
        if (emptyChoice(state)) {
            var msg = "Choice labels cannot be empty!";
            if (reason === "manual" && typeof showAlert === "function") showAlert(msg, "error");
            done(false, false);
            setStatus("error", "Not saved: a choice label is empty");
            return;
        }
        $("#savescreen").removeClass("fgreen");
        setStatus("saving", "Saving\u2026");
        var req;
        if (tryEditor) {
            req = $.ajax({
                type: "POST",
                url: choosologyUrlSafe("ajax/trydraft.php"),
                contentType: "application/json; charset=UTF-8",
                dataType: "json",
                data: tryPayload(state)
            });
        } else {
            req = $.ajax({ type: "POST", url: choosologyUrlSafe("vised/saveadvscreen.php"), data: postData(state) });
        }
        req.done(function (response) {
            $("#savescreen").addClass("fgreen");
            var failed = tryEditor
                ? !(response && response.ok)
                : /^\s*Error/.test(String(response || ""));
            if (failed) {
                done(false, false);
                setStatus("error", "Not saved");
                if (reason === "manual" && typeof showAlert === "function") {
                    showAlert(tryEditor ? "Could not update the draft." : String(response).replace(/^\s*Error:\s*/, ""), "error");
                }
                return;
            }
            saved(state, done);
        }).fail(function () {
            $("#savescreen").addClass("fgreen");
            done(false, true);
            setStatus("error", "Not saved (connection problem); will retry");
            if (reason === "manual" && typeof showAlert === "function") showAlert("Could not save this screen.", "error");
        });
    }

    function start() {
        if (autosave || !alive()) return;
        latest = readState();
        lastSaved = latest;
        autosave = ChoosologyAutosave.create({
            snapshot: function () {
                if (alive()) latest = readState();
                return JSON.stringify(latest);
            },
            save: saveState,
            idleMs: 3000,
            maxWaitMs: 30000,
            onState: function (state) {
                if (state === "saving") setStatus("saving", "Saving\u2026");
                else if (state === "dirty") setStatus("dirty", "Unsaved changes");
                else if (state === "saved") setStatus($("#savestatus").hasClass("is-saving") ? "saved" : "", $("#savestatus").hasClass("is-saving") ? "Saved" : "");
                /* "error": saveState already set the message. */
            }
        });
        window.choosologyScreenAutosave = autosave;
        wireEditor(tinymce.get("bodytext"));
        $(".choicetext").each(function () { wireEditor(tinymce.get($(this).attr("id"))); });
        $("#screenlabel").on("input", function () { autosave.changed(); });
    }

    function isSaveKey(e) {
        return (e.ctrlKey || e.metaKey) && !e.altKey && (e.key === "s" || e.key === "S");
    }

    function wireEditor(ed) {
        if (!ed || ed.__choosologyAutosave) return;
        ed.__choosologyAutosave = true;
        ed.on("input change undo redo keyup SetContent ExecCommand", function () {
            if (autosave) autosave.changed();
        });
        /* The body editor is an iframe: its keys never reach the page's handler. */
        ed.on("keydown", function (e) {
            if (isSaveKey(e) && ed.id === "bodytext") {
                e.preventDefault();
                if (autosave) autosave.flush();
            }
        });
    }

    /* Start once TinyMCE has loaded the text, so its formatting isn't mistaken for an edit. */
    Promise.all([bodyPromise, choicePromise]).then(start, start);

    function teardown() {
        if (autosave) autosave.stop();
        $(document).off("keydown.screeneditor");
        $(window).off("beforeunload.screeneditor hashchange.screeneditor");
        if (window.choosologyScreenAutosave === autosave) window.choosologyScreenAutosave = null;
    }

    $(document).off("keydown.screeneditor").on("keydown.screeneditor", function (e) {
        if (!isSaveKey(e) || !alive()) return;
        e.preventDefault();
        if (autosave) autosave.flush();
    });

    /* Leaving the page with unsaved text: send it without waiting. */
    $(window).off("beforeunload.screeneditor").on("beforeunload.screeneditor", function () {
        if (!autosave || !autosave.isDirty() || !navigator.sendBeacon || !latest || emptyChoice(latest)) return;
        if (tryEditor) {
            navigator.sendBeacon(choosologyUrlSafe("ajax/trydraft.php"), new Blob([tryPayload(latest)], { type: "application/json" }));
        } else {
            navigator.sendBeacon(choosologyUrlSafe("vised/saveadvscreen.php"), new URLSearchParams(postData(latest)));
        }
    });

    /* Moving to another page of the site: save what was typed, then stop. */
    $(window).off("hashchange.screeneditor").on("hashchange.screeneditor", function () {
        if (!autosave) {
            teardown();
            return;
        }
        var a = autosave;
        a.flushIfDirty(function () { a.stop(); });
        $(document).off("keydown.screeneditor");
        $(window).off("beforeunload.screeneditor hashchange.screeneditor");
    });

    $(".closewindow").on("click", function(){
        var sid = "<?php echo htmlspecialchars((string) $sid, ENT_QUOTES, 'UTF-8'); ?>";
        if (!autosave) {
            teardown();
            closeScreenEditor(sid);
            return;
        }
        setStatus("saving", "Saving\u2026");
        autosave.flushIfDirty(function (ok) {
            if (!ok && !window.confirm("This screen has changes that could not be saved. Close it anyway and lose them?")) {
                return;
            }
            teardown();
            closeScreenEditor(sid);
        });
    });

    $("#savescreen").on("click", function(){
        if (autosave) autosave.flush();
    });
});
})();
</script>
