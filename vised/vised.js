
    /** TinyMCE is vendored under scripts/vendor/tinymce-7.6.1 (base URL set in index.php). */
    var CHOOSOLOGY_TINYMCE_BASE = window.CHOOSOLOGY_TINYMCE_BASE || '/scripts/vendor/tinymce-7.6.1';
    var CHOOSOLOGY_TINYMCE_SRC = CHOOSOLOGY_TINYMCE_BASE + '/tinymce.min.js';
    window.__choosologyTinyMceBaseUrl = CHOOSOLOGY_TINYMCE_BASE;
    window.__choosologyTinyQueue = window.__choosologyTinyQueue || [];
    function ensureTinyMCE(callback) {
        if (!callback) return;
        if (window.tinymce && typeof tinymce.init === 'function') {
            callback();
            return;
        }
        window.__choosologyTinyQueue.push(callback);
        if (window.__choosologyTinyLoading) return;
        window.__choosologyTinyLoading = true;
        var s = document.createElement('script');
        s.src = CHOOSOLOGY_TINYMCE_SRC;
        s.async = true;
        s.onload = function () {
            window.__choosologyTinyLoading = false;
            var q = window.__choosologyTinyQueue.splice(0);
            q.forEach(function (cb) {
                try { cb(); } catch (err) { if (window.console) console.error(err); }
            });
        };
        s.onerror = function () {
            window.__choosologyTinyLoading = false;
            window.__choosologyTinyQueue = [];
            if (typeof showAlert === 'function') {
                showAlert(i18n.t("editor.graph.editor_load_failed"), 'error');
            }
        };
        document.head.appendChild(s);
    }

    function closeAdvSettings() {
        var w = $("#advsettingswindow");
        w.removeClass("advsettings-open").addClass("advsettings-hidden").attr("aria-hidden", "true");
        dialogClosed(w[0]);
        $("#advsettingscontents").empty();
        $(document).off("keydown.advsettings");
    }

    function choosologyTryAccountMessage()
    {
        return i18n.t("editor.try.account_message");
    }

    function adventureBoxPayload()
    {
        var temparray = {};
        var cid = 0;
        var clabel = 0;
        temparray.advid = advid;
        for (var i in boxgroups)
        {
            temparray[i] = {};
            temparray[i].connections = {};
            if (connto[i])
            {
                var c = 1;
                for (var j in connto[i])
                {
                    cid = j.substr(4);
                    clabel = connto[i][j][1];
                    temparray[i].connections[c] = clabel + "|Q-D-|" + cid;
                    c++;
                }
            }
            temparray[i].name = boxgroups[i].name();
            temparray[i].title = boxgroups[i].title;
            temparray[i].x = boxgroups[i].x();
            temparray[i].y = boxgroups[i].y();
            if (boxgroups[i].deleted) temparray[i].deleted = boxgroups[i].deleted;
        }
        return temparray;
    }

    /* JSON: PHP drops form fields past the first 1,000, which a large graph has. */
    var graphWaiting = null;
    function postGraph()
    {
        /* Signed out: one save waits for them to sign in again, and sends the graph as it is by then. */
        if (graphWaiting) return graphWaiting.promise();
        var out = $.Deferred();
        var mine = String(advid);
        function send()
        {
            sendGraph().done(function () {
                graphWaiting = null;
                out.resolve();
            }).fail(function (xhr) {
                var answer = xhr.responseJSON;
                var again = window.choosologySignInAgain && window.choosologySignInAgain(xhr, true);
                showAlert((answer && answer.error) || i18n.t("editor.graph.save_failed"), "error");
                if (!again) {
                    graphWaiting = null;
                    out.reject(xhr);
                    return;
                }
                graphWaiting = out;
                $("#visedloader").hide();
                again.done(function () {
                    if (graphWaiting === out && $("#visedcontainer").length && String(advid) === mine) send();
                });
            });
        }
        send();
        return out.promise();
    }

    function sendGraph()
    {
        return $.ajax({
            type: "POST",
            url: choosologyUrl("vised/saveadv.php"),
            contentType: "application/json; charset=UTF-8",
            dataType: "json",
            data: JSON.stringify({ advid: advid, boxes: adventureBoxPayload() })
        });
    }

    function postTryDraft(reload, done)
    {
        $.ajax({
            type: "POST",
            url: choosologyUrl("ajax/trydraft.php"),
            contentType: "application/json; charset=UTF-8",
            dataType: "json",
            data: JSON.stringify({ op: "sync", boxes: adventureBoxPayload() })
        }).done(function (response) {
            if (response && response.account && typeof showAlert === "function") {
                showAlert(response.error || choosologyTryAccountMessage(), "error");
            }
            if (reload) {
                loadAdv("try");
            } else {
                $("#visedloader").hide();
            }
            if (typeof done === "function") done(response);
        }).fail(function () {
            $("#visedloader").hide();
            if (typeof showAlert === "function") showAlert(i18n.t("editor.graph.draft_update_failed"), "error");
        });
    }

    function openAdvSettings() {
        if (window.choosologyTryDraft) {
            if (typeof showAlert === "function") showAlert(choosologyTryAccountMessage(), "info");
            return;
        }
        var w = $("#advsettingswindow");
        w.removeClass("advsettings-hidden").addClass("advsettings-open").attr("aria-hidden", "false");
        var url = choosologyUrl("vised/advsettings.php?advid=" + encodeURIComponent(String(typeof advid !== "undefined" ? advid : "")));
        $("#advsettingscontents").html("<div class='ajaxloader'>" + i18n.th("editor.images.loading") + "</div>");
        $("#advsettingscontents").load(url, function (response, status, xhr) {
            var again = window.choosologySignInAgain && window.choosologySignInAgain(xhr, true);
            if (again) {
                $("#advsettingscontents").html("<div class='ajaxloader'></div>");
                again.done(function () { if (w.hasClass("advsettings-open")) openAdvSettings(); });
                return;
            }
            if (status === "error") {
                if (typeof showAlert === "function") showAlert(i18n.t("editor.graph.settings_load_failed"), "error");
                return;
            }
            if (window.ChoosologyAdvSettings) window.ChoosologyAdvSettings.init();
        });
        dialogOpened(w[0]); /* Escape is below */
        /* Escape asks before throwing away unsaved settings (and closes an open image picker first). */
        $(document).off("keydown.advsettings").on("keydown.advsettings", function (e) {
            if (e.key !== "Escape") return;
            if (window.ChoosologyAdvSettings) window.ChoosologyAdvSettings.requestClose();
            else closeAdvSettings();
        });
    }

    //stage.scale({x:2,y:2});
    function loadAdv(advid)
    {   
        //alert("hey"+advid);
        $("#visedloader").show();
        layers['lines'].destroyChildren();
        layers['labels'].destroyChildren();
        layers['boxes'].destroyChildren();
        
        connto = [];
        connfrom = [];
        lines = [];
        boxes = [];
        boxgroups = [];
        //currinfo = [];
        //currinfo['adv'] = [];
        //currinfo['screens'] = [];
        skip = 0;
        modename = "normal";
        mode = modes[modename];
        menubox = null;
        stopmenuonce = 0;
        if (typeof refreshStatusPill === "function") refreshStatusPill();
        
        var loadUrl = window.choosologyTryDraft
            ? choosologyUrl("ajax/trydraft.php")
            : choosologyUrl("ajax/loadadvstructure.php");
        var loadOptions = window.choosologyTryDraft
            ? {
                type: "POST",
                url: loadUrl,
                contentType: "application/json; charset=UTF-8",
                dataType: "json",
                data: JSON.stringify({ op: "load" })
            }
            : {
                type: "POST",
                url: loadUrl,
                dataType: "json",
                data: { advid: advid }
            };
        $.ajax(loadOptions).done(function(response) {

            if(response[0] == "0") 
            {
                showAlert(response[1], "error");
                $("#visedloader").hide();
                return false;
            }
            currinfo['adv'] = response[0];
            currinfo['screens'] = response[1];
            var begin = currinfo['adv']['begin'];
                //showAlert(begin, "error");
            var beginscreen = currinfo['screens'][begin];
            
            buildFrom(beginscreen['id']); 
            for(var i in currinfo['screens'])
            {
                if(boxgroups["box_"+i] || currinfo['screens'][i]["deleted"] == 1) continue;
                buildFrom(i);
            }
            refreshAllConnectionDots();
            if (typeof refreshOffscreenArrows === "function") refreshOffscreenArrows();
            visedRefreshStats();
            /* The to-do panel lists these screens in its picker and on its items. */
            $(document).trigger("choosology:vised-screens");
            $("#visedloader").hide();
            if (typeof window.__konvaPatternImagesRedraw === 'function') {
                window.__konvaPatternImagesRedraw();
                requestAnimationFrame(function () {
                    window.__konvaPatternImagesRedraw();
                });
            }
        }).fail(function(xhr, status, err) {
            $("#visedloader").hide();
            var msg = i18n.t("editor.graph.load_failed");
            if (xhr.status === 0) {
                msg = i18n.t("editor.graph.load_network");
            } else if (xhr.status === 404) {
                msg = i18n.t("editor.graph.load_path");
            } else if (status === "parsererror") {
                var rt = (xhr.responseText || "").trim();
                var c0 = rt.charAt(0);
                if (c0 === "<") {
                    msg += i18n.t("editor.graph.load_html");
                } else if (rt.length > 0 && c0 !== "[" && c0 !== "{") {
                    msg += " " + rt.slice(0, 200);
                }
            }
            if (window.console && console.error) {
                console.error("loadadvstructure", xhr.status, status, err, xhr.responseText && xhr.responseText.slice(0, 500));
            }
            showAlert(msg, "error");
        });
    }
    
    function buildFrom(id)
    {
        var thisscreen = currinfo['screens'][id];
        if(thisscreen['xpos']) var x = parseInt(thisscreen['xpos']);
        else var x = 100;
        if(thisscreen['ypos']) var y = parseInt(thisscreen['ypos']);
        else var y = 100;
        var box1 = 'box_'+id;
        // check to see if this box exists yet; if not, make it
        if(!boxgroups[box1]) makeRect(box1, x, y, thisscreen['name']); 
        for (var count = 1; count <= 8; count++)
        {
            if(thisscreen['choice'+count] != "") // if there's a choice with this number
            {
                var choicescreen = thisscreen['choice'+count].split("|Q-D-|"); // split to link and id
                var linktext = choicescreen[0];
                if (currinfo['screens'][choicescreen[1]]) choicescreen = currinfo['screens'][choicescreen[1]];
                else continue;
                if(choicescreen['deleted'] == "1") continue;
                var cstext=choicescreen['name'];
                var cx = choicescreen['xpos'] || x+220;
                var cy = choicescreen['ypos'] || (count*60)-60+y;
                
                var box2 = 'box_'+choicescreen['id'];
                    
                if(!boxgroups[box2]) // if you haven't already made this connection's endpoint
                {
                    makeRect(box2, cx, cy, cstext);    
                    buildFrom(choicescreen['id']);
                }
                    connto[box1][box2] = [box2, linktext];
                    connfrom[box2][box1] = [box1, linktext];
                    updateConnectionDots(box1);
                    updateConnectionDots(box2);
                    lineOrPath(box1,box2);
            }
        }
           layers['lines'].draw();
           layers['boxes'].draw();
        //updateConnections(box1);
    }
    
    /* Card names are plain text; choice labels are HTML (choosology_graph_screen() in lib/graph-save.php). */
    function visedLabelText(html)
    {
        return new DOMParser().parseFromString(String(html || ""), "text/html").body.textContent;
    }

    function countConns(box)
    {
        var c = 0;
        for (var key in connto[box])
        {
            c++;
        }
        return c;
    }

    function countMapItems(map)
    {
        var c = 0;
        if (!map) return c;
        for (var key in map) {
            if (map.hasOwnProperty(key)) c++;
        }
        return c;
    }

    function redrawDotColumn(group, count, x, color)
    {
        var yStart = 27 - ((Math.max(count, 1) - 1) * 4);
        group.destroyChildren();
        for (var i = 0; i < count; i++) {
            group.add(new Konva.Circle({
                x: x,
                y: yStart + (i * 8),
                radius: 2.3,
                fill: color,
                stroke: "rgba(32, 23, 15, 0.42)",
                strokeWidth: 1,
                listening: false
            }));
        }
    }

    function updateConnectionDots(box)
    {
        if (!boxgroups[box]) return;
        if (boxgroups[box].inDots) {
            redrawDotColumn(boxgroups[box].inDots, countMapItems(connfrom[box]), 8, config.from_color);
        }
        if (boxgroups[box].outDots) {
            redrawDotColumn(boxgroups[box].outDots, countMapItems(connto[box]), VISED_CARD_W - 8, config.to_color);
        }
    }

    function refreshAllConnectionDots()
    {
        for (var box in boxgroups) {
            if (boxgroups.hasOwnProperty(box)) {
                updateConnectionDots(box);
            }
        }
        if (layers['boxes']) layers['boxes'].draw();
    }
    
    function nextSlot(box)
    {
        var search = [];
        search["x"] = boxgroups[box].x() + 4 * VISED_GRID;
        search["y"] = boxgroups[box].y() - 150;
        var int = "";
        if (search["y"] < 10) search["y"] = 10;
        var beginsearchy = search["y"];
        //alert(search["x"]+" "+search["y"]);
        var bc = 0;
        for(var c = 0; true; c++)
        {
           // alert(bc+ " " +c+" "+search["x"]+" "+search["y"]);
            search["y"] += VISED_GRID;
            var int1 = stage.getIntersection({x: search["x"]+30,y:search["y"]+25}); // check two anchor points for a decent idea of what might be open
            if (int1.name() =="bgrect") 
            {
                var int2 = stage.getIntersection({x: search["x"]+120,y:search["y"]+25});
                if (int2.name() =="bgrect") return search; // no prob
            }
            if (c > 7)
            {
                if(bc > 2) break; // let's not go crazy
                bc++;
                c = -1;
                search["x"] += 2 * VISED_GRID;
                search["y"] = beginsearchy;
            }
        }
        // otherwise give up
        search["x"] = boxgroups[box].x() + 4 * VISED_GRID;
        search["y"] = boxgroups[box].y();
        return search;
    }

    function makeRect(name, x, y, title)
    {
       // layers[name] = new Konva.Layer({
        //    name: name,
        //});

        x = parseInt(x);
        y = parseInt(y);

        var given = title || "";
        if(!title) title = i18n.t("editor.graph.new_screen_default", { id: (/^box_(\d+)$/.exec(name) || [])[1] || "…" }); /* its number comes with saving */
        var cardShadow = new Konva.Rect({
            x: 5,
            y: 6,
            width: VISED_CARD_W,
            height: 54,
            cornerRadius: 8,
            fill: "rgba(29, 37, 24, 0.14)",
            listening: false
        });
        var cardStripe = new Konva.Rect({
            x: 0,
            y: 0,
            width: VISED_CARD_W,
            height: 10,
            cornerRadius: 6,
            fill: config.box_stripe,
            opacity: 0.82,
            listening: false
        });
        var inDots = new Konva.Group({ listening: false });
        var outDots = new Konva.Group({ listening: false });
        var cardRule = new Konva.Line({
            points: [14, 45, VISED_CARD_W - 14, 45],
            stroke: "rgba(75, 86, 63, 0.35)",
            strokeWidth: 1,
            dash: [3, 3],
            listening: false
        });
        var text = prototext.clone({
            id: name+"_text",
            text: title
        });
       // var bgh = text.height()+10 > 34 ? text.height()+10 : 34; 
        boxes[name] = protobox.clone({
            id: name,
            name: name
            //height: bgh
            
        });
        boxgroups[name] = protoboxgroup.clone({
           id: name+"_group",    
           name: name,
           x: x,
           y: y
          // height:boxes[name].height()
        });
        boxgroups[name].title = /^box_/.test(name) ? title : given; /* a new one without a name is given its number by the server */
        boxgroups[name].stripe = cardStripe;
        boxgroups[name].inDots = inDots;
        boxgroups[name].outDots = outDots;
        /* With "Snap to grid" ticked, a dragged card lands inside grid cells. */
        boxgroups[name].dragBoundFunc(function (pos) {
            if (!visedSnapOn) return pos;
            var pan = graphPan.getAbsolutePosition();
            var snapped = visedSnapPoint(pos.x - pan.x, pos.y - pan.y);
            return { x: snapped.x + pan.x, y: snapped.y + pan.y };
        });
        

       // boxgroups[name].on('dragstart', function() {
            //this.cache();
         //   });

            //this.clearCache();
            //layers['labels'].draw();


        
        connto[name] = [];
        connfrom[name] = [];
        lines[name] = [];

        //boxes[name] = nc.getLayer(name);
        //cs[name] = nc;
        //$("#visedcontainer").append(nc);
        //nc.drawLayers();
        boxgroups[name].add(cardShadow);
        boxgroups[name].add(boxes[name]);
        boxgroups[name].add(cardStripe);
        boxgroups[name].add(text);
        boxgroups[name].add(cardRule);
        boxgroups[name].add(inDots);
        boxgroups[name].add(outDots);
        layers['boxes'].add(boxgroups[name]);
        /*boxgroups[name].cache({
  x: 0,
  y: 0,
  width: 100,
  height: 200,
  drawBorder: true
}).offset({x: x, y: y});*/
        //stage.add(layers[name]);
    }
    
    function createChild(box)
    {
        resetView();
        var box1 = box.name();
        var newcoords = nextSlot(box1);
        if (visedSnapOn) {
            var snappedNew = visedSnapPoint(newcoords["x"], newcoords["y"]);
            newcoords["x"] = snappedNew.x;
            newcoords["y"] = snappedNew.y;
        }
        var existing = countConns(box1);
        //alert(existing);
        if(existing==8) 
        {
            showAlert(i18n.t("editor.graph.too_many_children"), "warning");
            return false;
        }
        if (window.choosologyTryDraft) {
            var draftScreens = 0;
            for (var draftKey in boxgroups) {
                if (boxgroups[draftKey] && !boxgroups[draftKey].deleted) draftScreens++;
            }
            if (draftScreens >= 8) {
                showAlert(i18n.t("editor.try.cap_message", { account: choosologyTryAccountMessage() }), "error");
                return false;
            }
        }
        var newtitle = prompt(i18n.t("editor.graph.new_screen_prompt"));
        if (newtitle === null) return false; /* Cancel */
        var newname = "new"+existing+"_"+box1;
        var box2 = newname;
        var linktext = i18n.escapeHtml(newtitle);
        makeRect(newname, box.x(), box.y(), newtitle);    
        boxgroups[newname].opacity(.5);

        //alert(newcoords["x"]+" "+newcoords["y"]);
        var newtween = new Konva.Tween({
            node: boxgroups[newname],
            x: newcoords["x"],
            y: newcoords["y"],
            duration: .5,
            //opacity: 0,
            easing: Konva.Easings.EaseOut,
            onFinish: function(){
                connto[box1][box2] = [box2, linktext];
                connfrom[box2][box1] = [box1, linktext];
                updateConnectionDots(box1);
                updateConnectionDots(box2);
                layers['boxes'].draw();
                        saveAdventure();
                //layers['lines'].draw();
                
            }
        });
        newtween.play();

        
    }
    
    function visedEditorParent(el)
    {
        var node = el.parentElement;
        while (node && node !== document.documentElement) {
            var style = window.getComputedStyle(node);
            if (style.position !== "static" || style.transform !== "none" || style.filter !== "none" || style.perspective !== "none") {
                return node;
            }
            node = node.parentElement;
        }
        return document.body;
    }

    function visedNodeAnchor(box)
    {
        var rect = box.getClientRect({ skipShadow: true });
        var stageRect = stage.container().getBoundingClientRect();
        var el = document.getElementById("editscreenwindow");
        var parent = visedEditorParent(el);
        var parentRect = parent.getBoundingClientRect();
        return {
            left: stageRect.left - parentRect.left + rect.x,
            top: stageRect.top - parentRect.top + rect.y,
            width: rect.width || VISED_CARD_W,
            height: rect.height || 54
        };
    }

    function visedEditorCoverEl()
    {
        return document.getElementById("editadvwindow") || document.getElementById("visedcontainer");
    }

    function visedHoldEditorScroll(hold)
    {
        var win = document.getElementById("editadvwindow");
        if (!win) return;
        win.style.overflow = hold ? "hidden" : "";
    }

    function visedEditorFrame(box)
    {
        var n = visedNodeAnchor(box);
        var coverEl = visedEditorCoverEl();
        var el = document.getElementById("editscreenwindow");
        var parent = visedEditorParent(el);
        var parentRect = parent.getBoundingClientRect();
        var cover = coverEl ? coverEl.getBoundingClientRect() : parentRect;
        var left = cover.left - parentRect.left;
        var top = cover.top - parentRect.top;
        var openW = Math.max(1, cover.width);
        var openH = Math.max(1, cover.height);
        return {
            left: left,
            top: top,
            openW: openW,
            openH: openH,
            originX: (n.left + n.width / 2) - left,
            originY: (n.top + n.height / 2) - top,
            scaleX: Math.max(0.05, n.width / openW),
            scaleY: Math.max(0.05, n.height / openH)
        };
    }

    function visedSnapEditorToCanvas()
    {
        var coverEl = visedEditorCoverEl();
        var ed = document.getElementById("editscreenwindow");
        if (!coverEl || !ed) return;
        var c = coverEl.getBoundingClientRect();
        var e = ed.getBoundingClientRect();
        var left = parseFloat(ed.style.left) || 0;
        var top = parseFloat(ed.style.top) || 0;
        var width = parseFloat(ed.style.width) || e.width;
        var height = parseFloat(ed.style.height) || e.height;
        ed.style.left = (left + (c.left - e.left)) + "px";
        ed.style.top = (top + (c.top - e.top)) + "px";
        ed.style.width = (width + (c.width - e.width)) + "px";
        ed.style.height = (height + (c.height - e.height)) + "px";
    }

    function editScreen(box)
    {
        if ($("#advsettingswindow").hasClass("advsettings-open")) {
            if (window.ChoosologyAdvSettings && !window.ChoosologyAdvSettings.requestClose()) return false;
            closeAdvSettings();
        }
        
        var es = $("#editscreenwindow");
        var id = box.id();
        var idstuff = id.split("_");
        if(idstuff[0]!="box") return false;

        visedHoldEditorScroll(true);
        var frame = visedEditorFrame(box);
        es.data("editorFrame", frame);
        es.removeClass("editscreenclosed").addClass("editscreenopen");
        es.css({
            margin: 0,
            left: frame.left + "px",
            top: frame.top + "px",
            width: frame.openW + "px",
            height: frame.openH + "px",
            minWidth: 0,
            transformOrigin: frame.originX + "px " + frame.originY + "px",
            transform: "scale(" + frame.scaleX + "," + frame.scaleY + ")",
            transition: "none",
            overflow: "hidden"
        });
        es.show();
        es[0].offsetWidth;
        es.css({
            transition: "transform 400ms linear",
            transform: "scale(1, 1)"
        });
        window.setTimeout(function () {
            es.css({ transform: "none", transition: "", overflow: "hidden" });
            visedSnapEditorToCanvas();
            ensureTinyMCE(function () {
                var screenUrl = "vised/screeneditor.php?screenid=" + encodeURIComponent(idstuff[1]);
                if (window.choosologyTryDraft) screenUrl += "&try=1";
                es.load(screenUrl, function arrived(response, status, xhr) {
                    var again = window.choosologySignInAgain && window.choosologySignInAgain(xhr, true);
                    if (again) {
                        es.html("<div class='ajaxloader'></div>");
                        again.done(function () { if (es.hasClass("editscreenopen")) es.load(screenUrl, arrived); });
                        return;
                    }
                    if (status !== "error" && window.ChoosologyScreenEditor) window.ChoosologyScreenEditor.init();
                    if (status !== "error" && window.ChoosologyGuide) window.ChoosologyGuide.signal("screen_editor");
                });
                resetView();
            });
        }, 400);
    }
    
    function closeScreenEditor(boxid)
    {
        var es = $("#editscreenwindow");
        var bg = boxgroups["box_"+boxid];
        if (window.ChoosologyGuide) window.ChoosologyGuide.resume("screen_editor");
        if (window.tinymce && typeof tinymce.remove === "function") {
            try { tinymce.remove(); } catch (e) { /* ignore */ }
        }
        $("#editorcontents").empty();
        var frame = (bg && typeof visedEditorFrame === "function") ? visedEditorFrame(bg) : es.data("editorFrame");
        if (!frame) {
            visedHoldEditorScroll(false);
            es.hide();
            return;
        }
        es.css({
            margin: 0,
            left: frame.left + "px",
            top: frame.top + "px",
            width: frame.openW + "px",
            height: frame.openH + "px",
            transformOrigin: frame.originX + "px " + frame.originY + "px",
            transform: "scale(1, 1)",
            transition: "none",
            overflow: "hidden"
        });
        es[0].offsetWidth;
        es.css({
            transition: "transform 400ms linear",
            transform: "scale(" + frame.scaleX + "," + frame.scaleY + ")"
        });
        window.setTimeout(function () {
            $("#screenal").show();
            es.hide();
            visedHoldEditorScroll(false);
            es.css({ transform: "none", transition: "", width: "", height: "", left: "", top: "" });
            es.removeClass("editscreenopen").addClass("editscreenclosed");
        }, 400);

        resetView();
    }
    
    function deleteBox(box)
    {
        /* No confirmation: Undo brings the screen and its connections back. */
        var bn = box.name();
        var deletedTitle = visedBoxTitle(bn);
        visedPushUndo(visedDeleteRecord(bn));
        if (typeof showAlert === "function") {
            visedUndoSlip = showAlert(i18n.t("editor.graph.screen_deleted", { title: deletedTitle }), "info", {
                action: { label: i18n.t("editor.toolbar.undo"), title: $("#vised_undo").attr("title"), run: visedUndo }
            });
        }
        boxgroups[bn].deleted = 1;
        boxgroups[bn].opacity(.5);
        resetView();
        
        //updateConnections(bn);
        
        delete connfrom[bn];
        delete connto[bn];
        for(var b in connto)
        {
            if(connto[b][bn])
            {
                deleteLine(b,bn, 1);
            }
        }
        for(var b in connfrom)
        {
            if(connfrom[b][bn])
            {
                deleteLine(bn, b, 1)
                /*
                delete connfrom[b][bn];
                //if(connfrom[b].length === 0) delete connfrom[b];
                //layers['lines'].remove(lines[b][bn]);
                if(lines[bn][b]) 
                {   
                    lines[bn][b].destroy();
                    delete lines[bn][b];
                }
                updateConnections(b);*/
            }
        }


        //for(var a in lines[bn])
//        layers['lines'].remove
        delete lines[bn];
        refreshAllConnectionDots();
        visedRefreshStats();
        saveAdventure();
        
        //layers['lines'].draw();
        //updateConnections(bn);

        
    }
    function statusPillCopy(which) {
        var raw = (menubox && menubox.title) ? String(menubox.title) : i18n.t("editor.graph.this_screen");
        raw = raw.replace(/\s+/g, " ").trim();
        if (!raw) raw = i18n.t("editor.graph.this_screen");
        if (raw.length > 32) raw = raw.slice(0, 31) + "\u2026";
        if (which === "connect_to") {
            return i18n.t("editor.graph.status_connecting", { title: raw });
        }
        if (which === "disconnect_from") {
            return i18n.t("editor.graph.status_unlinking", { title: raw });
        }
        return i18n.t("editor.graph.status_ready");
    }

    function applyModeOutline() {
        var src = (menubox && menubox.name) ? menubox.name() : "";
        var color = modename === "connect_to" ? config.to_color : config.from_color;
        for (var id in boxes) {
            if (!boxes[id]) continue;
            if (modename !== "normal" && id === src) {
                boxes[id].stroke(color);
                boxes[id].strokeWidth(3);
            } else if (boxes[id].strokeWidth() === 3) {
                boxes[id].stroke(config.box_border);
                boxes[id].strokeWidth(2);
            }
        }
        if (typeof layerScene !== "undefined" && layerScene) layerScene.batchDraw();
    }

    function formatPanCoord(n) {
        return String(Math.round(n) || 0);
    }

    /* Screens on the canvas and the words in their text, for the status panel. */
    function visedTextWordCount(html) {
        if (!html) return 0;
        /* A space before each tag keeps "</p><p>" from joining two words. */
        var doc = new DOMParser().parseFromString(String(html).replace(/</g, " <"), "text/html");
        var text = doc.body ? doc.body.textContent : "";
        /* Older screens store their markup entity-encoded once more. */
        if (/<[a-z!\/]/i.test(text)) {
            doc = new DOMParser().parseFromString(text.replace(/</g, " <"), "text/html");
            text = doc.body ? doc.body.textContent : "";
        }
        var m = String(text).match(/\S+/g);
        return m ? m.length : 0;
    }

    function visedGraphStats() {
        var screens = 0;
        var words = 0;
        var empty = 0;
        for (var k in boxgroups) {
            if (!Object.prototype.hasOwnProperty.call(boxgroups, k) || !boxgroups[k] || boxgroups[k].deleted) continue;
            screens++;
            if (visedScreenEmpty(k)) empty++;
            if (k.substr(0, 4) === "box_" && currinfo['screens'] && currinfo['screens'][k.substr(4)]) {
                words += visedTextWordCount(currinfo['screens'][k.substr(4)]['text']);
            }
        }
        return { screens: screens, words: words, empty: empty };
    }

    function visedScreenEmpty(box) {
        var info = currinfo['screens'] && currinfo['screens'][box.substr(4)];
        return window.ChoosologyPanels.screenIsEmpty(info ? info['text'] : "");
    }

    /* Screens with nothing in them yet have grey cards, so they stand out as still to do. */
    function visedPaintEmptyScreens() {
        for (var k in boxgroups) {
            if (!Object.prototype.hasOwnProperty.call(boxgroups, k) || !boxgroups[k] || !boxes[k]) continue;
            var empty = visedScreenEmpty(k);
            boxes[k].fill(empty ? config.box_color_empty : config.box_color);
            if (boxgroups[k].stripe) boxgroups[k].stripe.fill(empty ? config.box_stripe_empty : config.box_stripe);
        }
        if (typeof layerScene !== "undefined" && layerScene) layerScene.batchDraw();
    }

    /* The toolbar offers a starting structure only while there is just the starting screen. */
    function visedRefreshStructurePicker(st) {
        var $wrap = $("#vised_structure");
        if (!$wrap.length) return;
        $wrap.prop("hidden", st.screens !== 1);
        $("#vised_preview").prop("hidden", st.screens === 1);
        var chosen = String($("#vised_structure_select").val() || "") !== "";
        $("#vised_structure_add").toggleClass("is-disabled", !chosen).attr("aria-disabled", chosen ? "false" : "true");
    }

    function visedApplyStructure() {
        var key = String($("#vised_structure_select").val() || "");
        var $btn = $("#vised_structure_add");
        if (!key || $btn.hasClass("is-disabled")) return;
        $btn.addClass("is-disabled").attr("aria-disabled", "true");
        $("#visedloader").show();
        $.ajax({
            type: "POST",
            url: choosologyUrl("ajax/applystructure.php"),
            contentType: "application/json; charset=utf-8",
            dataType: "json",
            data: JSON.stringify({ advid: parseInt(advid, 10) || 0, structure: key })
        }).done(function (res) {
            if (res && res.ok) {
                $("#vised_structure_select").val("");
                if (typeof showAlert === "function") {
                    showAlert(i18n.t("editor.structure.added", { added: res.added, endings: res.endings }), "success");
                }
                loadAdv(advid);
                return;
            }
            $("#visedloader").hide();
            if (typeof showAlert === "function") showAlert((res && res.error) ? res.error : i18n.t("editor.structure.error_failed"), "error");
            visedRefreshStats();
        }).fail(function () {
            $("#visedloader").hide();
            if (typeof showAlert === "function") showAlert(i18n.t("editor.structure.error_failed"), "error");
            visedRefreshStats();
        });
    }

    function visedRefreshStats() {
        visedPaintEmptyScreens();
        if (typeof statusStatsText === "undefined" || !statusStatsText) return;
        var st = visedGraphStats();
        visedRefreshStructurePicker(st);
        statusStatsText.text(i18n.t(st.empty ? "editor.graph.stats_empty" : "editor.graph.stats", { screens: st.screens, words: st.words, empty: st.empty }));
        layoutStatusPill();
    }
    window.visedRefreshStats = visedRefreshStats;

    /* The screen editor saved new text for one screen. */
    window.visedScreenTextSaved = function (sid, html) {
        if (currinfo['screens'] && currinfo['screens'][sid]) {
            currinfo['screens'][sid]['text'] = html;
        }
        visedRefreshStats();
    };

    /* ---- Hooks for the to-do panel (scripts/editor-todos.js) ---- */

    /* The experiment's screens on the graph (deleted ones left out), starting screen first. */
    window.visedTodoScreens = function () {
        var out = [];
        var screens = currinfo['screens'] || {};
        var begin = currinfo['adv'] ? String(currinfo['adv']['begin']) : "";
        var sid;
        for (sid in screens) {
            if (!Object.prototype.hasOwnProperty.call(screens, sid)) continue;
            var bg = boxgroups["box_" + sid];
            if (!bg || bg.deleted || !screens[sid] || screens[sid]["deleted"] == 1) continue;
            out.push({ id: parseInt(sid, 10), name: visedBoxTitle("box_" + sid), start: String(sid) === begin });
        }
        out.sort(function (a, b) { return (b.start - a.start) || (a.id - b.id); });
        return out;
    };

    /* A glow around one screen's card while its to-do is hovered (or briefly, after a jump). */
    var visedTodoHalo = null;
    window.visedHighlightScreen = function (sid, on) {
        if (visedTodoHalo) {
            visedTodoHalo.destroy();
            visedTodoHalo = null;
        }
        var name = "box_" + sid;
        var bg = boxgroups[name];
        if (on && bg && !bg.deleted && boxes[name]) {
            visedTodoHalo = new Konva.Rect({
                name: "todo_halo",
                x: -7,
                y: -7,
                width: (boxes[name].width() || VISED_CARD_W) + 14,
                height: (boxes[name].height() || 54) + 14,
                cornerRadius: 12,
                stroke: config.todo_halo || "#2a8bd6",
                strokeWidth: 4,
                shadowColor: config.todo_halo || "#2a8bd6",
                shadowBlur: 14,
                shadowOpacity: 0.85,
                listening: false
            });
            bg.add(visedTodoHalo);
            visedTodoHalo.moveToBottom();
        }
        if (typeof layerScene !== "undefined" && layerScene) layerScene.batchDraw();
        return !!visedTodoHalo;
    };

    /* The Lab guide points at the first screen (scripts/guide.js). */
    window.visedGlowStart = function (on) {
        return window.visedHighlightScreen(currinfo['adv'] && currinfo['adv']['begin'], on);
    };

    /* The part of the stage the author can see: the container clips the fixed-size stage. */
    function visedViewSize() {
        var el = document.getElementById("visedcontainer");
        var w = (el && el.clientWidth) || stage.width();
        var h = (el && el.clientHeight) || stage.height();
        return { w: Math.min(w, stage.width()), h: Math.min(h, stage.height()) };
    }

    /* Whether a screen's card is (at least partly) inside the visible graph. */
    window.visedScreenOnView = function (sid) {
        var bg = boxgroups["box_" + sid];
        if (!bg || typeof stage === "undefined" || typeof graphPan === "undefined") return false;
        var x = graphPan.x() + bg.x();
        var y = graphPan.y() + bg.y();
        var w = (boxes["box_" + sid] && boxes["box_" + sid].width()) || VISED_CARD_W;
        var h = (boxes["box_" + sid] && boxes["box_" + sid].height()) || 54;
        var view = visedViewSize();
        return x + w > 0 && x < view.w && y + h > 0 && y < view.h;
    };

    /* A to-do's screen, open to write in. */
    window.visedOpenScreen = function (sid) {
        var bg = boxgroups["box_" + sid];
        if (!bg || bg.deleted) return false;
        editScreen(bg);
        return true;
    };

    function visedPanToOrigin() {
        if (typeof graphPan === "undefined") return;
        var done = function () {
            graphPan.position({ x: 0, y: 0 });
            refreshPanReadout();
            if (typeof layerScene !== "undefined") layerScene.batchDraw();
        };
        if (Math.round(graphPan.x()) === 0 && Math.round(graphPan.y()) === 0) {
            done();
            return;
        }
        try {
            new Konva.Tween({
                node: graphPan,
                x: 0,
                y: 0,
                duration: 0.3,
                easing: Konva.Easings.EaseInOut,
                onUpdate: refreshPanReadout,
                onFinish: done
            }).play();
        } catch (err) {
            done();
        }
    }

    function refreshPanReadout() {
        if (typeof statusPanText === "undefined" || !statusPanText || typeof graphPan === "undefined") return;
        statusPanText.text("x " + formatPanCoord(graphPan.x()) + "  y " + formatPanCoord(graphPan.y()));
        refreshOffscreenArrows();
        if (layers['bg']) layers['bg'].batchDraw();
    }

    function refreshOffscreenArrows() {
        if (typeof offscreenArrows === "undefined" || !offscreenArrows || typeof stage === "undefined" || typeof graphPan === "undefined") return;
        offscreenArrows.destroyChildren();
        var vw = stage.width();
        var vh = stage.height();
        var cx = vw / 2;
        var cy = vh / 2;
        var nodes = [];
        var id;
        for (id in boxgroups) {
            var b = boxgroups[id];
            if (!b || b.deleted) continue;
            var bw = b.width() || VISED_CARD_W;
            var bh = b.height() || 54;
            var x = graphPan.x() + b.x();
            var y = graphPan.y() + b.y();
            if (x + bw >= 0 && x <= vw && y + bh >= 0 && y <= vh) continue;
            var nx = x + bw / 2;
            var ny = y + bh / 2;
            nodes.push({ x: nx, y: ny, ang: Math.atan2(ny - cy, nx - cx) });
        }
        nodes.sort(function (a, b) { return a.ang - b.ang; });
        var thresh = 22 * Math.PI / 180;
        var clusters = [];
        var n;
        for (n = 0; n < nodes.length; n++) {
            var last = clusters[clusters.length - 1];
            if (last && Math.abs(nodes[n].ang - last.ang) <= thresh) {
                last.items.push(nodes[n]);
                var sx = 0, sy = 0, k;
                for (k = 0; k < last.items.length; k++) {
                    sx += last.items[k].x;
                    sy += last.items[k].y;
                }
                last.ang = Math.atan2(sy / last.items.length - cy, sx / last.items.length - cx);
            } else {
                clusters.push({ ang: nodes[n].ang, items: [nodes[n]] });
            }
        }
        if (clusters.length > 1) {
            var first = clusters[0];
            var tail = clusters[clusters.length - 1];
            var wrap = Math.abs(first.ang - tail.ang);
            if (wrap > Math.PI) wrap = (Math.PI * 2) - wrap;
            if (wrap <= thresh) {
                first.items = tail.items.concat(first.items);
                clusters.pop();
                var sx2 = 0, sy2 = 0, k2;
                for (k2 = 0; k2 < first.items.length; k2++) {
                    sx2 += first.items[k2].x;
                    sy2 += first.items[k2].y;
                }
                first.ang = Math.atan2(sy2 / first.items.length - cy, sx2 / first.items.length - cx);
            }
        }
        var pad = 22;
        var c;
        for (c = 0; c < clusters.length; c++) {
            var ang = clusters[c].ang;
            var dx = Math.cos(ang);
            var dy = Math.sin(ang);
            var t = Infinity;
            if (dx > 0.0001) t = Math.min(t, (vw - pad - cx) / dx);
            if (dx < -0.0001) t = Math.min(t, (pad - cx) / dx);
            if (dy > 0.0001) t = Math.min(t, (vh - pad - cy) / dy);
            if (dy < -0.0001) t = Math.min(t, (pad - cy) / dy);
            if (!isFinite(t)) continue;
            var ax = cx + dx * t;
            var ay = cy + dy * t;
            if (typeof statusPillBg !== "undefined" && statusPillBg) {
                var pw = statusPillBg.width() + 18;
                var ph = statusPillBg.height() + 18;
                if (ax < pw && ay < ph) {
                    ay = ph + 8;
                }
            }
            offscreenArrows.add(new Konva.RegularPolygon({
                x: ax,
                y: ay,
                sides: 3,
                radius: 8,
                rotation: ang * 180 / Math.PI + 90,
                fill: "#d6a84f",
                stroke: "#576b55",
                strokeWidth: 1,
                listening: false,
                name: "offscreen_arrow"
            }));
        }
        if (layers['bg']) layers['bg'].batchDraw();
    }

    function measureStatusText(textNode) {
        var canvas = measureStatusText._canvas || (measureStatusText._canvas = document.createElement("canvas"));
        var ctx = canvas.getContext("2d");
        var size = textNode.fontSize() || 13;
        var style = textNode.fontStyle() || "normal";
        var family = textNode.fontFamily() || "Consolas, monospace";
        ctx.font = style + " " + size + "px " + family;
        var measured = Math.ceil(ctx.measureText(String(textNode.text() || "")).width);
        var konvaW = textNode.getTextWidth ? Math.ceil(textNode.getTextWidth()) : 0;
        return Math.max(measured, konvaW, 8);
    }

    function layoutStatusPill() {
        if (typeof statusPillText === "undefined" || !statusPillText) return;
        var textW = measureStatusText(statusPillText);
        statusPillText.width(textW);
        statusPillText.wrap("none");
        statusPillText.ellipsis(false);
        statusPillText.x(16);
        statusPillText.y(12);
        var sentenceBottom = 12 + statusPillText.height();
        var rightEdge = 16 + textW;
        if (modename === "normal") {
            statusCancel.hide();
        } else {
            statusCancel.show();
            statusCancel.x(rightEdge + 16);
            statusCancel.y(12);
            rightEdge = rightEdge + 16 + 72;
        }
        var lineTop = sentenceBottom + 8;
        if (typeof statusStatsText !== "undefined" && statusStatsText && statusStatsText.text()) {
            statusStatsText.x(16);
            statusStatsText.y(lineTop);
            statusStatsText.wrap("none");
            lineTop = lineTop + statusStatsText.height() + 4;
            rightEdge = Math.max(rightEdge, 16 + statusStatsText.getTextWidth());
        }
        /* Crosshair first, then the coordinates. */
        var panLeft = 16;
        if (typeof statusOrigin !== "undefined" && statusOrigin) {
            statusOrigin.x(16 + 8);
            statusOrigin.y(lineTop + statusPanText.height() / 2);
            panLeft = 16 + 22;
        }
        statusPanText.x(panLeft);
        statusPanText.y(lineTop);
        statusPanText.width(null);
        statusPanText.wrap("none");
        var width = Math.max(rightEdge, 16 + 168) + 16;
        var height = statusPanText.y() + statusPanText.height() + 12;
        statusPillBg.width(width);
        statusPillBg.height(Math.max(height, 58));
        if (layers['bg']) layers['bg'].batchDraw();
    }

    function refreshStatusPill() {
        if (typeof statusPillText === "undefined" || !statusPillText) return;
        var which = modename;
        statusPillText.text(statusPillCopy(which));
        var fill = "#fff8dc";
        var stroke = "#d6a84f";
        var ink = "#3a3a6a";
        if (which === "connect_to") {
            fill = "#e7f6ea";
            stroke = config.to_color;
            ink = "#145c28";
        } else if (which === "disconnect_from") {
            fill = "#fdecec";
            stroke = config.from_color;
            ink = "#7a2424";
        }
        statusPillText.fill(ink);
        statusPillBg.fill(fill);
        statusPillBg.stroke(stroke);
        if (typeof statusPanText !== "undefined" && statusPanText && typeof graphPan !== "undefined") {
            statusPanText.text("x " + formatPanCoord(graphPan.x()) + "  y " + formatPanCoord(graphPan.y()));
        }
        layoutStatusPill();
        applyModeOutline();
    }

    function switchTo(mn)
    {
        modename = mn;
        if(modes[modename]) mode = modes[modename];
        else 
        {
            alert("not a mode, sorry!");
            return false;
        }
        $('html').css("cursor", mode['cursor']);
        refreshStatusPill();
        return true;
    }
    
    function startConnect(box)
    {
        switchTo("connect_to");
        boxMouseout(box);
        closeMenu();
        stage.on("mouseup.connect", figureConnectToClick);
    }
    function startDisconnect(box)
    {
        switchTo("disconnect_from");
        boxMouseout(box);
        closeMenu();
        stage.on("mouseup.connect", figureDisconnectClick);
    }
    
    function figureConnectToClick(e)
    {
        var targ = e.target.id();
        //alert(targ);
        if (targ.substr(0,4) !== "box_") return false;
        // check that box isn't already in connto
        connectTo(menubox.name(), targ);
        //boxgroups[targ].on("mouseout", resetBox);
        stopmenuonce = 1;
        resetView();
    }
    
    function figureDisconnectClick(e)
    {
        var targ = e.target.id();
        //alert(targ);
        if (targ.substr(0,4) !== "box_") return false;
        // check that box isn't already in connto
        disconnectFrom(menubox.name(), targ);
        //boxgroups[targ].on("mouseout", resetBox);
        stopmenuonce = 1;
        resetView();
    }
    
    function connectTo(b1, b2)
    {
        if (b1 == b2) return false;
        if(connto[b1][b2]) 
        {
                showAlert(i18n.t("editor.graph.already_connected"), "warning");
                return false;
        }
        if(count(connto[b1]) >= 8) 
        {
            showAlert(i18n.t("editor.graph.too_many_connections"), "warning");
            return false;
        }
        
        connto[b1][b2] = [b2, i18n.escapeHtml(boxgroups[b2].title)];
        connfrom[b2][b1] = [b1, i18n.escapeHtml(boxgroups[b2].title)];
        updateConnectionDots(b1);
        updateConnectionDots(b2);
        lineOrPath(b1, b2);
        layers['lines'].draw();
        layers['boxes'].draw();
        visedSaveQuietly();
        if (currinfo['adv'] && b2 === "box_" + currinfo['adv']['begin']) {
            showAlert(i18n.t("editor.screen.back_to_start"), "warning");
        }
        return false;
        // add to connto/connfrom
        
    }
    
    function disconnectFrom(b1, b2)
    {
        if (b1 == b2) return false;
        var c = 0;
        if(!connto[b1][b2] && !connfrom[b1][b2]) 
        {
                //showAlert("These screens aren't connected!", "warning");
                return false;
        }
        var removed = [];
        if (connto[b1][b2]) removed.push(visedLinkRecord(b1, b2));
        if (connfrom[b1][b2]) removed.push(visedLinkRecord(b2, b1));
        visedPushUndo({ type: "unlink", links: removed });
        if(connto[b1][b2])
        {
            deleteLine(b1, b2);
        }
        if(connfrom[b1][b2])
        {
            deleteLine(b2,b1);
        }
        updateConnections(b1);
        updateConnections(b2);
        updateConnectionDots(b1);
        updateConnectionDots(b2);
        layers['lines'].draw();
        layers['boxes'].draw();
        visedSaveQuietly();
        return true;
        // add to connto/connfrom
        
    }
    // function to do everything necessary to destroy a particular connection. optional redrawing.
    function deleteLine(b1, b2, update)
    {
        
        if (connto[b1] && connto[b1][b2]) delete connto[b1][b2];
        //if(connto[b].length === 0) delete connto[b];
        //layers['lines'].remove(lines[b][bn]);
        if (lines[b1][b2])
        {
            lines[b1][b2].destroy();
            delete lines[b1][b2];
            
        }
        if (connfrom[b2] && connfrom[b2][b1]) delete connfrom[b2][b1];
        updateConnectionDots(b1);
        updateConnectionDots(b2);
        if(!update) return true;
        updateConnections(b1);
        updateConnections(b2);
        return true;
    }
    
    
    
    function resetBox(e)
    {
        //e.target.off("mouseout", resetBox);
        resetView();
    }
    
    function openMenu(box)
    {
        if(mode.nomenu == 1) return false;
        if(stopmenuonce == 1)
        {
            stopmenuonce = 0;
            return false;
        }
        box = boxgroups[box];
        menubox = box;
        box.setDraggable(false);
        var xmid = parseInt(box.x()+box.width()/2);
        var ymid = parseInt(box.y()+box.height()/2);
        var mg = layers['menu'];
        mg.x(xmid);
        mg.y(ymid);
        layers['menu'].scale({ x: 0.08, y: 0.08 });
        layers['menu'].opacity(0.15);
        layers['menu'].show();
        if (ringTween) {
            ringTween.destroy();
            ringTween = null;
        }
        ringTween = new Konva.Tween({
            node: layers['menu'],
            scaleX: 1,
            scaleY: 1,
            opacity: 1,
            duration: 0.22,
            easing: Konva.Easings.BackEaseOut
        });
        ringTween.play();
        if (typeof layerScene !== 'undefined' && layerScene) {
            layerScene.batchDraw();
        } else {
            stage.batchDraw();
        }
        //var d = new Date();
        menuup = 3;
        //d.getMilliseconds();
        //alert(xmid);
        visedMakeRoomForRing(xmid, ymid);
    }

    var visedRingTimer = null;

    /*
     * The ring is never under the status box, which steps aside while they'd overlap, nor cut off
     * at an edge: the graph slides to show all of it. Not at once: a second click on the card,
     * which opens the screen, has to find the card where it was.
     */
    function visedMakeRoomForRing(x, y)
    {
        var at = { x: graphPan.x() + x, y: graphPan.y() + y };
        var reach = VISED_RING_REACH;
        statusPill.visible(at.x - reach > statusPill.x() + statusPillBg.width() || at.y - reach > statusPill.y() + statusPillBg.height());
        layers['bg'].batchDraw();
        window.clearTimeout(visedRingTimer);
        visedRingTimer = window.setTimeout(function () {
            if (!menuup) return;
            var panel = document.getElementById("vised_todo_panel");
            var open = panel && !panel.hidden && panel.offsetWidth ? { w: panel.offsetWidth + 14, h: panel.offsetHeight + 14 } : null;
            var by = visedRingShift(graphPan.x() + x, graphPan.y() + y, visedViewSize(), open);
            if (!by.x && !by.y) return;
            new Konva.Tween({
                node: graphPan,
                x: graphPan.x() + by.x,
                y: graphPan.y() + by.y,
                duration: 0.25,
                easing: Konva.Easings.EaseInOut,
                onUpdate: refreshPanReadout,
                onFinish: function () { refreshPanReadout(); layerScene.batchDraw(); }
            }).play();
        }, 420);
    }
    
    function closeMenu()
    {
        if(menubox) menubox.setDraggable(true);
        window.clearTimeout(visedRingTimer);
        if (!statusPill.visible()) {
            statusPill.show();
            layers['bg'].batchDraw();
        }
        layers['menu'].hide();
        if (typeof layerScene !== 'undefined' && layerScene) {
            layerScene.batchDraw();
        } else {
            stage.batchDraw();
        }
       // alert(menuup);
        //menuup.setDraggable(true);
        menuup = false;
    }
    
    function resetView(tomode)
    {
        if(!tomode) tomode = "normal"
        closeMenu();
        for (var i in dirtyboxes)
        {
            boxMouseout(boxgroups[i]); 
            boxgroups[i].setDraggable(true);
        }
        dirtyboxes = [];
        switchTo(tomode);
        stage.off("mouseup.connect");
        
    }
    
    
    function boxMouseover(bg)
    {

        if(menuup && modename !== "connect_to") return false;
        layers['labels'].clearCache();
        //bg = e.target;
        boxid = bg.name();
        dirtyboxes[boxid] = 1;
        if(boxid.substr(-5,5) == "_text") boxid = boxid.slice(0,-5);
        //$(bg).css('cursor', 'move');
        boxes[boxid].stroke(config.box_border_highlight);
        //boxes[boxid].fill(config.box_color_highlight);
        boxes[boxid].fillPatternImage(config.box_bg_highlight);
        boxgroups[boxid].draw();
        //});   
        if(modename != "normal")
        {
            return false;
        }
        $('html').css("cursor", "pointer");
        
        //c.drawLayer(name);
        if(connto[boxid])
        {

            var toname = "";
            var linename = "";
            var thisline = "";
            var tocolor, tobg;
            for (var i in connto[boxid])
            {
                toname = connto[boxid][i][0];
                var tolink = visedLabelText(connto[boxid][i][1]);

                thisline = lines[boxid][toname];
                thisline.stroke(config.to_color);
                //boxes[toname].stroke(config.to_color).fill(config.to_box_color);
                var center = lineCenter(thisline);
                if(connto[toname][boxid])
                {
                    center[1]-=10;
                    tocolor = config.to_from_color;
                    tobg = config.to_from_box_bg;
                }
                else
                {
                    tocolor = config.to_color;
                    tobg = config.to_box_bg;
                }
                boxes[toname].stroke(tocolor).fillPatternImage(tobg);
                var label = protolabel.clone({
                    x: center[0],
                    y: center[1],
                    name: thisline.name(),
                    opacity: 1
                });
                label.getText().setText(tolink);
                
                 label.cache();
                 layers['labels'].add(label);
                 

                
            }
        }
        if(connfrom[boxid])
        {

            var fromname = "";
            var linename = "";
            var thisline = "";
            for (var i in connfrom[boxid])
            {
                fromname = connfrom[boxid][i][0];
                var fromlink = visedLabelText(connfrom[boxid][i][1]);

                thisline = lines[fromname][boxid];
                thisline.stroke(config.from_color);
                //boxes[fromname].stroke(config.from_color).fill(config.from_box_color);
                var center = lineCenter(thisline);
                if(connfrom[fromname][boxid])
                {
                    center[1]+=10;
                    fromcolor = config.to_from_color;
                    frombg = config.to_from_box_bg;
                }
                else
                {
                    fromcolor = config.from_color;
                    frombg = config.from_box_bg;
                }
                boxes[fromname].stroke(fromcolor).fillPatternImage(frombg);
                //boxgroups[fromname].draw();
                
                
                var label = protolabel.clone({
                    x: center[0],
                    y: center[1],
                    name: thisline.name(),
                    opacity: 1
                });
                label.getText().setText(fromlink);
                label.getTag().fill(config.from_box_color);
                label.getTag().stroke(config.from_color);
                 label.cache();
                 layers['labels'].add(label);
            }
        }
        layers['lines'].draw()
        layers['boxes'].draw()
       // layers['labels'].moveToTop();
        layers['labels'].draw();
        
    }
    
    function boxMouseout(bg)
    {
        if(menuup!==false && modename !== "connect_to") return false;
        
        //bg = e.target;
        boxid = bg.name();
        delete dirtyboxes[boxid];
        if(boxid.substr(-5,5) == "_text") boxid = boxid.slice(0,-5);
       // alert(boxid);
        //$(bg).css('cursor', 'default');
        boxes[boxid].stroke(modename !== "normal" && menubox && menubox.name() === boxid
            ? (modename === "connect_to" ? config.to_color : config.from_color)
            : config.box_border);
        boxes[boxid].strokeWidth(modename !== "normal" && menubox && menubox.name() === boxid ? 3 : 2);
        //boxes[boxid].fill(config.box_color);
        boxes[boxid].fillPatternImage(config.box_bg);
        boxgroups[boxid].draw();

            layers['labels'].destroyChildren();
            
        if(connto[boxid])
        {
            var toname = "";
            var linename = "";
            for (var i in connto[boxid])
            {
                toname = connto[boxid][i][0];
                lines[boxid][toname].stroke(config.std_color);
                //boxes[toname].stroke(config.box_border).fill(config.box_color);
                boxes[toname].stroke(config.box_border).fillPatternImage(config.box_bg);
                //boxgroups[toname].draw();
                
            }
        }
        if(connfrom[boxid])
        {
            var fromname = "";
            var linename = "";
            for (var i in connfrom[boxid])
            {
                fromname = connfrom[boxid][i][0];
                lines[fromname][boxid].stroke(config.std_color);
                //boxes[fromname].stroke(config.box_border).fill(config.box_color);
                boxes[fromname].stroke(config.box_border).fillPatternImage(config.box_bg);
                //boxgroups[fromname].draw();
            }
        }
        layers['lines'].draw();
        layers['boxes'].draw();
            layers['labels'].draw();
        applyModeOutline();
        if(modename == "connect_to")
        {
            return true;
        }
        $('html').css("cursor", "default");
        return true;
    }
    
    function lineCenter(thisline)
    {
       
        var lp = [];
        if(thisline.getAttr("lineorpath") == "line")
        {
            lp = thisline.points();
        }
        else
        {
            lp[0] = thisline.getAttr("xstart");
            lp[1] = thisline.getAttr("ystart");
            lp[2] = thisline.getAttr("xend");
            lp[3] = thisline.getAttr("yend");
        }
          //  centerx = parseInt((lp[0]+lp[2])/2) - 30;
          //  centery = parseInt((lp[1]+lp[3])/2) - 10;
        return findCenter(lp);
    }
    
    function findCenter(coords)
    {
        var centerx, centery;
        centerx = parseInt((coords[0]+coords[2])/2) - 30;
        centery = parseInt((coords[1]+coords[3])/2) - 10;
        return [centerx, centery];
    }

    
    function updateConnections(box1, snap)
    {
        if(!snap) snap = false;
        skip++;
        if (skip < 2) return false;
        skip = 0;
        
        if (!connto[box1] || !connfrom[box1])
        {
           return false;
        }
        for (var i in connto[box1])
        {
            //alert(i);
            lineOrPath(box1, i);
        }

        for (var i in connfrom[box1])
        {
            lineOrPath(i, box1);
        }
        layers['lines'].draw();
        layers['labels'].draw();
        
        //skip++;
        //if (skip < 10) return true;
        //skip = 0;
        //layers['lines'].draw();
        return true;
    }
    
    function lineOrPath(box1,box2,which)
    {
        
        box1 = boxgroups[box1];
        box2 = boxgroups[box2];
        //alert("lineorpath "+box1.name()+" "+box2.name());
        var b1x=parseInt(box1.x());
        var b2x=parseInt(box2.x());
        var b1w=parseInt(box1.width());
        if(b1x+b1w>=b2x+3) 
        {
            
            drawPath(box1, box2);
        }
        else
        {
            drawLine(box1, box2);
        }
    }
    
    
      function drawLine(box1,box2)
      {
        var r=[];
        r[0]=parseInt(box1.x())+box1.width(); // x1
        r[1]=parseInt(box1.y())+(box1.height()*.5); //y1
        r[2]=parseInt(box2.x())-1;          // x2
        r[3]=parseInt(box2.y())+(box2.height()*.5); // y2
        var linename = box1.name()+"to"+box2.name();
        var stroke = config.std_color;
        
        if(lines[box1.name()][box2.name()]) 
        {
            var thisl = lines[box1.name()][box2.name()];
            stroke = thisl.getAttr('stroke');
            if(thisl.getAttr('lineorpath')  == 'path') thisl.destroy();  // if it has svg data, we're switching from bezier to line; remove and draw a new one
            else
            {        
                thisl.points([r[0], r[1],r[2], r[3]]);
                    var newc = findCenter(r);
                    var tag = layers['labels'].find("."+thisl.name());
                    if(lines[box2.name()][box1.name()])
                    {
                        if(stroke == config.from_color) newc[1]+=10;     // offset tags if there are two 
                        else newc[1]-=10;  
                    }
                    tag = tag[0];
                    if(!tag) return;
                    tag.x(newc[0]);
                    tag.y(newc[1]);
                return;
            }
        }


        lines[box1.name()][box2.name()] = new Konva.Line({
            x: 0,
            y: 0,
          //  dash: [8,4],
            points: [r[0], r[1], r[2], r[3]],
            id: linename,
            name: linename,
            stroke: stroke,
            strokeWidth: 2,
            linecap: 'round',
            lineorpath: "line"
        });
        layers['lines'].add(lines[box1.name()][box2.name()]);
        
        //line.draw();
        
        //c.moveLayer(linename, 0);
        //return true;
        
      }
    
