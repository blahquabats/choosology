/** My Experiments' bookshelf (scripts/shelf.js): opening, arranging and deleting binders. */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");

/* id, title rank, color rank, edited rank, hand rank */
const binder = ([id, title, color, edited, hand]) =>
  `<button class="binder" data-id="${id}" data-title="B${id}" data-rank-title="${title}" data-rank-color="${color}" data-rank-edited="${edited}" data-rank-hand="${hand}"></button>`;
const folio = (id) =>
  `<article class="folio" data-folio="${id}" hidden><div class="folio-actions"><button data-delete></button></div>` +
  `<div class="folio-actions folio-confirm" hidden><button data-delete-yes></button><button data-delete-no></button></div></article>`;
const order = () => Array.from(document.querySelectorAll(".binder")).map((b) => +b.dataset.id);
const $1 = (s) => document.querySelector(s);
const sent = () => window.$.ajax.mock.calls.map((c) => [c[0].url, JSON.parse(c[0].data)]);
const key = (id, k) => $1(`.binder[data-id="${id}"]`).dispatchEvent(new window.KeyboardEvent("keydown", { key: k, bubbles: true }));

describe("the bookshelf", () => {
  beforeEach(() => {
    jest.useFakeTimers();
    document.body.innerHTML =
      '<div class="shelf-page" data-sort="edited"><div class="shelf-sorts" hidden>' +
      ["hand", "color", "title", "edited"].map((s) => `<button data-sort-by="${s}"></button>`).join("") +
      '</div><button class="shelf-organize"></button><section class="shelf-row">' +
      [[1, 2, 0, 0, 0], [2, 0, 1, 1, 1], [3, 1, 2, 2, 2]].map(binder).join("") + '<button class="binder-new"></button></section>' +
      '<section class="shelf-row">' + [[4, 4, 4, 3, 3], [5, 3, 3, 4, 4]].map(binder).join("") + "</section>" +
      '<p class="shelf-tip" hidden></p><p class="shelf-said"></p><p class="shelf-empty" hidden></p>' + [1, 2, 3, 4, 5].map(folio).join("") + "</div>";
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    require("./helpers/i18n")(["common", "editor"]);
    window.showAlert = jest.fn();
    window.choosologyUrlSafeGlobal = (u) => u;
    window.$.ajax = jest.fn(() => window.$.Deferred().resolve({ ok: 1 }));
    window.eval(read("scripts/shelf.js"));
    window.ChoosologyShelf.init();
    window.ChoosologyShelf.init(); /* a second copy of the page must not double the handlers */
  });
  afterEach(() => jest.useRealTimers());

  test("a spine opens its binder, except while organizing", () => {
    $1('.binder[data-id="4"]').click();
    expect($1('[data-folio="4"]').hidden).toBe(false);
    $1(".shelf-organize").click();
    $1('.binder[data-id="2"]').click();
    expect($1('[data-folio="4"]').hidden).toBe(false);
    expect($1('[data-folio="2"]').hidden).toBe(true);
  });

  test("sorting rearranges each shelf on its own and is saved", () => {
    $1(".shelf-organize").click();
    $1('[data-sort-by="title"]').click();
    expect(order()).toEqual([2, 3, 1, 5, 4]);
    expect($1(".shelf-row").lastElementChild.className).toBe("binder-new");
    jest.runAllTimers();
    expect(sent()).toEqual([["ajax/shelf.php", { sort: "title" }]]);
  });

  test("arrow keys move a binder within its shelf; the result is the hand-made order", () => {
    key(1, "ArrowRight");
    expect(order()).toEqual([1, 2, 3, 4, 5]);
    $1(".shelf-organize").click();
    key(1, "ArrowRight");
    key(1, "ArrowRight");
    key(1, "ArrowRight");
    expect(order()).toEqual([2, 3, 1, 4, 5]);
    jest.runAllTimers();
    expect(sent()).toEqual([["ajax/shelf.php", { sort: "hand", order: [2, 3, 1, 4, 5] }]]);
    $1('[data-sort-by="edited"]').click();
    expect(order()).toEqual([1, 2, 3, 4, 5]);
    $1('[data-sort-by="hand"]').click();
    expect(order()).toEqual([2, 3, 1, 4, 5]);
  });

  test("By hand, before anything was moved, starts from what is there", () => {
    $1('[data-sort-by="title"]').click();
    $1('[data-sort-by="hand"]').click();
    expect(order()).toEqual([2, 3, 1, 5, 4]);
  });

  test("deleting asks first, then opens the last edited binder left", () => {
    $1('.binder[data-id="1"]').click();
    $1('[data-folio="1"] [data-delete]').click();
    expect(window.$.ajax).not.toHaveBeenCalled();
    $1('[data-folio="1"] [data-delete-no]').click();
    expect($1('[data-folio="1"] .folio-confirm').hidden).toBe(true);
    $1('[data-folio="1"] [data-delete-yes]').click();
    expect(sent()).toEqual([["ajax/deleteadventure.php", { advid: "1" }]]);
    jest.runAllTimers();
    expect(order()).toEqual([2, 3, 4, 5]);
    expect($1('[data-folio="2"]').hidden).toBe(false);
  });
});
