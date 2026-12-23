
var sammy_app;
var activemenu;
var pendingMystuffTab = null;
/* True while My Office is sliding in; its show-complete handler owns the first room load. */
var mystuffOpening = false;
/** Bumps on each menu navigation so stale hide/show/load callbacks are ignored. */
var menuNavGen = 0;
var configmenu = {
  duration: 600,
  home: {
      show: "#homewindow",
      id: 'home',
      name: window.i18n.t('common.nav.home'),
      load: "home.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind",
      transfer: 1,
      percent: 50
  },
  about: {
      show: "#aboutwindow",
      id: 'about',
      name: window.i18n.t('common.route.about'),
      load: "about.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind",
      transfer: 1,
      percent: 50
  },
  terms: {
      show: "#termswindow",
      id: 'terms',
      name: window.i18n.t('common.route.terms'),
      load: "terms.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind",
      transfer: 1,
      percent: 50
  },
  privacy: {
      show: "#privacywindow",
      id: 'privacy',
      name: window.i18n.t('common.route.privacy'),
      load: "privacy.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind",
      transfer: 1,
      percent: 50
  },
  author: {
      show: "#authorwindow",
      id: 'author',
      name: window.i18n.t('common.route.author'),
      load: "author.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind",
      transfer: 1,
      percent: 50
  },
  tryedit: {
      show: "#editadvwindow",
      needs: "editor",
      /* Back uses this id as the hash. The Sammy route is #/try, not #/tryedit. */
      id: 'try',
      name: window.i18n.t('common.route.try'),
      load: "vised.php",
      bgtop: 0,
      bgleft: -125,
      bgcolor: "#D2DCD3",
      bgcol: 1,
      effect: "slide",
      direction: "down"
  },
  tryplay: {
      show: "#viewwindow",
      id: 'tryplay',
      name: window.i18n.t('common.route.try_preview'),
      load: "view.php",
      bgtop: 0,
      bgleft: -125,
      bgcolor: "#D2DCD3",
      bgcol: 1,
      effect: "slide",
      direction: "down",
      darken: 1,
      hidefoot: 1,
      showback: 1
  },
  news: {
      show: "#newswindow",
      id: 'news',
      name: window.i18n.t('common.nav.news'),
      load: "news.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#dce8dc",
      direction: "up",
      effect: "blind",
      transfer: 1,
      bgcol: 1
  },
  browse : {
      show: "#browsewindow",
      id: 'browse',
      name: window.i18n.t('common.route.experiments'),
      load: "browse.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d8e0eb",
      direction: "up",
      effect: "blind",
      bgcol: 2
  },
  mystuff : {
      show: "#tabswindow",
      id: 'mystuff',
      name: window.i18n.t('common.nav.office_plain'),
      load: false,
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#D2DCD3",
      direction: "right",
      effect: "slide",
      bgcol: 1
  },
  admin : {
      show: "#adminwindow",
      needs: "admin",
      id: 'admin',
      name: window.i18n.t('common.nav.admin'),
      load: "mystuff/restricted.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#e8d8d8",
      direction: "up",
      effect: "blind",
      transfer: 1,
      bgcol: 2
  },
  viewadv : {
      show: "#viewwindow",
      id: 'viewadv',
      name: window.i18n.t('common.route.view'),
      load: "view.php",
      bgtop: 0,
      bgleft: -125,
      bgcolor: "#D2DCD3",
      bgcol: 1,
      effect: "slide",
      direction: "down",
      darken: 1,
      hidefoot: 1,
      showback: 1
  },
  editadv : {
      show: "#editadvwindow",
      needs: "editor",
      id: 'editadv',
      name: window.i18n.t('common.route.edit'),
      load: "vised.php",
      bgtop: 0,
      bgleft: -125,
      bgcolor: "#D2DCD3",
      bgcol: 1,
      effect: "slide",
      direction: "down",
      darken: 1,
      hidefoot: 1,
      showback: 1
    }

};

    // tabs setup
        