function drawPath(box1, box2)
{
    var b1 = box1;
    var b2 = box2;
    var b1x = parseInt(b1.x()),
        b1y = parseInt(b1.y()),
        b1w = parseInt(b1.width()),
        b1h = parseInt(b1.height()),
        b1n = b1.name(),
        b2x = parseInt(b2.x()),
        b2y = parseInt(b2.y()),
        b2w = parseInt(b2.width()),
        b2h = parseInt(b2.height()),
        b2n = b2.name();
    var stroke = config.std_color,
        diff=(b1x+b1w)-(b2x+3);
    var hdiff=diff*.5;
        if(hdiff>66) hdiff=66;
        //hdiff = parseInt(hdiff/2);
        if(b1y<b2y)
        {
            var newyc1 = b1y+b1h+hdiff;
            var newyc2 = b2y-hdiff;
        }
        else
        {
            var newyc1 = b1y-(hdiff);
            var newyc2 = b2y+b2h+(hdiff);
        }
    var hy = b1h*.5;
        
    var newxs = b1x+b1w,
        newys = b1y+hy,
        newxc1 = b1x+b1w+hdiff,
        newxc2 = b2x-hdiff,
        newxe = b2x-1,
        newye = b2y+hy;
        
    var newd="M"+newxs+","+newys+" C"+newxc1+","+newyc1+" "+newxc2+","+newyc2+" "+newxe+","+newye;
        
    var linename = b1n+"to"+b2n;
        //if(lines[b1n][b2n]) ;
        
        if(lines[b1n][b2n]) 
        {          
            stroke = lines[b1n][b2n].stroke();
            var thisl = lines[b1n][b2n];
            if(thisl.getAttr('lineorpath') == "line") thisl.destroy();  // if it has no control point, we're switching from line to bezier; remove and draw a new one
            else
            {
                thisl.data(newd);
                thisl.setAttr("xstart", newxs);
                thisl.setAttr("ystart", newys);
                thisl.setAttr("xend", newxe);
                thisl.setAttr("yend", newye);
                    var newc = findCenter([newxs, newys, newxe, newye]);
                    var tag = layers['labels'].find("."+thisl.name());
                    if(lines[b2n][b1n])
                    {
                        if(stroke == config.from_color) newc[1]+=10;    // offset tags if there are two 
                        else newc[1]-=10;    
                       
                    }
                    tag = tag[0];
                    if(!tag) return;
                    tag.x(newc[0]);
                    tag.y(newc[1]);
                return;
            }
        }

            
            lines[b1n][b2n] = new Konva.Path({
            x: 0,
            y: 0,
          //  dash: [8,4],
            data: newd,
            id: linename,
            name: linename,
            stroke: stroke,
            strokeWidth: 2,
            lineorpath: "path",
            xstart: newxs,
            ystart: newys,
            xend: newxe,
            yend: newye
        });
        layers['lines'].add(lines[b1n][b2n]);

}


    /*
     * Save connections and positions without rebuilding the graph. Connecting,
     * unlinking and dragging used to wait for the next new screen or delete
     * to be saved. A new screen still being placed saves itself (with a
     * reload, for its real id), so skip until it has.
     */
    var visedQuietTimer = null;
    function visedSaveQuietly(delay)
    {
        window.clearTimeout(visedQuietTimer);
        visedQuietTimer = window.setTimeout(visedSaveNow, delay || 0);
    }

    function visedSaveNow()
    {
        visedQuietTimer = null;
        for (var k in boxgroups) {
            if (Object.prototype.hasOwnProperty.call(boxgroups, k) && k.substr(0, 3) === "new") return;
        }
        if (window.choosologyTryDraft) {
            postTryDraft(false);
            return;
        }
        postGraph();
    }

    /* Leaving within the short wait after a drag: save now, while this graph is still the one loaded. */
    $(window).off("hashchange.visedquiet").on("hashchange.visedquiet", function () {
        if (!visedQuietTimer) return;
        window.clearTimeout(visedQuietTimer);
        visedSaveNow();
    });

    /*
     * Everything this visit left outside its own window: handlers on the document and the
     * drawing surface (Konva keeps every stage it isn't told to destroy). Called by
     * scripts/index.js when the editor's window is emptied, and by setup.js before a new stage.
     */
    window.visedTeardown = function ()
    {
        window.clearTimeout(visedQuietTimer);
        visedQuietTimer = null;
        graphWaiting = null;
        window.clearTimeout(visedRingTimer);
        window.visedGlowStart = null;
        visedCloseUndoSlip();
        $(window).off("hashchange.visedquiet hashchange.visedundoslip");
        $(document).off("keydown.visedmode change.visedstructure click.visedstructure click.visedundo keydown.visedundo click.visedbar keydown.advsettings .visedTodos");
        if (typeof stage !== "undefined" && stage) stage.destroy();
        window.visedTeardown = null;
    };

    /* ---- Snap to grid (toolbar checkbox; remembered in this browser) ---- */
    var VISED_SNAP_KEY = "choosology_vised_snap";
    var visedSnapOn = false;
    try { visedSnapOn = window.localStorage.getItem(VISED_SNAP_KEY) === "1"; } catch (e) { visedSnapOn = false; }
    $("#vised_snap").prop("checked", visedSnapOn).off("change.visedSnap").on("change.visedSnap", function () {
        visedSnapOn = this.checked;
        try { window.localStorage.setItem(VISED_SNAP_KEY, visedSnapOn ? "1" : "0"); } catch (e) { /* private mode */ }
    });

    /* ---- Undo for deleting a screen or removing a connection ---- */
    var visedUndoStack = [];
    /* The "Deleted…" message with its Undo button: withdrawn as soon as Undo would mean something else. */
    var visedUndoSlip = null;
    function visedCloseUndoSlip()
    {
        if (visedUndoSlip) visedUndoSlip.close();
        visedUndoSlip = null;
    }
    $(window).off("hashchange.visedundoslip").on("hashchange.visedundoslip", visedCloseUndoSlip);
    var VISED_UNDO_LIMIT = 30;

    function visedBoxLive(name)
    {
        return !!(boxgroups[name] && !boxgroups[name].deleted);
    }

    function visedBoxTitle(name)
    {
        var raw = (boxgroups[name] && boxgroups[name].title) ? String(boxgroups[name].title) : "screen";
        raw = raw.replace(/\s+/g, " ").trim() || "screen";
        return raw.length > 32 ? raw.slice(0, 31) + "\u2026" : raw;
    }

    function visedLinkRecord(from, to)
    {
        return {
            from: from,
            to: to,
            label: (connto[from] && connto[from][to]) ? connto[from][to][1] : "",
            index: connto[from] ? Object.keys(connto[from]).indexOf(to) : -1
        };
    }

    function visedDeleteRecord(bn)
    {
        var rec = {
            type: "delete",
            box: bn,
            title: boxgroups[bn].title,
            x: boxgroups[bn].x(),
            y: boxgroups[bn].y(),
            links: []
        };
        for (var to in connto[bn]) {
            if (Object.prototype.hasOwnProperty.call(connto[bn], to)) rec.links.push(visedLinkRecord(bn, to));
        }
        for (var from in connto) {
            if (from !== bn && connto[from] && connto[from][bn]) rec.links.push(visedLinkRecord(from, bn));
        }
        return rec;
    }

    function visedPushUndo(rec)
    {
        if (!rec || (rec.type === "unlink" && !rec.links.length)) return;
        visedCloseUndoSlip();
        rec.advid = String(advid);
        visedUndoStack.push(rec);
        if (visedUndoStack.length > VISED_UNDO_LIMIT) visedUndoStack.shift();
        visedRefreshUndo();
    }

    function visedUndoLabel(rec)
    {
        if (rec.type === "delete") {
            var t = String(rec.title || i18n.t("editor.graph.screen_word")).replace(/\s+/g, " ").trim() || i18n.t("editor.graph.screen_word");
            if (t.length > 32) t = t.slice(0, 31) + "\u2026";
            return i18n.t("editor.toolbar.undo_delete", { title: t });
        }
        if (rec.links.length) {
            return i18n.t("editor.toolbar.undo_unlink", { from: visedBoxTitle(rec.links[0].from), to: visedBoxTitle(rec.links[0].to) });
        }
        return i18n.t("editor.toolbar.undo");
    }

    function visedRefreshUndo()
    {
        var $b = $("#vised_undo");
        if (!$b.length) return;
        var rec = visedUndoStack.length ? visedUndoStack[visedUndoStack.length - 1] : null;
        var isMac = /Mac|iPhone|iPad/.test(navigator.platform || "");
        $b.toggleClass("is-disabled", !rec).attr("aria-disabled", rec ? "false" : "true");
        $b.attr("title", rec
            ? i18n.t("editor.toolbar.undo_label", { label: visedUndoLabel(rec), shortcut: (isMac ? "\u2318" : "Ctrl") + "+Z" })
            : i18n.t("editor.toolbar.undo_nothing"));
    }

    /* Put a connection back where it was in the list of choices. */
    function visedRestoreLink(link)
    {
        var from = link.from;
        var to = link.to;
        if (!visedBoxLive(from) || !visedBoxLive(to)) return false;
        if (!connto[from]) connto[from] = [];
        if (!connfrom[to]) connfrom[to] = [];
        if (connto[from][to]) return true;
        if (countConns(from) >= 8) return false;
        var keys = Object.keys(connto[from]);
        var at = (link.index >= 0 && link.index <= keys.length) ? link.index : keys.length;
        var rebuilt = [];
        for (var i = 0; i <= keys.length; i++) {
            if (i === at) rebuilt[to] = [to, link.label];
            if (i < keys.length) rebuilt[keys[i]] = connto[from][keys[i]];
        }
        connto[from] = rebuilt;
        connfrom[to][from] = [from, link.label];
        if (!lines[from]) lines[from] = [];
        lineOrPath(from, to);
        updateConnectionDots(from);
        updateConnectionDots(to);
        return true;
    }

    function visedUndo()
    {
        visedCloseUndoSlip();
        var rec = visedUndoStack.pop();
        visedRefreshUndo();
        if (!rec) return false;
        if (rec.advid !== String(advid)) {
            visedUndoStack = [];
            visedRefreshUndo();
            return false;
        }
        if (modename !== "normal" || menuup) resetView();
        var skipped = 0;
        if (rec.type === "delete") {
            var bn = rec.box;
            if (boxgroups[bn]) {
                boxgroups[bn].deleted = 0;
                boxgroups[bn].opacity(1);
            } else {
                makeRect(bn, rec.x, rec.y, rec.title);
            }
            if (!lines[bn]) lines[bn] = [];
            for (var i = 0; i < rec.links.length; i++) {
                if (!visedRestoreLink(rec.links[i])) skipped++;
            }
            layers['lines'].draw();
            layers['boxes'].draw();
            if (typeof refreshAllConnectionDots === "function") refreshAllConnectionDots();
            visedRefreshStats();
            /* The full save clears the deleted flag on the server, then reloads the graph. */
            saveAdventure();
            if (typeof showAlert === "function") {
                showAlert(skipped ? i18n.t("editor.graph.restored_partial", { title: visedBoxTitle(bn), skipped: skipped }) : i18n.t("editor.graph.restored", { title: visedBoxTitle(bn) }), skipped ? "warning" : "success");
            }
            return true;
        }
        for (var j = 0; j < rec.links.length; j++) {
            if (!visedRestoreLink(rec.links[j])) skipped++;
        }
        layers['lines'].draw();
        layers['boxes'].draw();
        visedSaveQuietly();
        if (typeof showAlert === "function") {
            showAlert(i18n.t(skipped ? "editor.graph.connection_not_restored" : "editor.graph.connection_restored"), skipped ? "warning" : "success");
        }
        return true;
    }

    function saveAdventure()
    {
        $("#visedloader").show();
        if (window.choosologyTryDraft) {
            postTryDraft(true);
            return;
        }
        postGraph().done(function () {
            /* Not when the author has left the editor meanwhile. */
            if ($("#visedcontainer").length) loadAdv(advid);
        }).fail(function () {
            $("#visedloader").hide();
        });
    }


