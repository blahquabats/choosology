/**
 * @jest-environment jsdom
 */
/* The to-do panel beside a screen's choices while it is being written (scripts/editor-todos.js attach / detach). */
const fs = require("fs");
const path = require("path");
const read = (f) => fs.readFileSync(path.join(__dirname, "../..", f), "utf8");
const strings = JSON.parse(read("lang/en/editor.json"));

describe("to-dos while writing a screen", () => {
  const el = (id) => document.getElementById(id);
  const panel = () => el("vised_todo_panel");
  const words = () => [...panel().querySelectorAll(".vised-todo-label span")].map((s) => s.textContent);
  let sent;
  const todos = [
    { id: 1, adv_id: 7, screen_id: 0, body: "whole", done: false },
    { id: 2, adv_id: 7, screen_id: 22, body: "roof", done: false, screen_name: "Roof" },
    { id: 3, adv_id: 7, screen_id: 11, body: "cellar", done: false, screen_name: "Cellar" },
    { id: 4, adv_id: 7, screen_id: 11, body: "cellar done", done: true, screen_name: "Cellar" },
  ];

  beforeEach(() => {
    window.eval(read("scripts/vendor/jquery-3.8.0/jquery.min.js"));
    const say = (k, p) => (strings[k] ? strings[k].message : k).replace(/\{(\w+)\}/g, (m, n) => (p && n in p ? p[n] : m));
    window.i18n = { t: say, th: say };
    window.visedTodoScreens = () => [{ id: 11, name: "Cellar", start: true }, { id: 22, name: "Roof" }];
    localStorage.clear();
    document.body.innerHTML = '<div id="editadvwindow"><div id="editscreenwindow"><div id="screened_todos"></div></div></div>';
    sent = [];
    window.$.ajax = (o) => {
      sent.push(JSON.parse(o.data));
      return window.$.Deferred().resolve({ ok: 1, todos });
    };
    window.eval(read("scripts/editor-todos.js"));
    window.ChoosologyEditorTodos.init(7);
  });

  test("it moves in with this screen picked and its own to-dos first, and goes back as it was", () => {
    expect(words()).toEqual(["whole", "roof", "cellar", "cellar done"]);
    el("vised_todo_screen").value = "22";
    window.ChoosologyEditorTodos.attach("11");
    expect(el("screened_todos").contains(panel())).toBe(true);
    expect(el("vised_todo_screen").value).toBe("11");
    expect(words()).toEqual(["cellar", "whole", "roof", "cellar done"]);
    expect([...panel().querySelectorAll(".vised-todo-screen")].map((s) => s.tagName + s.textContent)).toEqual(["SPANCellar", "SPANRoof", "SPANCellar"]);
    window.ChoosologyEditorTodos.detach();
    expect(panel().parentNode).toBe(el("editadvwindow"));
    expect(el("vised_todo_screen").value).toBe("22");
    expect(words()).toEqual(["whole", "roof", "cellar", "cellar done"]);
  });

  test("a new to-do goes to the screen, and the picker stays there", () => {
    window.ChoosologyEditorTodos.attach("11");
    el("vised_todo_input").value = "Fix the lamp";
    window.$("#vised_todo_form").trigger("submit");
    expect(sent.pop()).toMatchObject({ action: "add_todo", adv_id: 7, screen_id: 11, body: "Fix the lamp" });
    expect(el("vised_todo_screen").value).toBe("11");
  });

  test("hidden on the graph, it still shows beside the choices, and is hidden again after", () => {
    window.ChoosologyEditorTodos.setMode("hidden");
    expect(panel().hidden).toBe(true);
    window.ChoosologyEditorTodos.attach("11");
    expect(panel().hidden).toBe(false);
    window.ChoosologyEditorTodos.detach();
    expect(panel().hidden).toBe(true);
  });

  test("what is being typed survives the screen editor being drawn again", () => {
    window.ChoosologyEditorTodos.attach("11");
    el("vised_todo_input").value = "Half a tho";
    window.ChoosologyEditorTodos.detach(true);
    el("editscreenwindow").innerHTML = '<div id="screened_todos"></div>';
    window.ChoosologyEditorTodos.attach("11");
    expect(el("vised_todo_input").value).toBe("Half a tho");
    expect(el("screened_todos").contains(panel())).toBe(true);
  });

  test("Escape while editing a to-do stops there", () => {
    const heard = jest.fn();
    window.ChoosologyEditorTodos.attach("11");
    window.$(document).on("keydown.screeneditor", heard);
    panel().querySelector("[data-todo-edit]").click();
    el("vised_todo_input").dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true }));
    expect(heard).not.toHaveBeenCalled();
    expect(el("vised_todo_input").value).toBe("");
    expect(el("vised_todo_screen").value).toBe("11");
    window.$(document).off("keydown.screeneditor");
  });
});