/* Lay background picture n (its place in #fakebackground) over the one showing, once it has arrived. */
function showBackground(n)
{
    var next = $("#fakebackground img").eq(n);
    if (!next.length) return;
    $("#fakebackground").data("wanted", n);
    if (!next.attr("src")) next.attr("src", next.attr("data-src"));
    if (!next[0].complete) {
        next.off("load.background").one("load.background", function () {
            if ($("#fakebackground").data("wanted") === n) showBackground(n);
        });
        return;
    }
    if (next.hasClass("is-shown")) return;
    $("#fakebackground img").removeClass("is-under").filter(".is-shown").removeClass("is-shown").addClass("is-under");
    next.removeClass("is-under");
    next[0].offsetWidth; /* starts the fade from clear */
    next.addClass("is-shown");
}

/*
 * Fetch the scripts and styles of a part of the site (window.CHOOSOLOGY_PARTS, index.php) the first
 * time a window needs them. Returns a promise. Scripts run in the order listed.
 */
var partsLoading = {};
function needPart(name)
{
    var files = (window.CHOOSOLOGY_PARTS || {})[name];
    if (!files) return $.Deferred().resolve().promise();
    if (partsLoading[name]) return partsLoading[name];
    var waits = files.map(function (file) {
        var wait = $.Deferred();
        var style = /\.css(\?|$)/.test(file);
        var el = document.createElement(style ? "link" : "script");
        el.onload = function () { wait.resolve(); };
        el.onerror = function () { wait.reject(); };
        if (style) {
            el.rel = "stylesheet";
            el.href = choosologyUrl(file);
        } else {
            el.async = false;
            el.src = choosologyUrl(file);
        }
        document.head.appendChild(el);
        return wait;
    });
    partsLoading[name] = $.when.apply($, waits).fail(function () { delete partsLoading[name]; }).promise();
    return partsLoading[name];
}

function initNewsComments($root) {
    $root = $root || $(document);
    $root.find(".CAcomments[data-ca-board]").each(function(){
        var board = $(this).attr("data-ca-board");
        var screen = $(this).attr("data-screen") || 0;
        if (board && typeof loadComments === "function") {
            loadComments(board, 1, screen);
        }
    });
}