// init
    $(document).ready(function(){
        var texWhiteCssUrl = choosologyUrl('images/tex-white.png');
        texOrange.onload = function() {
            $('#newswindow').css('background-image', 'url("' + texWhiteCssUrl + '")');
            if (typeof window.__konvaPatternImagesRedraw === 'function') window.__konvaPatternImagesRedraw();
        };
        $('#newswindow').css('background-image', 'url("' + texWhiteCssUrl + '")');

        $(document).off("keydown.visedmode").on("keydown.visedmode", function (e) {
            if (e.key !== "Escape" && e.keyCode !== 27) return;
            var tag = e.target && e.target.tagName;
            if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT") return;
            if (modename !== "normal" || menuup) {
                resetView();
            }
        });

      // $('#newswindow').css('background-image', 'url(images/tex-teal.png)');

        /*var patt = c.createPattern({
          source: $("#heximg")[0],
          repeat: 'repeat'
         // load: drawBack
        });*/
        
    loadAdv(advid);

    /* This experiment's to-dos, pinned to the corner (none for Try-it drafts). */
    if (window.ChoosologyEditorTodos) {
        window.ChoosologyEditorTodos.init(window.choosologyTryDraft ? 0 : advid);
    }

    visedRefreshUndo();
    $(document).off("change.visedstructure").on("change.visedstructure", "#vised_structure_select", function () {
        visedRefreshStats();
    });
    $(document).off("click.visedstructure").on("click.visedstructure", "#vised_structure_add", visedApplyStructure);
    $(document).off("click.visedundo").on("click.visedundo", "#vised_undo", function () {
        if (!visedUndo() && typeof showAlert === "function") {
            showAlert(i18n.t("editor.graph.nothing_to_undo"), "warning");
        }
    });
    /* Ctrl/Cmd+Z on the graph. Typing in the screen editor or a form keeps its own undo. */
    $(document).off("keydown.visedundo").on("keydown.visedundo", function (e) {
        if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey || (e.key !== "z" && e.key !== "Z")) return;
        if (!$("#vised_undo").length || !$("#vised_undo").is(":visible")) return;
        var t = e.target;
        var tag = t && t.tagName;
        if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT" || (t && t.isContentEditable)) return;
        if ($("#editscreenwindow").is(":visible") && $("#editorcontents").children().length) return;
        if ($("#advsettingswindow").hasClass("advsettings-open")) return;
        e.preventDefault();
        visedUndo();
    });

    $(document).off("click.visedbar").on("click.visedbar", "#vised_opensettings", function () {
        openAdvSettings();
    });
    $(document).on("click.visedbar", "#vised_try_save", function () {
        if (typeof showAlert === "function") showAlert(choosologyTryAccountMessage(), "info");
    });
    $(document).on("click.visedbar", "#vised_try_preview", function (e) {
        e.preventDefault();
        $("#visedloader").show();
        postTryDraft(false, function () {
            window.location.hash = "#/try/play";
        });
    });
    if (window.sessionStorage) {
        try {
            if (window.sessionStorage.getItem("choosologyOpenSettingsForAdvid") === String(advid)) {
                window.sessionStorage.removeItem("choosologyOpenSettingsForAdvid");
                openAdvSettings();
            }
        } catch (err) {
            /* Storage can be unavailable; manual settings button remains available. */
        }
    }
   // doStuff();
    // c.drawLayers();
    
    });

// c.drawBezier({
//  strokeStyle: '#000',
//  strokeWidth: 5,
 // x1: 25, y1: 50, // Start point
 // cx1: 175, cy1: 50, // Control point
 // cx2: 25, cy2: 150, // Control point
 // x2: 375, y2: 150 // Start/end point
//});
    