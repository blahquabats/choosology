    /* Coming back to a story, or refreshing part-way: the screen it was left on (scripts/view.js). */
    function storyPlaceParam(id) {
        var at = window.history && window.history.state;
        return at && at.story === String(id) && at.screen
            ? "&screen=" + encodeURIComponent(at.screen) + "&from=" + encodeURIComponent(at.from || 0)
            : "";
    }

    $(document).ready(function(){

        (function($) {
      
        sammy_app = $.sammy('#fakebackground', function() {
      
        this.get('#/', function() {
                this.redirect('#/home');
        });
        this.get(/\#(.*)\/logout/, function(context) {
                // splat is built-in regex-grabbing 
                //showMenuOption("home");
        });
        this.get('#/home', function(context) {
                showMenuOption("home");
        });
        /* A linkable way to open the visitor sign-in panel (e.g. from Lite's sign-in page). */
        this.get('#/signin', function(context) {
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, "", "#/home");
                }
                showMenuOption("home");
                if ($("body").attr("data-logged-in") !== "1" && typeof window.choosologyOpenSignIn === "function") {
                    window.setTimeout(window.choosologyOpenSignIn, 0);
                }
        });
        this.get('#/about', function(context) {
                showMenuOption("about");
        });
        this.get('#/terms', function(context) {
                showMenuOption("terms");
        });
        this.get('#/privacy', function(context) {
                showMenuOption("privacy");
        });
        this.get('#/labels', function(context) {
                showMenuOption("labels");
        });
        /* Another member's profile, and their office if they let others in. Not for signed-out visitors. */
        function openMember(which, raw) {
                if ($("body").attr("data-logged-in") !== "1") {
                    window.location.hash = "#/home";
                    return;
                }
                raw = String((Array.isArray(raw) ? raw[0] : raw) || '');
                try { raw = decodeURIComponent(raw); } catch (e) { /* keep the raw segment */ }
                showMenuOption(which, "user=" + encodeURIComponent(raw));
        }
        this.get(/#\/author\/(.*)/, function() {
                openMember("author", this.params['splat']);
        });
        this.get(/#\/office\/(.*)/, function() {
                openMember("visit", this.params['splat']);
        });
        this.get('#/try/play', function(context) {
                if ($("body").attr("data-logged-in") === "1") {
                    window.location.hash = "#/mystuff/experiments";
                    return;
                }
                showMenuOption("tryplay", "try=1" + storyPlaceParam("try"));
        });
        this.get('#/try', function(context) {
                if ($("body").attr("data-logged-in") === "1") {
                    window.location.hash = "#/mystuff/experiments";
                    return;
                }
                showMenuOption("tryedit", "try=1");
                if (window.ChoosologyGuide) {
                    window.ChoosologyGuide.signal("try_writing");
                }
        });
      
        this.get(/\#\/news\/?(.*)/, function(context) {
                var splat = this.params['splat'];
                if (splat === undefined || splat === null) {
                    splat = '';
                }
                showMenuOption("news", "id=" + splat);
        });
        
        this.get(/\#\/mystuff\/?(.*)/, function(context) {
                if ($("body").attr("data-logged-in") !== "1") {
                    window.location.hash = "#/home";
                    return;
                }
                var splat = this.params['splat'];
                if (splat === undefined || splat === null) {
                    splat = '';
                }
                /* Sammy hands regex captures over as an array; hotspot names are compared as strings. */
                splat = String(splat);
                /* Legacy deep link: admin tools moved out of My Office to #/admin. */
                var mystuffTab = String(splat || "").split("?")[0].split("/")[0];
                if (mystuffTab === "restricted") {
                    window.location.hash = "#/admin";
                    return;
                }
                /* Normalize empty / office / results / etc. into the Classic room hub. */
                pendingMystuffTab = splat !== '' ? splat : 'office';
                showMenuOption("mystuff");
                /* showMenuOption marks My Office active before its window has slid in.
                   Loading here as well made the show-complete handler reload the plain
                   room a second later, closing the hotspot this route asked for. */
                if (activemenu === "mystuff" && !mystuffOpening) {
                    openOffice(pendingMystuffTab);
                    pendingMystuffTab = null;
                }
                if (mystuffTab === "ledger" && window.ChoosologyGuide) {
                    window.ChoosologyGuide.signal("ledger");
                }
        });
        /* #/admin/news opens the News Desk, #/admin/news/12 that post in it (scripts/restricted.js reads the focus). */
        function openAdmin(focus) {
                if ($("body").attr("data-logged-in") !== "1") {
                    window.location.hash = "#/home";
                    return;
                }
                if (!$("#adminwindow").length || !$("#admin_nav").length) {
                    window.location.hash = "#/home";
                    return;
                }
                window.ChoosologyRestrictedFocus = focus;
                showMenuOption("admin");
        }
        this.get('#/admin', function() {
                openAdmin(null);
        });
        this.get('#/admin/news', function() {
                openAdmin({ view: "news", kind: "news", id: 0 });
        });
        this.get('#/admin/comments', function() {
                openAdmin({ view: "comments", id: 0 });
        });
        this.get('#/admin/review', function() {
                openAdmin({ view: "adventures", id: 0 });
        });
        /* #/admin/daily/12 has that story ready to approve (scripts/daily-admin.js). */
        this.get('#/admin/daily', function() {
                openAdmin({ view: "daily", id: 0 });
        });
        this.get('#/admin/daily/:id', function() {
                openAdmin({ view: "daily", id: parseInt(this.params.id, 10) || 0 });
        });
        this.get('#/admin/news/:id', function() {
                openAdmin({ view: "news", kind: "news", id: parseInt(this.params.id, 10) || 0 });
        });
        this.get('#/search', function(context) {
                showMenuOption("browse");
        });
        this.get('#/browse', function(context) {
                showMenuOption("browse");
        });
        this.get('#/viewadv/:id', function(context) {
            $('#backgrounddark').fadeIn(1000);
                showMenuOption("viewadv", "id="+this.params['id']);
        });
        /* Every comment on a story in one place. */
        this.get('#/view/:id/comments', function() {
            $('#backgrounddark').fadeIn(1000);
                showMenuOption("storycomments", "id=" + encodeURIComponent(this.params['id']));
        });
        this.get('#/view/:id', function(context) {
                /* view.js tidied the address, or stepped within the story: it's already open. */
                if (activemenu === "viewadv" && $("#story_here").attr("data-story") === String(this.params['id'])) {
                    followStoryHistory();
                    return;
                }
            $('#backgrounddark').fadeIn(1000);
                showMenuOption("viewadv", "id=" + this.params['id'] + storyPlaceParam(this.params['id']));
        });
        /* A choice taken on Home: the story from that screen on. */
        this.get('#/view/:id/:screen', function(context) {
            $('#backgrounddark').fadeIn(1000);
                showMenuOption("viewadv", "id=" + encodeURIComponent(this.params['id']) + "&screen=" + encodeURIComponent(this.params['screen']));
        });
        this.get('#/edit/:id', function(context) {
                showMenuOption("editadv", "id="+this.params['id']);
                if (window.ChoosologyGuide) {
                    window.ChoosologyGuide.signal("graph_editor");
                }
        });

        /* No hash, an empty hash, or a hash this app does not handle. */
        this.notFound = function() {
                this.setLocation('#/home');
        };
      
      
        });
      
        $(function() {
          sammy_app.run('#/home');
        });
              
      })(jQuery);// JavaScript Document
});