$(function() {
            if ($("#tabswindow").length) {
            $( "#tabswindow" ).tabs({
                /* Start with no panel open: otherwise jQuery UI opens the first tab
                   (Experiments) on every signed-in page load, and that list flashes
                   before the My Office room replaces it. loadTab() opens the room. */
                collapsible: true,
                active: false,
                beforeLoad: function( event, ui ) {
                    ui.jqXHR.fail(function() {
                        ui.panel.html(
                                window.i18n.t("common.tab.load_failed") );
                    });
                },
                load: function( event, ui ) {
                    /* jQuery UI AJAX strips <script> from fragments — mount Office hub from shell JS. */
                    if (ui.panel && $(ui.panel).find(".ms-room-page").length && window.ChoosologyOffice) {
                        ChoosologyOffice.mount($(ui.panel).find(".ms-room-page")[0]);
                    }
                }
            });
            // jQuery UI needs real panel URLs here; routing hash is updated separately below.
            $("#tabswindow").tabs("option","event","mousedown");
            
            $("#mystuff-experiments").attr("href", 'mystuff/experiments.php');
            $("#mystuff-office").attr("href", 'mystuff/office.php');
            $("#mystuff-messages").attr("href", 'mystuff/messages.php');
            $("#mystuff-resources").attr("href", 'mystuff/resources.php');
            $("#mystuff-ledger").attr("href", 'mystuff/ledger.php');
            $("#mystuff-degrees").attr("href", 'mystuff/degrees.php');
            $("#mystuff-account").attr("href", 'mystuff/account.php');
            $(".tabsa").on("mousedown", function(e){
                var loc = $(this).attr("data-loc");
                window.location.hash = "#/mystuff/" + loc;
            });
            }
            function choosologyShowLoginReloadSpinner(label) {
                var pending = label || i18n.t("auth.signin.signing_in");
                var box = $("#topbox");
                box.stop(true, true);
                box.removeClass("is-signin-open").html(
                    "<div class='msg-login-row msg-login-row--compact' role='status' aria-live='polite'>"
                    + "<span class='loginbox-spinner loginbox-spinner--small' aria-hidden='true'></span>"
                    + "<span class='msg-login-as'>" + i18n.escapeHtml(pending) + "</span>"
                    + "</div>"
                );
                location.reload();
            }

            /* Visitor strip: "Sign in" folds the form down beneath the strip. */
            function choosologySignInPanel(open, focus) {
                var $panel = $("#loginbox-inner.loginbox-drop");
                if (!$panel.length) {
                    return false;
                }
                var isOpen = !$panel.prop("hidden");
                if (open === undefined) {
                    open = !isOpen;
                }
                $panel.prop("hidden", !open);
                $("#topbox").toggleClass("is-signin-open", !!open);
                $("#visitor_signin").attr("aria-expanded", open ? "true" : "false");
                if (open && focus !== false) {
                    var $user = $("#loginuser");
                    ($user.val() ? $("#loginpass") : $user).trigger("focus");
                }
                return true;
            }
            window.choosologyOpenSignIn = function () {
                return choosologySignInPanel(true);
            };
            $(document).on("click", "#visitor_signin", function (e) {
                e.preventDefault();
                choosologySignInPanel();
            });
            $(document).on("keydown", "#loginbox-inner.loginbox-drop", function (e) {
                if (e.key === "Escape") {
                    choosologySignInPanel(false);
                    $("#visitor_signin").trigger("focus");
                }
            });
            $(document).on("mousedown", function (e) {
                var $panel = $("#loginbox-inner.loginbox-drop");
                if (!$panel.length || $panel.prop("hidden")) {
                    return;
                }
                if (!$(e.target).closest("#topbox").length) {
                    choosologySignInPanel(false, false);
                }
            });
            $(document).on("click", "a[href='#/signin']", function (e) {
                if (choosologySignInPanel(true)) {
                    e.preventDefault();
                }
            });

            function choosologyCloseForgotModal() {
                var $m = $("#forgotmodal");
                if (!$m.length) {
                    return;
                }
                $m.addClass("signup-modal--hidden").attr("aria-hidden", "true");
                $("body").removeClass("signup-modal-open");
                $("#forgot-status").removeClass("signup-status--error").text("");
            }

            function choosologyOpenForgotModal() {
                var $m = $("#forgotmodal");
                if (!$m.length) {
                    return;
                }
                $("#forgot-form")[0].reset();
                $("#forgot-status").removeClass("signup-status--error").text("");
                $m.removeClass("signup-modal--hidden").attr("aria-hidden", "false");
                $("body").addClass("signup-modal-open");
                $("#forgot-identity").trigger("focus");
            }

            function choosologyCloseSignupModal() {
                var $m = $("#signupmodal");
                if (!$m.length) {
                    return;
                }
                $m.addClass("signup-modal--hidden").attr("aria-hidden", "true");
                $("body").removeClass("signup-modal-open");
                $("#signup-status").removeClass("signup-status--error").text("");
            }

            function choosologyOpenSignupModal() {
                var $m = $("#signupmodal");
                if (!$m.length) {
                    return;
                }
                $("#signup-form")[0].reset();
                $("#signup-welcome").prop("checked", true);
                $("#signup-newsletter").prop("checked", false);
                $("#signup-keep-draft").prop("checked", true);
                $("#signup-keep-draft-row").prop("hidden", true);
                $("#signup-nonce").val("");
                $("#signup-human-label").text(i18n.t("auth.signup.human"));
                $("#signup-status").removeClass("signup-status--error").text(i18n.t("auth.signup.preparing"));
                $m.removeClass("signup-modal--hidden").attr("aria-hidden", "false");
                $("body").addClass("signup-modal-open");
                $.ajax({
                    type: "GET",
                    url: "ajax/signupchallenge.php",
                    dataType: "json",
                    cache: false
                }).done(function(res) {
                    if (!res || !res.ok) {
                        $("#signup-status").addClass("signup-status--error").text((res && res.error) ? res.error : i18n.t("auth.signup.open_failed"));
                        return;
                    }
                    $("#signup-nonce").val(res.nonce || "");
                    $("#signup-human-label").text(res.prompt || i18n.t("auth.signup.human"));
                    $("#signup-keep-draft-row").prop("hidden", !res.has_draft);
                    $("#signup-status").removeClass("signup-status--error").text("");
                    $("#signup-name").trigger("focus");
                }).fail(function() {
                    $("#signup-status").addClass("signup-status--error").text(i18n.t("auth.signup.open_failed"));
                });
            }

            $(document).on("click", "#opensignup", function(e) {
                e.preventDefault();
                choosologyOpenSignupModal();
            });
            $(document).on("click", "#openforgot", function(e) {
                e.preventDefault();
                choosologyOpenForgotModal();
            });
            $(document).on("click", "#signupmodal_close, #signup-cancel, #signupmodal .signup-modal-backdrop", function() {
                choosologyCloseSignupModal();
            });
            $(document).on("click", "#forgotmodal_close, #forgot-cancel, #forgotmodal .signup-modal-backdrop", function() {
                choosologyCloseForgotModal();
            });
            $(document).on("keydown", function(e) {
                if (e.key !== "Escape") {
                    return;
                }
                if ($("#signupmodal").length && !$("#signupmodal").hasClass("signup-modal--hidden")) {
                    choosologyCloseSignupModal();
                }
                if ($("#forgotmodal").length && !$("#forgotmodal").hasClass("signup-modal--hidden")) {
                    choosologyCloseForgotModal();
                }
            });
            $(document).on("submit", "#forgot-form", function(e) {
                e.preventDefault();
                var $submit = $("#forgot-submit");
                var $status = $("#forgot-status");
                var payload = {
                    identity: ($("#forgot-identity").val() || "").trim(),
                    lab_fax: $("#forgot-fax").val()
                };
                $submit.prop("disabled", true);
                $status.removeClass("signup-status--error").text(i18n.t("common.sending"));
                $.ajax({
                    type: "POST",
                    url: "ajax/passwordreset.php",
                    data: JSON.stringify(payload),
                    contentType: "application/json; charset=utf-8",
                    dataType: "json"
                }).done(function(res) {
                    if (!res || !res.ok) {
                        $status.addClass("signup-status--error").text((res && res.error) ? res.error : i18n.t("auth.reset.start_failed"));
                        return;
                    }
                    var msg = (res.message || i18n.t("auth.reset.generic_ok"));
                    if (res.debug_url) {
                        msg += " " + i18n.t("auth.reset.dev_link", { url: res.debug_url });
                    }
                    $status.removeClass("signup-status--error").text(msg);
                }).fail(function(xhr, status, err) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : (err || status || i18n.t("common.network_error"));
                    $status.addClass("signup-status--error").text(msg);
                }).always(function() {
                    $submit.prop("disabled", false);
                });
            });
            $(document).on("submit", "#signup-form", function(e) {
                e.preventDefault();
                var $submit = $("#signup-submit");
                var $status = $("#signup-status");
                var payload = {
                    age: ($("#signup-age").val() || "").trim(),
                    name: ($("#signup-name").val() || "").trim(),
                    email: ($("#signup-email").val() || "").trim(),
                    pass1: $("#signup-pass1").val(),
                    pass2: $("#signup-pass2").val(),
                    human_check: ($("#signup-human").val() || "").trim(),
                    nonce: $("#signup-nonce").val(),
                    lab_fax: $("#signup-fax").val(),
                    welcome_email: $("#signup-welcome").is(":checked") ? 1 : 0,
                    newsletter: $("#signup-newsletter").is(":checked") ? 1 : 0
                };
                if (!$("#signup-keep-draft-row").prop("hidden")) {
                    payload.keep_draft = $("#signup-keep-draft").is(":checked") ? 1 : 0;
                }
                $submit.prop("disabled", true);
                $status.removeClass("signup-status--error").text(i18n.t("auth.signup.filing"));
                $.ajax({
                    type: "POST",
                    url: "ajax/signup.php",
                    data: JSON.stringify(payload),
                    contentType: "application/json; charset=utf-8",
                    dataType: "json"
                }).done(function(res) {
                    if (!res || !res.ok) {
                        if (res && res.code === "under13") {
                            $("#signup-age, #signup-name, #signup-email, #signup-pass1, #signup-pass2").val("");
                        }
                        $status.addClass("signup-status--error").text((res && res.error) ? res.error : i18n.t("auth.signup.rejected"));
                        $.ajax({
                            type: "GET",
                            url: "ajax/signupchallenge.php",
                            dataType: "json",
                            cache: false
                        }).done(function(ch) {
                            if (ch && ch.ok) {
                                $("#signup-nonce").val(ch.nonce || "");
                                $("#signup-human-label").text(ch.prompt || i18n.t("auth.signup.human"));
                                $("#signup-human").val("");
                            }
                        });
                        return;
                    }
                    choosologyCloseSignupModal();
                    if (res.draft_id) {
                        /* Open the saved try-out draft in the editor after the reload. */
                        location.hash = "#/edit/" + parseInt(res.draft_id, 10);
                    }
                    choosologyShowLoginReloadSpinner();
                }).fail(function(xhr, status, err) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : (err || status || i18n.t("common.network_error"));
                    $status.addClass("signup-status--error").text(msg);
                }).always(function() {
                    $submit.prop("disabled", false);
                });
            });

            $(document).on("keypress", "#loginpass", function(e){
            		if (e.which == 13) {
            	    $('#loginsubmit').trigger("click");
            		return false;  
              }
            });
            $(document).on("click", "#loginsubmit", function(){
                var btn = this;
                btn.disabled = true;
                $.ajax({
                    type: "POST",
                    url: "ajax/authentajax.php",
                    data: {
                        loginsubmit: 1,
                        logname: $("#loginuser").val(),
                        logpass: $("#loginpass").val(),
                        rememberlogin: $("#rememberlogin").is(":checked")}
                }).done(function(response) {
            
                        response = String(response).trim();
                        /* "2" = wrong name or password, "3" = too many failed attempts (ajax/authentajax.php). */
                        if(response != 2 && response != 3)
                        {
                            choosologyShowLoginReloadSpinner();
                            if($('#commentsexist').length) reloadScreen($('#screenid').val()); // show interactive comments/rating if you're on a last screen
                        }
                        else
                        {
                            var topbox = $("#topbox");
                            var $shake = $("#loginbox-inner");
                            if (!$shake.length) {
                                $shake = topbox;
                            }
                            $shake.find(".wrongpass").remove();
                            $shake.append("<p class='wrongpass' role='alert'>" + i18n.th(response == 3
                                ? "auth.signin.error_throttled"
                                : "auth.signin.error_wrong") + "</p>");
                            /* Vertical bump only: horizontal jQuery UI shake on the
                               right-edge login chrome walks the box off-screen. */
                            $shake.stop(true, true).effect("shake", {
                                direction: "up",
                                distance: 6,
                                times: 2
                            }, 350, function () {
                                $shake.css({ left: "", top: "", position: "" });
                            });
                            $shake.find(".wrongpass").fadeOut(2000, "easeInExpo", function(){
                                this.remove();
                            });
                            $('#loginsubmit').prop('disabled', false);
                            $("#loginpass").val("").trigger("focus");
                        }
                    }).fail(function(xhr, status, err) {
                        var msg = (xhr.responseText && xhr.responseText.length < 500) ? xhr.responseText : (err || status || i18n.t("common.network_error"));
                        $("#topbox").append("<p class='login-ajax-error' role='alert'>" + i18n.th("auth.signin.error_request", { status: xhr.status, message: msg }) + "</p>");
                        $('#loginsubmit').prop('disabled', false);
                    });
            });
            $(document).on("click", "#logoutsubmit", function(e){
                if (e) {
                    e.preventDefault();
                }
                $.ajax({
                    type: "POST",
                    url: "ajax/authentajax.php",
                    data: {
                        logoutsubmit: 1
                    }
                }).done(function(response) {
            
                        if(response == 1)
                        {
                            var hash = window.location.hash || "";
                            if (hash.indexOf("mystuff") !== -1 || hash.indexOf("admin") !== -1) {
                                if (window.history && window.history.replaceState) {
                                    window.history.replaceState(null, "", "#/home");
                                } else {
                                    window.location.hash = "#/home";
                                }
                            }
                            choosologyShowLoginReloadSpinner(i18n.t("auth.signin.signing_out"));
                        }
                });
            });

            function choosologyReloadUpdatesFeed(page) {
                var $mount = $("#newswindow #news-updates-mount");
                if (!$mount.length) {
                    return;
                }
                if (!page) {
                    page = parseInt($mount.find(".updates-feed").attr("data-page"), 10) || 1;
                }
                $mount.css("opacity", 0.55);
                $mount.load("news.php?fragment=updates&updates_page=" + page, function(responseText, status) {
                    $mount.css("opacity", 1);
                    if (status === "error") {
                        $mount.html("<p class='news-empty'>" + window.i18n.th("browse.news.load_updates_failed") + "</p>");
                    }
                });
            }

            /* News admin lives under the top-level Admin hub; carry the item the admin was reading. */
            $(document).on("click", ".news-admin-desk-link", function() {
                window.ChoosologyRestrictedFocus = {
                    view: "news",
                    kind: $(this).attr("data-desk-kind") || "news",
                    id: parseInt($(this).attr("data-desk-id"), 10) || 0
                };
            });

            $(document).on("click", "#newswindow .updates-pager-btn[data-updates-page]", function() {
                var page = parseInt($(this).attr("data-updates-page"), 10);
                if (!page || page < 1) {
                    return;
                }
                choosologyReloadUpdatesFeed(page);
            });

        });

