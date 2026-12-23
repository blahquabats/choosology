/**
 * Classic My Office hub — room layers, shop/inventory, hotspots, trophy room.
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
    shop: T("office.hotspot.shop_title"),
    inventory: T("office.room.inventory")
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

  function closeOverlay() {
    if (!$root) return;
    var $ov = $root.find("#ms_room_overlay");
    $ov.removeClass("ms-room-overlay--full").addClass("ms-room-overlay--hidden").attr("aria-hidden", "true");
    $root.find("#ms_room_panel_body").empty();
  }

  function openOverlay(title, htmlOrUrl, isUrl) {
    if (!$root) return;
    var $ov = $root.find("#ms_room_overlay");
    var $body = $root.find("#ms_room_panel_body");
    $root.find("#ms_room_overlay_title").text(title || T("office.room.panel"));
    $ov.removeClass("ms-room-overlay--hidden").attr("aria-hidden", "false");
    if (isUrl) {
      $body.html('<div class="ajaxloader"></div>');
      $body.load(htmlOrUrl, function (response, status) {
        if (status === "error") {
          $body.html("<p class='error'>" + window.i18n.th("office.room.panel_failed") + "</p>");
        }
      });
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

  /* The open tab in each list, kept while the page is open: "all", a décor slot or "trinket". */
  var openTab = { shop: "all", inventory: "all" };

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

  function showTab(mode, key, focus) {
    var $tabs = $root.find(".ms-room-tab");
    if (!$tabs.filter('[data-tab="' + key + '"]').length) key = "all";
    openTab[mode] = key;
    $tabs.each(function () {
      var on = $(this).attr("data-tab") === key;
      $(this).toggleClass("is-active", on).attr({ "aria-selected": on ? "true" : "false", tabindex: on ? "0" : "-1" });
      if (on) {
        $root.find("#ms_room_grid").attr("aria-labelledby", this.id);
        if (focus) this.focus();
      }
    });
    $root.find(".ms-room-tile").each(function () {
      this.hidden = key !== "all" && $(this).attr("data-tab") !== key;
    });
    markCutText();
  }

  /* Text cut to fit shows in full on hover. */
  function markCutText() {
    $root.find(".ms-room-tile-text").each(function () {
      if (this.scrollHeight > this.clientHeight + 1) this.title = $(this).find("strong").text() + "\n" + $(this).find(".ms-room-tile-blurb").text();
    });
  }

  function renderShopOrInventory(mode) {
    if (!state) {
      refreshState().done(function () {
        renderShopOrInventory(mode);
      });
      return;
    }
    var items = (state.catalog || []).filter(function (c) {
      if (mode === "shop") {
        return !!c.in_shop;
      }
      return !!c.owned;
    });
    var html = "";
    if (items.length) {
      html += '<div class="ms-room-tabs" role="tablist" data-tabs-for="' + mode + '" aria-label="' + $("<div>").text(T("office.tab.label")).html().replace(/"/g, "&quot;") + '">';
      itemTabs(items).forEach(function (tab) {
        html +=
          '<button type="button" class="ms-room-tab" role="tab" id="ms_room_tab_' + tab.key.replace(/\W/g, "_") + '" aria-controls="ms_room_grid" data-tab="' +
          tab.key.replace(/"/g, "&quot;") + '">' + $("<div>").text(tab.label).html() + "</button>";
      });
      html += "</div>";
    }
    html += '<div class="ms-room-grid" id="ms_room_grid"' + (items.length ? ' role="tabpanel"' : "") + ">";
    if (!items.length) {
      html +=
        mode === "shop"
          ? "<p class='ms-room-empty'>" + window.i18n.th("office.shop.empty") + "</p>"
          : "<p class='ms-room-empty'>" + window.i18n.th("office.inventory.empty") + "</p>";
    }
    items.forEach(function (item) {
      var owned = !!item.owned;
      var equipped =
        item.kind === "decor" &&
        state.layers &&
        state.layers[item.slot] &&
        state.layers[item.slot].item_key === item.item_key;
      html += '<div class="ms-room-tile' + (equipped ? " is-equipped" : "") + '" data-tab="' + itemTab(item).replace(/"/g, "&quot;") + '">';
      html +=
        '<div class="ms-room-tile-pic"><img class="ms-room-tile-img' + (item.kind === "trinket" ? " ms-room-tile-img--icon" : "") + '" src="' +
        String(item.thumb_url || item.asset_url).replace(/"/g, "&quot;") +
        '" alt="">';
      /* Requirement: free once reached (buying, when priced, skips it). On the picture, so it never stretches the tile. */
      if (mode === "shop" && !owned && item.req_label) {
        html +=
          '<span class="ms-room-tile-req">' +
          window.i18n.th(item.buyable ? "office.shop.or_free_at" : "office.shop.unlocks_at", { requirement: item.req_label, progress: item.req_progress || 0 }) +
          "</span>";
      }
      html += "</div>";
      /* Every tile is the same size: four lines of name and description, then the slot line (blank for trinkets). */
      html +=
        '<div class="ms-room-tile-meta"><div class="ms-room-tile-text"><strong>' +
        $("<div>").text(item.label).html() +
        '</strong><br><span class="ms-room-tile-blurb">' +
        $("<div>").text(item.blurb || "").html() +
        "</span></div>";
      html +=
        '<span class="ms-room-tile-slot">' +
        (item.kind === "decor" ? $("<div>").text(item.slot_label || item.slot || "").html() : "") +
        "</span>";
      html += "</div><div class='ms-room-tile-actions'>";
      if (mode === "shop" && owned && item.kind === "trinket") {
        html +=
          '<button type="button" class="ms-room-btn" data-display-key="' +
          String(item.item_key).replace(/"/g, "&quot;") +
          '">' + window.i18n.th("office.shop.display") + '</button>';
      } else if (mode === "shop") {
        if (!owned && !item.buyable) {
          html += '<span class="ms-room-tile-locked">' + window.i18n.th("office.shop.locked") + '</span>';
        } else if (owned) {
          html +=
            '<button type="button" class="ms-room-btn" data-equip-key="' +
            String(item.item_key).replace(/"/g, "&quot;") +
            '" data-equip-slot="' +
            String(item.slot || "").replace(/"/g, "&quot;") +
            '">' +
            window.i18n.th(equipped ? "office.shop.equipped" : "office.shop.equip") +
            "</button>";
        } else {
          html +=
            '<button type="button" class="ms-room-btn ms-room-btn--accent" data-buy-key="' +
            String(item.item_key).replace(/"/g, "&quot;") +
            '">' + window.i18n.th("office.shop.buy", { price: item.price || 0 }) +
            "</button>";
        }
      } else if (item.kind === "decor") {
        html +=
          '<button type="button" class="ms-room-btn" data-equip-key="' +
          String(item.item_key).replace(/"/g, "&quot;") +
          '" data-equip-slot="' +
          String(item.slot || "").replace(/"/g, "&quot;") +
          '">' +
          window.i18n.th(equipped ? "office.shop.equipped" : "office.shop.equip") +
          "</button>";
      } else {
        html +=
          '<button type="button" class="ms-room-btn" data-display-key="' +
          String(item.item_key).replace(/"/g, "&quot;") +
          '">' + window.i18n.th("office.shop.display") + '</button>';
      }
      html += "</div></div>";
    });
    html += "</div>";
    openOverlay(mode === "shop" ? HOTSPOT_TITLES.shop : HOTSPOT_TITLES.inventory, html, false);
    if (items.length) showTab(mode, openTab[mode]);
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
      if ($root.find("#ms_room_overlay").hasClass("ms-room-overlay--hidden") === false) {
        var title = $root.find("#ms_room_overlay_title").text();
        if (title === HOTSPOT_TITLES.inventory) {
          renderShopOrInventory("inventory");
        }
      }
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
    if (name === "shop") {
      closeTrophy();
      renderShopOrInventory("shop");
      return;
    }
    if (name === "inventory") {
      closeTrophy();
      renderShopOrInventory("inventory");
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
        showTab($(this).parent().attr("data-tabs-for"), $(this).attr("data-tab"));
        $root.find("#ms_room_panel_body").scrollTop(0);
      })
      .on("keydown.choosologyOffice", ".ms-room-tab", function (e) {
        var $tabs = $(this).parent().children();
        var i = $tabs.index(this);
        var to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: $tabs.length - 1 }[e.key];
        if (to === undefined) return;
        e.preventDefault();
        showTab($(this).parent().attr("data-tabs-for"), $tabs.eq((to + $tabs.length) % $tabs.length).attr("data-tab"), true);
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
      .on("click.choosologyOffice", "[data-buy-key]", function (e) {
        e.preventDefault();
        var key = $(this).attr("data-buy-key");
        post("buy", { item_key: key }).done(function (res) {
          if (!res || !res.ok) {
            window.showAlert((res && res.error) || T("office.room.buy_failed"), "error");
            return;
          }
          applyState(res.state);
          renderShopOrInventory("shop");
        });
      })
      .on("click.choosologyOffice", "[data-equip-key]", function (e) {
        e.preventDefault();
        var key = $(this).attr("data-equip-key");
        var slot = $(this).attr("data-equip-slot");
        post("equip_decor", { item_key: key, slot: slot }).done(function (res) {
          if (!res || !res.ok) {
            window.showAlert((res && res.error) || T("office.room.equip_failed"), "error");
            return;
          }
          applyState(res.state);
          var title = $root.find("#ms_room_overlay_title").text();
          if (title === HOTSPOT_TITLES.shop) renderShopOrInventory("shop");
          else if (title === HOTSPOT_TITLES.inventory) renderShopOrInventory("inventory");
        });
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
