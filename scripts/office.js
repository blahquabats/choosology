/**
 * Classic My Office hub — room layers, Furnishings (owned items and the shop), hotspots, trophy room.
 */
(function (window, $) {
  "use strict";

  var T = function (key, params) { return window.i18n.t(key, params); };
  var HOTSPOT_TITLES = {
    experiments: T("office.hotspot.experiments"),
    messages: T("office.hotspot.messages"),
    resources: T("office.hotspot.resources"),
    ledger: T("office.hotspot.ledger"),
    degrees: T("office.hotspot.degrees"),
    account: T("office.hotspot.account_title"),
    results: T("office.hotspot.results_title"),
    furnishings: T("office.room.furnishings")
  };

  var HOTSPOT_URLS = {
    experiments: "mystuff/experiments.php",
    messages: "mystuff/messages.php",
    resources: "mystuff/resources.php",
    ledger: "mystuff/ledger.php",
    degrees: "mystuff/degrees.php",
    account: "mystuff/account.php",
    results: "mystuff/results.php"
  };

  var state = null;
  var $root = null;
  var pendingHotspot = null;

  function apiUrl() {
    if (typeof window.choosologyUrl === "function") {
      return window.choosologyUrl("ajax/office.php");
    }
    return "/ajax/office.php";
  }

  function post(action, payload) {
    var body = $.extend({ action: action }, payload || {});
    return $.ajax({
      url: apiUrl(),
      method: "POST",
      contentType: "application/json; charset=utf-8",
      dataType: "json",
      data: JSON.stringify(body)
    });
  }

  function syncHeaderBalance(balanceHtml) {
    if (!balanceHtml) return;
    $(".msg-login-scrip-amt").html(balanceHtml);
    $("#ms_room_balance").html(balanceHtml);
  }

  function applyLayers(layers) {
    if (!$root || !layers) return;
    $root.find(".ms-room-layer[data-slot]").each(function () {
      var slot = $(this).attr("data-slot");
      var layer = layers[slot];
      var $img = $(this).find("img");
      if (layer && layer.asset_url) {
        $img.attr("src", layer.asset_url).attr("alt", layer.label || "");
      }
    });
  }

  function applyPedestals(pedestals) {
    if (!$root || !pedestals) return;
    pedestals.forEach(function (ped) {
      var $p = $root.find('.ms-room-pedestal[data-pedestal="' + ped.index + '"]');
      if (!$p.length) return;
      if (ped.item_key && ped.asset_url) {
        $p.addClass("is-filled").attr("title", ped.label || T("office.room.trinket"));
        $p.html(
          '<img src="' +
            String(ped.asset_url).replace(/"/g, "&quot;") +
            '" alt="' +
            String(ped.label || "").replace(/"/g, "&quot;") +
            '" draggable="false">'
        );
      } else {
        $p.removeClass("is-filled").attr("title", T("office.room.empty_pedestal"));
        $p.html('<span class="ms-room-pedestal-empty">+</span>');
      }
    });
  }

  function applyState(next) {
    if (!next || !next.ok) return;
    state = next;
    applyLayers(next.layers);
    applyPedestals(next.pedestals);
    syncHeaderBalance(next.balance_html);
    if (!$root.find("#ms_trophy_view").hasClass("ms-trophy-view--hidden")) {
      renderTrophyStrip();
    }
  }

  function refreshState() {
    return post("state").done(function (res) {
      applyState(res);
    });
  }

  /* The panel page being fetched. Only the latest one may fill the panel: a slow page must
     not land in a panel that has since been closed or opened on something else. */
  var loading = null;

  function stopLoading() {
    var old = loading;
    loading = null;
    if (old) old.abort();
  }

  function loadPanel($body, url, done) {
    $body.html('<div class="ajaxloader"></div>').scrollTop(0);
    var mine = $.ajax({ url: url, dataType: "html" });
    loading = mine;
    mine.done(function (html) {
      if (loading !== mine) return;
      loading = null;
      $body.html(html);
      if (done) done();
    }).fail(function () {
      if (loading !== mine) return;
      loading = null;
      $body.html("<p class='error'>" + window.i18n.th("office.room.panel_failed") + "</p>");
    });
  }

  function closeOverlay() {
    stopLoading();
    if (!$root) return;
    var $ov = $root.find("#ms_room_overlay");
    $ov.removeClass("ms-room-overlay--full").addClass("ms-room-overlay--hidden").attr("aria-hidden", "true");
    $root.find("#ms_room_panel_body").empty();
  }

  function openOverlay(title, htmlOrUrl, isUrl, done) {
    if (!$root) return;
    stopLoading();
    var $ov = $root.find("#ms_room_overlay");
    var $body = $root.find("#ms_room_panel_body");
    $root.find("#ms_room_overlay_title").text(title || T("office.room.panel"));
    $ov.removeClass("ms-room-overlay--hidden").attr("aria-hidden", "false");
    if (isUrl) {
      loadPanel($body, htmlOrUrl, done);
    } else {
      $body.html(htmlOrUrl);
    }
  }

  function closeTrophy() {
    if (!$root) return;
    $root.find("#ms_trophy_view").addClass("ms-trophy-view--hidden").attr("aria-hidden", "true");
    $root.find(".ms-room-stage-wrap, .ms-room-chrome").show();
  }

  function renderTrophyStrip() {
    if (!$root || !state) return;
    var $strip = $root.find("#ms_trophy_strip");
    var trinkets = state.trinkets || [];
    var bay = state.trophy_bay_url || "";
    if (bay) {
      $strip.css("background-image", "url('" + bay + "')");
    }
    var html = "";
    var placed = {};
    (state.pedestals || []).forEach(function (p) {
      if (p.item_key) placed[p.item_key] = p.index;
    });

    if (!trinkets.length) {
      html =
        '<div class="ms-trophy-bay ms-trophy-bay--empty"><p>' + window.i18n.th("office.trophy.empty") + '</p></div>';
    } else {
      trinkets.forEach(function (t, i) {
        var onDisplay = Object.prototype.hasOwnProperty.call(placed, t.item_key);
        html +=
          '<div class="ms-trophy-bay" data-item-key="' +
          String(t.item_key).replace(/"/g, "&quot;") +
          '">' +
          '<button type="button" class="ms-trophy-item' +
          (onDisplay ? " is-displayed" : "") +
          '" data-item-key="' +
          String(t.item_key).replace(/"/g, "&quot;") +
          '">' +
          '<img src="' +
          String(t.asset_url).replace(/"/g, "&quot;") +
          '" alt="">' +
          '<span class="ms-trophy-item-label">' +
          $("<div>").text(t.label || "").html() +
          "</span>" +
          (onDisplay
            ? '<span class="ms-trophy-item-badge">' + window.i18n.th("office.trophy.in_office") + '</span>'
            : '<span class="ms-trophy-item-badge ms-trophy-item-badge--action">' + window.i18n.th("office.trophy.display") + '</span>') +
          "</button></div>";
        if ((i + 1) % 3 === 0) {
          /* keep dense rhythm; bays are CSS flex children */
        }
      });
      /* Mild room-to-grow end bay */
      html +=
        '<div class="ms-trophy-bay ms-trophy-bay--grow" aria-hidden="true"><span>…</span></div>';
    }
    $strip.html(html);
  }

  function openTrophy() {
    if (!$root) return;
    closeOverlay();
    $root.find(".ms-room-stage-wrap, .ms-room-chrome").hide();
    $root.find("#ms_trophy_view").removeClass("ms-trophy-view--hidden").attr("aria-hidden", "false");
    var done = function () {
      renderTrophyStrip();
      var el = $root.find("#ms_trophy_scroll")[0];
      if (el) el.scrollLeft = 0;
    };
    if (!state) {
      refreshState().always(done);
    } else {
      done();
    }
  }

  /* The open Furnishings tab, kept while the page is open: "all", a décor slot or "trinket". */
  var openTab = "all";

  function esc(text) {
    return $("<div>").text(text == null ? "" : text).html().replace(/"/g, "&quot;");
  }

  function itemTab(item) {
    return item.kind === "trinket" ? "trinket" : String(item.slot || "");
  }

  /* "All", then one tab per slot that has items, in the room's slot order, then trinkets. */
  function itemTabs(items) {
    var labels = {};
    items.forEach(function (item) {
      labels[itemTab(item)] = item.kind === "trinket" ? T("office.tab.trinkets") : item.slot_label || item.slot || "";
    });
    var order = ((state && state.slots) || []).concat("trinket");
    Object.keys(labels).forEach(function (k) { if (order.indexOf(k) < 0) order.push(k); });
    return [{ key: "all", label: T("office.tab.all") }].concat(
      order.filter(function (k) { return k in labels; }).map(function (k) { return { key: k, label: labels[k] }; })
    );
  }

  function showTab(key, focus) {
    var $tabs = $root.find(".ms-room-tab");
    if (!$tabs.filter('[data-tab="' + key + '"]').length) key = "all";
    openTab = key;
    $tabs.each(function () {
      var on = $(this).attr("data-tab") === key;
      $(this).toggleClass("is-active", on).attr({ "aria-selected": on ? "true" : "false", tabindex: on ? "0" : "-1" });
      if (on) {
        $root.find("#ms_room_items").attr("aria-labelledby", this.id);
        if (focus) this.focus();
      }
    });
    $root.find(".ms-room-section").each(function () {
      var shown = 0;
      $(this).find(".ms-room-tile").each(function () {
        this.hidden = key !== "all" && $(this).attr("data-tab") !== key;
        if (!this.hidden) shown++;
      });
      $(this).find(".ms-room-section-count").text(shown);
      $(this).find(".ms-room-empty").prop("hidden", shown > 0);
    });
    /* Text cut to fit shows in full on hover. */
    $root.find(".ms-room-tile-text").each(function () {
      if (this.scrollHeight > this.clientHeight + 1) this.title = $(this).find("strong").text() + "\n" + $(this).find(".ms-room-tile-blurb").text();
    });
  }

  function isEquipped(item) {
    var layer = item.kind === "decor" && state.layers && state.layers[item.slot];
    return !!layer && layer.item_key === item.item_key;
  }

  /* Bring every tile's Equip / Equipped up to date in place (no redraw, so no flicker). */
  function paintEquipped() {
    var on = {};
    ((state && state.catalog) || []).forEach(function (item) { on[item.item_key] = isEquipped(item); });
    $root.find("[data-equip-key]").each(function () {
      var equipped = !!on[$(this).attr("data-equip-key")];
      $(this)
        .toggleClass("ms-room-btn--on", equipped)
        .attr("aria-disabled", equipped ? "true" : null)
        .text(T(equipped ? "office.shop.equipped" : "office.shop.equip"))
        .closest(".ms-room-tile").toggleClass("is-equipped", equipped);
    });
  }

  /*
   * Equipping shows at once and saves behind it. One save per slot at a time; if the member
   * picks something else meanwhile, the last pick is sent next. A refused save puts back
   * what the server last confirmed.
   */
  var saving = {};

  function showLayer(slot, layer) {
    state.layers = state.layers || {};
    state.layers[slot] = layer;
    applyLayers(state.layers);
    paintEquipped();
  }

  function equip(key, slot) {
    var item = ((state && state.catalog) || []).filter(function (c) { return c.item_key === key; })[0];
    if (!item || isEquipped(item)) return;
    var before = (state.layers && state.layers[slot]) || null;
    showLayer(slot, { item_key: key, label: item.label, asset_url: item.asset_url });
    if (saving[slot]) {
      saving[slot].want = key;
      return;
    }
    saving[slot] = { want: key, confirmed: before };
    saveEquip(slot);
  }

  function saveEquip(slot) {
    var job = saving[slot];
    var sent = job.want;
    function refused(res) {
      delete saving[slot];
      showLayer(slot, job.confirmed);
      window.showAlert((res && res.error) || T("office.room.equip_failed"), "error");
    }
    post("equip_decor", { item_key: sent, slot: slot }).fail(function () { refused(null); }).done(function (res) {
      if (!res || !res.ok) {
        refused(res);
        return;
      }
      if (job.want !== sent) {
        job.confirmed = (res.state && res.state.layers && res.state.layers[slot]) || job.confirmed;
        saveEquip(slot);
        return;
      }
      delete saving[slot];
      /* Other slots may still be saving: their answers will bring the full state. */
      if (!Object.keys(saving).length) {
        applyState(res.state);
        paintEquipped();
      }
    });
  }

  function tileHtml(item) {
    var owned = !!item.owned;
    var equipped = isEquipped(item);
    var key = esc(item.item_key);
    var html = '<div class="ms-room-tile' + (equipped ? " is-equipped" : "") + '" data-tab="' + esc(itemTab(item)) + '" data-item="' + key + '">';
    html +=
      '<div class="ms-room-tile-pic"><img class="ms-room-tile-img' + (item.kind === "trinket" ? " ms-room-tile-img--icon" : "") +
      '" src="' + esc(item.thumb_url || item.asset_url) + '" alt="">';
    /* Requirement: free once reached (buying, when priced, skips it). On the picture, so it never stretches the tile. */
    if (!owned && item.req_label) {
      html +=
        '<span class="ms-room-tile-req">' +
        window.i18n.th(item.buyable ? "office.shop.or_free_at" : "office.shop.unlocks_at", { requirement: item.req_label, progress: item.req_progress || 0 }) +
        "</span>";
    }
    html += "</div>";
    /* Every tile is the same size: four lines of name and description, then the slot line (blank for trinkets). */
    html +=
      '<div class="ms-room-tile-meta"><div class="ms-room-tile-text"><strong>' + esc(item.label) +
      '</strong><br><span class="ms-room-tile-blurb">' + esc(item.blurb) + "</span></div>" +
      '<span class="ms-room-tile-slot">' + (item.kind === "decor" ? esc(item.slot_label || item.slot) : "") + "</span></div>";
    html += '<div class="ms-room-tile-actions">';
    if (owned && item.kind === "trinket") {
      html += '<button type="button" class="ms-room-btn" data-display-key="' + key + '">' + window.i18n.th("office.shop.display") + "</button>";
    } else if (owned) {
      html +=
        '<button type="button" class="ms-room-btn' + (equipped ? ' ms-room-btn--on" aria-disabled="true' : "") +
        '" data-equip-key="' + key + '" data-equip-slot="' + esc(item.slot) + '">' +
        window.i18n.th(equipped ? "office.shop.equipped" : "office.shop.equip") + "</button>";
    } else if (item.buyable) {
      html +=
        '<button type="button" class="ms-room-btn ms-room-btn--accent" data-buy-key="' + key + '">' +
        window.i18n.th("office.shop.buy", { price: item.price || 0 }) + "</button>";
    } else {
      html += '<span class="ms-room-tile-locked">' + window.i18n.th("office.shop.locked") + "</span>";
    }
    return html + "</div></div>";
  }

  function sectionHtml(name, heading, empty, items) {
    return (
      '<section class="ms-room-section" data-section="' + name + '" aria-labelledby="ms_room_section_' + name + '">' +
      '<h4 class="ms-room-section-head" id="ms_room_section_' + name + '">' + heading + ' <span class="ms-room-section-count"></span></h4>' +
      '<div class="ms-room-grid">' + items.map(tileHtml).join("") + "</div>" +
      '<p class="ms-room-empty" hidden>' + empty + "</p></section>"
    );
  }

  function furnishingsOpen() {
    return !!$root && !$root.find("#ms_room_overlay").hasClass("ms-room-overlay--hidden") && $root.find("#ms_room_items").length > 0;
  }

  function findTile(key) {
    return $root.find(".ms-room-tile").filter(function () { return $(this).attr("data-item") === key; });
  }

  /* One list for everything: what the member owns, then what the shop still offers. */
  function renderFurnishings() {
    if (!state) {
      refreshState().done(renderFurnishings);
      return;
    }
    var owned = (state.catalog || []).filter(function (c) { return !!c.owned; });
    var available = (state.catalog || []).filter(function (c) { return !c.owned && !!c.in_shop; });
    var scroll = furnishingsOpen() ? $root.find("#ms_room_panel_body").scrollTop() : 0;
    var html = '<div class="ms-room-tabs" role="tablist" aria-label="' + esc(T("office.tab.label")) + '">';
    itemTabs(owned.concat(available)).forEach(function (tab) {
      html +=
        '<button type="button" class="ms-room-tab" role="tab" id="ms_room_tab_' + tab.key.replace(/\W/g, "_") +
        '" aria-controls="ms_room_items" data-tab="' + esc(tab.key) + '">' + esc(tab.label) + "</button>";
    });
    html +=
      '</div><div id="ms_room_items" role="tabpanel">' +
      sectionHtml("owned", window.i18n.th("office.shop.owned"), window.i18n.th("office.shop.owned_empty"), owned) +
      sectionHtml("available", window.i18n.th("office.shop.available"), window.i18n.th("office.shop.available_empty"), available) +
      "</div>";
    openOverlay(HOTSPOT_TITLES.furnishings, html, false);
    showTab(openTab);
    $root.find("#ms_room_panel_body").scrollTop(scroll);
  }

  /* Redraw after placing a trinket, keeping the keyboard on the same item. */
  function redrawFurnishings(key) {
    if (!furnishingsOpen()) return;
    renderFurnishings();
    var btn = findTile(key).find("button")[0];
    if (btn) btn.focus({ preventScroll: true });
  }

  function calmMotion() {
    return !Element.prototype.animate || (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  }

  /* A burst of pixel confetti from the middle of a tile. */
  function confetti(tile) {
    var panel = $root.find(".ms-room-overlay-panel")[0];
    if (!panel) return;
    var p = panel.getBoundingClientRect();
    var r = tile.getBoundingClientRect();
    var colors = ["#c4923a", "#2c7d8f", "#fffdf5", "#a9443e", "#2b7d4e"];
    for (var i = 0; i < 22; i++) {
      var bit = document.createElement("span");
      bit.className = "ms-room-confetti";
      bit.style.left = r.left - p.left + r.width / 2 + "px";
      bit.style.top = r.top - p.top + r.height / 3 + "px";
      bit.style.background = colors[i % colors.length];
      panel.appendChild(bit);
      var angle = (Math.PI * 2 * i) / 22 + Math.random() * 0.3;
      var reach = 70 + Math.random() * 70;
      var x = Math.cos(angle) * reach;
      var y = Math.sin(angle) * reach;
      bit.animate(
        [
          { transform: "translate(0, 0)", opacity: 1 },
          { transform: "translate(" + x + "px, " + y + "px)", opacity: 1, offset: 0.55 },
          { transform: "translate(" + x * 1.15 + "px, " + (y + 60) + "px)", opacity: 0 }
        ],
        { duration: 900 + Math.random() * 300, easing: "cubic-bezier(0.15, 0.7, 0.4, 1)", fill: "forwards" }
      ).onfinish = (function (el) { return function () { $(el).remove(); }; })(bit);
    }
  }

  /* Bought: the tile pops with confetti, then flies up to its place under Owned. */
  function celebrate(key, label) {
    window.showAlert(T("office.shop.bought", { item: label }), "success");
    var tile = findTile(key)[0];
    if (!furnishingsOpen() || !tile) return;
    var calm = calmMotion();

    function land() {
      /* Closed or redrawn in the meantime: nothing left to move. */
      if (!document.documentElement.contains(tile)) return;
      var from = tile.getBoundingClientRect();
      renderFurnishings();
      var next = findTile(key)[0];
      if (!next) return;
      var body = $root.find("#ms_room_panel_body")[0];
      var view = body.getBoundingClientRect();
      var top = view.top + $root.find(".ms-room-tabs").outerHeight() + 8;
      var to = next.getBoundingClientRect();
      if (to.top < top) body.scrollTop -= top - to.top;
      else if (to.bottom > view.bottom - 8) body.scrollTop += to.bottom - view.bottom + 8;
      to = next.getBoundingClientRect();
      $(next).addClass("is-new");
      var btn = $(next).find("button")[0];
      if (btn) btn.focus({ preventScroll: true });
      window.setTimeout(function () { $(next).removeClass("is-new"); }, 2600);
      if (calm) return;
      next.animate(
        [
          { transform: "translate(" + (from.left - to.left) + "px, " + (from.top - to.top) + "px) scale(1.06)" },
          { transform: "none" }
        ],
        { duration: 700, easing: "cubic-bezier(0.3, 0, 0.2, 1)" }
      );
    }

    if (calm) {
      land();
      return;
    }
    $(tile).addClass("is-bought");
    confetti(tile);
    tile.animate(
      [{ transform: "scale(1)" }, { transform: "scale(1.1) rotate(-1.5deg)" }, { transform: "scale(1.06)" }],
      { duration: 450, easing: "ease-out", fill: "forwards" }
    );
    window.setTimeout(land, 550);
  }

  function firstFreePedestal() {
    if (!state || !state.pedestals) return 0;
    for (var i = 0; i < state.pedestals.length; i++) {
      if (!state.pedestals[i].item_key) return i;
    }
    return -1;
  }

  function placeTrinketInteractive(itemKey) {
    if (!itemKey) return;
    var free = firstFreePedestal();
    var idx = free;
    if (idx < 0) {
      var choice = window.prompt(
        T("office.room.pedestals_full"),
        "1"
      );
      if (choice === null) return;
      idx = parseInt(choice, 10) - 1;
      if (isNaN(idx) || idx < 0 || idx > 2) {
        window.showAlert(T("office.room.choose_pedestal"), "warning");
        return;
      }
    }
    post("place_trinket", { pedestal_index: idx, item_key: itemKey }).done(function (res) {
      if (!res || !res.ok) {
        window.showAlert((res && res.error) || T("office.room.place_failed"), "error");
        return;
      }
      applyState(res.state);
      redrawFurnishings(itemKey);
    });
  }

  function openHotspot(rawName) {
    if (!rawName) return;
    var name = String(rawName).split("?")[0].split("/")[0];
    if (name === "office" || name === "") {
      closeOverlay();
      closeTrophy();
      return;
    }
    if (name === "trophy") {
      openTrophy();
      return;
    }
    /* "shop" and "inventory" were separate screens; old links still work. */
    if (name === "furnishings" || name === "shop" || name === "inventory") {
      closeTrophy();
      renderFurnishings();
      return;
    }
    var url = HOTSPOT_URLS[name];
    if (!url) {
      closeOverlay();
      closeTrophy();
      return;
    }
    closeTrophy();
    openOverlay(HOTSPOT_TITLES[name] || name, url, true);
    if (name === "results" && window.ChoosologyClipboard) {
      /* results_analyst awarded by results.php itself */
    }
  }

  function bind() {
    if (!$root || $root.data("officeBound")) return;
    $root.data("officeBound", 1);

    /* Namespace + off-before-on so remounts do not stack handlers. */
    $root
      .off(".choosologyOffice")
      .on("click.choosologyOffice", ".ms-room-tab", function () {
        showTab($(this).attr("data-tab"));
        $root.find("#ms_room_panel_body").scrollTop(0);
      })
      .on("keydown.choosologyOffice", ".ms-room-tab", function (e) {
        var $tabs = $(this).parent().children();
        var i = $tabs.index(this);
        var to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: $tabs.length - 1 }[e.key];
        if (to === undefined) return;
        e.preventDefault();
        showTab($tabs.eq((to + $tabs.length) % $tabs.length).attr("data-tab"), true);
      })
      .on("click.choosologyOffice", "[data-hotspot]", function (e) {
        e.preventDefault();
        openHotspot($(this).attr("data-hotspot"));
      })
      .on("click.choosologyOffice", "[data-office-panel]", function (e) {
        e.preventDefault();
        openHotspot($(this).attr("data-office-panel"));
      })
      .on("click.choosologyOffice", "[data-office-close]", function (e) {
        e.preventDefault();
        closeOverlay();
      })
      .on("click.choosologyOffice", "#ms_trophy_back", function (e) {
        e.preventDefault();
        closeTrophy();
      })
      .on("click.choosologyOffice", ".ms-room-pedestal", function (e) {
        e.preventDefault();
        var idx = parseInt($(this).attr("data-pedestal"), 10);
        if ($(this).hasClass("is-filled")) {
          if (!window.confirm(T("office.room.clear_pedestal"))) return;
          post("clear_trinket", { pedestal_index: idx }).done(function (res) {
            if (res && res.ok) applyState(res.state);
          });
        } else {
          openHotspot("trophy");
        }
      })
      .on("click.choosologyOffice", "[data-ledger-page]", function () {
        var to = parseInt($(this).attr("data-ledger-page"), 10) || 1;
        var dir = $(this).attr("data-ledger-dir");
        openOverlay(HOTSPOT_TITLES.ledger, HOTSPOT_URLS.ledger + "?page=" + to, true, function () {
          /* Keep the keyboard on the pager: the same button, or the other at either end. */
          var $b = $root.find("[data-ledger-page]");
          var btn = $b.filter('[data-ledger-dir="' + dir + '"]')[0] || $b[0];
          if (btn) btn.focus({ preventScroll: true });
        });
      })
      .on("click.choosologyOffice", "[data-buy-key]", function (e) {
        e.preventDefault();
        var $btn = $(this);
        var key = $btn.attr("data-buy-key");
        var label = $btn.closest(".ms-room-tile").find("strong").text();
        $btn.prop("disabled", true);
        post("buy", { item_key: key }).fail(function () {
          $btn.prop("disabled", false);
          window.showAlert(T("office.room.buy_failed"), "error");
        }).done(function (res) {
          if (!res || !res.ok) {
            $btn.prop("disabled", false);
            window.showAlert((res && res.error) || T("office.room.buy_failed"), "error");
            return;
          }
          applyState(res.state);
          celebrate(key, label);
        });
      })
      .on("click.choosologyOffice", "[data-equip-key]", function (e) {
        e.preventDefault();
        equip($(this).attr("data-equip-key"), $(this).attr("data-equip-slot"));
      })
      .on("click.choosologyOffice", "[data-display-key]", function (e) {
        e.preventDefault();
        placeTrinketInteractive($(this).attr("data-display-key"));
      })
      .on("click.choosologyOffice", ".ms-trophy-item", function (e) {
        e.preventDefault();
        placeTrinketInteractive($(this).attr("data-item-key"));
      });

    $(document)
      .off("keydown.choosologyOffice")
      .on("keydown.choosologyOffice", function (e) {
        if (e.key === "Escape" || e.keyCode === 27) {
          if ($(e.target).closest(".minicolors").length) {
            return;
          }
          if ($root && !$root.find("#ms_trophy_view").hasClass("ms-trophy-view--hidden")) {
            closeTrophy();
          } else {
            closeOverlay();
          }
        }
      });
  }

  function mount(el) {
    $root = el ? $(el) : $(".ms-room-page").first();
    if (!$root.length) {
      $root = $("#ms_room_page");
    }
    if (!$root.length) return;
    /* Allow remount after jQuery UI replaces panel HTML; drop prior handlers first. */
    $root.off(".choosologyOffice").removeData("officeBound");
    $(document).off("keydown.choosologyOffice");
    bind();
    refreshState().always(function () {
      var pending =
        pendingHotspot ||
        window.__choosologyOfficeHotspot ||
        null;
      pendingHotspot = null;
      window.__choosologyOfficeHotspot = null;
      if (pending && pending !== "office") {
        openHotspot(pending);
      }
    });
  }

  window.ChoosologyOffice = {
    mount: mount,
    openHotspot: openHotspot,
    closeOverlay: closeOverlay,
    setPendingHotspot: function (name) {
      pendingHotspot = name || null;
      window.__choosologyOfficeHotspot = pendingHotspot;
    },
    refresh: refreshState
  };
})(window, jQuery);