function loadTab(loc, retryAfterShow)
{
    if (!$("#tabswindow").length) return;
    /* Classic hub: always load the My Office room panel; other locs open as hotspot overlays. */
    var hubLoc = loc || "office";
    var which = 1; /* mystuff/office.php */
    var tabs = $("#tabswindow");
    tabs.addClass("ms-room-hub-mode");

    if (hubLoc && hubLoc !== "office") {
        if (window.ChoosologyOffice && typeof ChoosologyOffice.setPendingHotspot === "function") {
            ChoosologyOffice.setPendingHotspot(hubLoc);
        } else {
            window.__choosologyOfficeHotspot = hubLoc;
        }
    } else {
        window.__choosologyOfficeHotspot = null;
        if (window.ChoosologyOffice && typeof ChoosologyOffice.setPendingHotspot === "function") {
            ChoosologyOffice.setPendingHotspot(null);
        }
    }

    try { tabs.tabs("refresh"); } catch (err) { /* ignore */ }
    var $officePanel = tabs.find(".ui-tabs-panel").eq(which);
    var officeLoaded = $officePanel.find(".ms-room-page").length > 0;
    if (!retryAfterShow && tabs.tabs("option", "active") === which && officeLoaded) {
        if (window.ChoosologyOffice && typeof ChoosologyOffice.mount === "function") {
            ChoosologyOffice.mount($officePanel.find(".ms-room-page")[0]);
        }
        /* "office" closes any open panel, so #/mystuff returns to the bare room. */
        if (window.ChoosologyOffice && typeof ChoosologyOffice.openHotspot === "function") {
            ChoosologyOffice.openHotspot(hubLoc);
            window.__choosologyOfficeHotspot = null;
        }
        return;
    }
    choosologyOpenOfficePanel(tabs, which);

    /* Direct hash loads can select before the My Office window finishes showing; retry once after the show/refresh cycle. */
    if (!retryAfterShow) return;
    window.__choosologyLoadTabRetryToken = (window.__choosologyLoadTabRetryToken || 0) + 1;
    var retryToken = window.__choosologyLoadTabRetryToken;
    window.setTimeout(function () {
        if (retryToken !== window.__choosologyLoadTabRetryToken) return;
        if (!$("#tabswindow").length) return;
        /* A room that already loaded may have a hotspot open; reloading would close it. */
        if (tabs.find(".ui-tabs-panel").eq(which).find(".ms-room-page").length) return;
        try { tabs.tabs("refresh"); } catch (err3) { /* ignore */ }
        choosologyOpenOfficePanel(tabs, which);
    }, configmenu.duration + 450);
}

