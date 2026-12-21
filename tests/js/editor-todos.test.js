/**
 * Per-experiment to-dos in the graph editor: a small panel pinned to the graph
 * with only this experiment's list, the full Clipboard with that list first,
 * or hidden (the toolbar button brings it back). Mini/hidden is remembered.
 */
const fs = require("fs");
const path = require("path");

const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8").replace(/\r\n/g, "\n");
const src = read("scripts/editor-todos.js");
const clip = read("scripts/clipboard.js");
const page = read("vised.php");
const vised = read("vised/vised.js");
const css = read("style/choosology.css");

function load() {
  const win = {};
  const jq = function () { return { off() { return this; }, on() { return this; } }; };
  new Function("window", "jQuery", src)(win, jq);
  return win.ChoosologyEditorTodos;
}

describe("Graph editor to-do panel", () => {
  const todos = load();

  test("only mini and hidden are remembered; anything else falls back to mini", () => {
    expect(todos.normalizeMode("hidden")).toBe("hidden");
    expect(todos.normalizeMode("mini")).toBe("mini");
    expect(todos.normalizeMode("full")).toBe("mini");
    expect(todos.normalizeMode(null)).toBe("mini");
    expect(todos.STORE_KEY).toBe("choosology_vised_todos");
  });

  test("the panel lists only this experiment's to-dos, open ones first", () => {
    const all = [
      { id: 1, adv_id: 7, body: "a", done: true },
      { id: 2, adv_id: 0, body: "general", done: false },
      { id: 3, adv_id: 7, body: "b", done: false },
      { id: 4, adv_id: 9, body: "other story", done: false },
    ];
    const mine = todos.listFor(all, 7);
    expect(mine.map((t) => t.id)).toEqual([3, 1]);
    expect(todos.openCount(mine)).toBe(1);
    expect(todos.listFor(all, 5)).toHaveLength(0);
  });

  test("the toolbar button, the panel's Clipboard and hide controls are wired", () => {
    expect(page).toContain("id='vised_todos'");
    expect(page).toContain("aria-controls='vised_todo_panel'");
    expect(page).toContain("editor.toolbar.todos");
    expect(page).toContain("scripts/editor-todos.js");
    expect(src).toContain("data-todos-full");
    expect(src).toContain("data-todos-hide");
    expect(src).toContain("window.ChoosologyClipboard.open({ contextAdv: state.adv })");
    expect(src).toContain('post("add_todo", { body: body, adv_id: state.adv })');
    expect(src).toContain("payload.context_adv = state.adv;");
  });

  test("Try-it drafts get no panel; vised.js starts it for each experiment", () => {
    expect(vised).toContain("window.ChoosologyEditorTodos.init(window.choosologyTryDraft ? 0 : advid);");
    expect(src).toContain("if (state.adv < 1) {");
  });

  test("the full Clipboard tells the panel when to-dos change", () => {
    expect(clip).toContain('$(document).trigger("choosology:todos", [res.todos]);');
    expect(src).toContain('"choosology:todos.visedTodos"');
  });

  test("the panel is pinned to the graph's corner and hides with the hidden attribute", () => {
    expect(css).toMatch(/\.vised-todos\s*\{[^}]*position:\s*absolute;[^}]*right:\s*14px;[^}]*bottom:\s*14px;/s);
    expect(css).toContain(".vised-todos[hidden]");
    expect(css).toMatch(/\.vised-toolbar \.vised-todo-button\s*\{[^}]*margin-left:\s*auto;/s);
  });
});

describe("Clipboard to-do lists", () => {
  test("lists are grouped by experiment, with a list picker and the editor's experiment first", () => {
    expect(clip).toContain("function renderTodoGroups(groups)");
    expect(clip).toContain('id="clip_todo_target"');
    expect(clip).toContain("var advId = parseInt($(\"#clip_todo_target\").val(), 10) || 0;");
    expect(clip).toContain("contextAdv = parseInt(opts.contextAdv, 10) || 0;");
    expect(clip).toContain('(contextAdv > 0 ? "" : todoSection)');
    expect(clip).toContain('office.clip.todo_group_current');
    expect(clip).toContain('office.clip.todo_open');
  });

  test("to-do text is escaped wherever it shows", () => {
    expect(clip).toContain('"<span>" + esc(t.body) + "</span></label>"');
    expect(src).toContain('"<span>" + esc(t.body) + "</span></label>"');
    expect(clip).toContain("esc(name)");
  });
});
