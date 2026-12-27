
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
      effect: "blind"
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
      effect: "blind"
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
      effect: "blind"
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
      effect: "blind"
  },
  labels: {
      show: "#labelswindow",
      id: 'labels',
      name: window.i18n.t('common.route.labels'),
      load: "labels.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind"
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
      effect: "blind"
  },
  visit: {
      show: "#visitwindow",
      id: 'visit',
      name: window.i18n.t('common.route.visit'),
      load: "visit.php",
      bgtop: 0,
      bgleft: 0,
      bgcolor: "#d4ded4",
      direction: "up",
      bgcol: 0,
      effect: "blind"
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
      show: "#officewindow",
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
  storycomments : {
      show: "#viewwindow",
      id: 'storycomments',
      name: window.i18n.t('common.route.comments'),
      load: "storycomments.php",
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

$(function() {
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
            window.choosologyOpenSignIn = function (focus) {
                return choosologySignInPanel(true, focus);
            };
            $(document).on("click", "#visitor_signin", function (e) {
                e.preventDefault();
                choosologySignInPanel();
            });
            $(document).on("keydown", "#loginbox-inner.loginbox-drop", function (e) {
                if (e.key === "Escape") {
                    e.stopPropagation(); /* not what is open under it (scripts/sign-in-again.js) */
                    choosologySignInPanel(false);
                    $("#visitor_signin").trigger("focus");
                }
            });
            $(document).on("mousedown", function (e) {
                var $panel = $("#loginbox-inner.loginbox-drop");
                if (!$panel.length || $panel.prop("hidden")) {
                    return;
                }
                if (!$(e.target).closest("#topbox").length && !$("#topbox").hasClass("is-signin-again")) {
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
                dialogClosed($m.find("[role=dialog]")[0]);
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
                dialogOpened($m.find("[role=dialog]")[0], choosologyCloseForgotModal, $("#forgot-identity")[0]);
            }

            function choosologyCloseSignupModal() {
                var $m = $("#signupmodal");
                if (!$m.length) {
                    return;
                }
                $m.addClass("signup-modal--hidden").attr("aria-hidden", "true");
                $("body").removeClass("signup-modal-open");
                dialogClosed($m.find("[role=dialog]")[0]);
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
                dialogOpened($m.find("[role=dialog]")[0], choosologyCloseSignupModal);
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
                        /* The reload opens the saved draft. Not location.hash: this page would open it first, as a visitor. */
                        window.history.replaceState(null, "", "#/edit/" + parseInt(res.draft_id, 10));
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
                            if (window.choosologySignedInAgain && window.choosologySignedInAgain(response)) return;
                            choosologyShowLoginReloadSpinner();
                            if($('.ending-panel [data-comments]').length) reloadScreen($('#screenid').val()); // show interactive comments/rating if you're on a last screen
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
                            /* Up and down only: sideways would walk the box off the right edge. */
                            $shake.removeClass("is-refused");
                            $shake[0].offsetWidth;
                            $shake.addClass("is-refused");
                            $shake.find(".wrongpass").delay(1500).fadeOut(600, function(){
                                this.remove();
                            });
                            $('#loginsubmit').prop('disabled', false);
                            $("#loginpass").val("").trigger("focus");
                        }
                    }).fail(function(xhr, status, err) {
                        if (xhr.responseJSON && xhr.responseJSON.suspended) {
                            /* Stays until they try again: there is a reason to read. */
                            $("#loginbox-inner").find(".wrongpass").remove().end()
                                .append($("<p class='wrongpass' role='alert'>").text(xhr.responseJSON.error));
                            $('#loginsubmit').prop('disabled', false);
                            $("#loginpass").val("");
                            return;
                        }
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

            $(document).on("click", "#newswindow .updates-pager-btn[data-updates-page]", function() {
                var page = parseInt($(this).attr("data-updates-page"), 10);
                if (!page || page < 1) {
                    return;
                }
                choosologyReloadUpdatesFeed(page);
            });

        });

/*
 * My Office: put the room in its window, with the panel `loc` ("experiments", "ledger", …) open;
 * "office" is the bare room. `fresh` fetches the room again (on the way in); otherwise the one
 * that is there is used.
 */
var officeRequest = null;
function openOffice(loc, fresh)
{
    var $panel = $("#officewindow .office-panel");
    if (!$panel.length || !window.ChoosologyOffice) return;
    var hotspot = loc || "office";
    var room = $panel.find(".ms-room-page")[0];
    if (room && !fresh && !officeRequest) {
        ChoosologyOffice.openHotspot(hotspot);
        return;
    }
    /* Opened once the room is in place; a later call while it is on its way changes which. */
    ChoosologyOffice.setPendingHotspot(hotspot === "office" ? null : hotspot);
    if (officeRequest) return;
    if (!room) $panel.html("<div class='ajaxloader'></div>");
    officeRequest = $.ajax({ url: "mystuff/office.php", dataType: "html" }).done(function (html, status, xhr) {
        officeRequest = null;
        if (signInChanged(xhr)) return;
        $panel.html(html);
        ChoosologyOffice.mount($panel.find(".ms-room-page")[0]);
    }).fail(function (xhr) {
        officeRequest = null;
        $panel.html(loadErrorHtml(xhr));
    });
}

/* Closing a panel leaves its address, so a link to that panel changes nothing the router would see. */
$(document).on("click", "a[href^='#/mystuff/']", function () {
    var href = this.getAttribute("href");
    if (href === location.hash && $("#ms_room_overlay").hasClass("ms-room-overlay--hidden")) {
        openOffice(href.split("?")[0].split("/")[2]);
    }
});

/* How a window comes and goes (scripts/effects.js). */
function windowMotion(conf)
{
    return { effect: conf.effect, direction: conf.direction, duration: configmenu.duration, easing: "cubic-bezier(0, 0.55, 0.45, 1)" };
}

/**
 * A window arrived for a visitor on a member's page (the sign-in ended while they were away,
 * or in another tab), or the other way round. The page starts again as what it really is.
 */
function signInChanged(xhr)
{
    var member = xhr && xhr.getResponseHeader ? xhr.getResponseHeader("X-Choosology-Member") : null;
    var here = document.body.getAttribute("data-logged-in") === "1" ? "1" : "0";
    if (!member || member === here) return false;
    if (here === "1") {
        try { sessionStorage.setItem("choosology_signed_out", "1"); } catch (e) { /* the page still starts again */ }
    }
    window.choosologyReload();
    return true;
}
window.choosologyReload = function () { window.location.reload(); };

/** After that: say why, with the sign-in box open. */
function explainSignedOut()
{
    var was = null;
    try {
        was = sessionStorage.getItem("choosology_signed_out");
        sessionStorage.removeItem("choosology_signed_out");
    } catch (e) { /* no storage, no message */ }
    if (was !== "1" || document.body.getAttribute("data-logged-in") === "1") return;
    if (typeof window.choosologyOpenSignIn === "function") window.choosologyOpenSignIn();
    showAlert(window.i18n.t("common.signed_out_away"));
}
$(function () { window.setTimeout(explainSignedOut, 600); });

/**
 * A window has arrived: its name goes in the browser's tab, and the keyboard goes to it, which is
 * how a screen reader hears that the page changed. Not on the way in, nor from under someone typing.
 */
function windowArrived(conf, first)
{
    var $w = $(conf.show);
    var title = ["viewadv", "storycomments", "author", "visit"].indexOf(conf.id) > -1 ? $w.find("h2").first().text().trim() : "";
    title = title || conf.name;
    document.title = conf.id === "home" ? "Choosology" : window.i18n.t("common.page_title", { title: title });
    $w.addClass("focus-quiet").attr({ tabindex: "-1", role: "main", "aria-label": title });
    var at = document.activeElement;
    if (first || topDialog() || (at && $(at).is("input, textarea, select") && $(at).is(":visible"))) return;
    $w[0].focus({ preventScroll: true });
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
        $mount.stop(true, true).slideUp(220, function () {
            if (gen !== menuNavGen) return;
            $mount.load(loadUrl, function (responseText, status) {
                if (gen !== menuNavGen) return;
                if (status === "error") {
                    $mount.html("<p class='news-empty'>" + window.i18n.th("browse.news.load_item_failed") + "</p>").show();
                    return;
                }
                $mount.slideDown(260);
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
    var hideconf = null;
    mystuffOpening = which === "mystuff";

    /* The window left behind starts empty next time; My Office keeps its room. */
    function emptyHidden() {
        if (hideconf.id === "mystuff") return;
        if (hideconf.show === "#editadvwindow" && typeof window.visedTeardown === "function") window.visedTeardown();
        $(hideconf.show).html("<div class='ajaxloader'></div>");
    }

    if(activemenu)
    {
        hideconf = configmenu[activemenu];
        var tohide = $(hideconf.show);
        windowEffect(tohide, false, windowMotion(hideconf), function () {
            if (gen === menuNavGen) emptyHidden();
        });
    }

    $("#"+activemenu+"_nav").addClass("navdisabled").removeAttr("aria-current").animate({ left: "-=22" }, 400);
    $("#"+which+"_nav").removeClass("navdisabled").attr("aria-current", "page").animate({ left: "+=22" }, 400);
    activemenu = which;


    window.setTimeout(function(){
            if (gen !== menuNavGen) return;

            /* My Office: ask for the room as the window starts sliding in, so it
               arrives with the window instead of popping in after an empty slide. */
            if (which === "mystuff") {
                openOffice(pendingMystuffTab, true);
                pendingMystuffTab = null;
            }

            /* The same window comes back with something else in it. */
            if (hideconf && hideconf.show === conf.show) emptyHidden();
            windowEffect(toshow, true, windowMotion(conf), function () {
                if (gen !== menuNavGen) return;
                if (!conf.load) windowArrived(conf, !hideconf);
                if (conf.load) {
                    var url = conf.load + (param ? "?" + param : "");
                    ready.done(function () {
                        if (gen !== menuNavGen) return;
                        toshow.load(url, function (response, status, xhr) {
                            if (gen !== menuNavGen || signInChanged(xhr)) return;
                            if (status === "error") {
                                toshow.html(loadErrorHtml(xhr));
                            }
                            windowArrived(conf, !hideconf);
                        });
                    }).fail(function () {
                        if (gen === menuNavGen) toshow.html(loadErrorHtml());
                    });
                }
                if (which === "mystuff") {
                    mystuffOpening = false;
                    /* A hotspot route that arrived during the slide still opens. */
                    if (pendingMystuffTab) {
                        openOffice(pendingMystuffTab);
                        pendingMystuffTab = null;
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
            $("#contextlink").empty().append($("<a>").attr("href", "#/" + backid).text(window.i18n.t("common.nav.back_to", { page: backname })));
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