/* Open the room panel with exactly one request: selecting a tab already loads it,
   so only reload when it is the open tab already. */
function choosologyOpenOfficePanel(tabs, which)
{
    if (tabs.tabs("option", "active") === which) {
        try { tabs.tabs("load", which); } catch (err) { /* ignore */ }
    } else {
        tabs.tabs("option", "active", which);
    }
}

function showMenuOption(which, param)
{
    if (activemenu == which && !param) return false;
    var conf = configmenu[which];
    var gen = ++menuNavGen;

    if (activemenu === "viewadv" && which !== "viewadv" && typeof exitTheaterMode === "function") {
        exitTheaterMode();
    }

    /* News: same tab, different item — swap only the article mount (Browse-style partial update). */
    if (which === "news" && activemenu === "news" && param && $("#newswindow").is(":visible") && $("#newswindow #news-article-mount").length) {
        var loadUrl = conf.load + "?" + param + "&fragment=article";
        var $mount = $("#newswindow #news-article-mount");
        var m = typeof param === "string" && param.match(/(?:^|[&?])id=(\d*)/);
        var rid = m ? m[1] : "";
        $mount.stop(true, true).hide("blind", { direction: "up" }, 220, function () {
            if (gen !== menuNavGen) return;
            $mount.load(loadUrl, function (responseText, status) {
                if (gen !== menuNavGen) return;
                if (status === "error") {
                    $mount.html("<p class='news-empty'>" + window.i18n.th("browse.news.load_item_failed") + "</p>").show();
                    return;
                }
                $mount.show("blind", { direction: "down" }, 260);
                initNewsComments($mount);
                $("#newswindow .news-card").removeClass("news-card--active");
                if (rid !== "") {
                    $("#newswindow a.news-card[href='#/news/" + rid + "']").addClass("news-card--active");
                } else {
                    $("#newswindow a.news-card").first().addClass("news-card--active");
                }
            });
        });
        return false;
    }

    /* Asked for now, so it arrives while the window slides in. */
    var ready = needPart(conf.needs);
    var toshow = $(conf.show);
    var toeffect = conf.effect ? conf.effect : "slide";
    var hideconf = null;
    mystuffOpening = which === "mystuff";

    if(activemenu)
    {
        hideconf = configmenu[activemenu];
        var tohide = $(hideconf.show);
        var hideeffect = hideconf.effect ? hideconf.effect : "slide";
            tohide.hide({
                effect: hideeffect,
                direction: hideconf.direction,
                percent: hideconf.percent,
                duration: configmenu.duration,
                easing: "easeOutCirc",
                queue: 0,
                complete: function(){
                    if (gen !== menuNavGen) return;
                    if(hideconf.id != "mystuff") 
                    {
                        if (hideconf.show === "#editadvwindow" && typeof window.visedTeardown === "function") window.visedTeardown();
                        tohide.empty();                
                        tohide.html("<div class='ajaxloader'></div>");
                    }
                }
            });
    
    }

    $("#"+activemenu+"_nav").addClass("navdisabled").animate({ left: "-=22", easing:"easeInCirc", queue: 0}, 400);
    $("#"+which+"_nav").removeClass("navdisabled").animate({ left: "+=22", easing:"easeInCirc", queue: 0}, 400);
    activemenu = which;


    window.setTimeout(function(){
            if (gen !== menuNavGen) return;

            /* My Office: ask for the room as the window starts sliding in, so it
               arrives with the window instead of popping in after an empty slide. */
            if (which === "mystuff") {
                $("#tabswindow").addClass("ms-room-hub-mode");
                loadTab(pendingMystuffTab || "office", true);
                pendingMystuffTab = null;
            }

            toshow.show({
                effect: toeffect,
                percent: conf.percent,
                direction: conf.direction,
                duration: configmenu.duration,
                easing: "easeOutCirc",
                queue: 0,
                complete: function()
                {
                    if (gen !== menuNavGen) return;
                    if (conf.load) 
                        {
                            var url = conf.load;
                            if(param) url = url+"?"+param;
                            ready.done(function () {
                                if (gen !== menuNavGen) return;
                                toshow.load(url, function (response, status, xhr) {
                                    if (gen !== menuNavGen) return;
                                    if (status === "error") {
                                        toshow.html(loadErrorHtml(xhr));
                                        return;
                                    }
                                    if (which === "news") {
                                        initNewsComments(toshow);
                                    }
                                });
                            }).fail(function () {
                                if (gen === menuNavGen) toshow.html(loadErrorHtml());
                            });
                        }
                    if (which === "mystuff") {
                        mystuffOpening = false;
                        /* A hotspot route that arrived during the slide still opens. */
                        if (pendingMystuffTab) {
                            loadTab(pendingMystuffTab);
                            pendingMystuffTab = null;
                        }
                    }
                }
            });
        
        if(conf.showback) 
        {
            if (!hideconf || hideconf.name == conf.name)
            {
                var backname = window.i18n.t("common.nav.home");
                var backid= "home";
            }
            else
            {
                var backname = hideconf.name;
                var backid= hideconf.id;   
            }
            $("#contextlink").html(window.i18n.th("common.nav.back_to", { page: backname }));
            $("#contextlink").off();
            $("#contextlink").on("click", function() {
                location.href='#/'+backid;
            });
            $("#contextlink").slideDown("slow");
        }
        else $("#contextlink").slideUp("slow")
        showBackground(parseInt(conf.bgcol, 10) || 0);

        if(conf.darken) $('#backgrounddark').fadeIn(1000);
        else $('#backgrounddark').fadeOut(1000);
        if(conf.hidefoot) $(".footer").slideUp("slow","swing");
        else $(".footer").slideDown("slow","swing");
        
        }, 400);
}
