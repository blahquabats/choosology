/**
 * Guards for the full-size experiment cards (author profiles) and their notes.
 */
const fs = require("fs");
const path = require("path");

describe("Full-size experiment cards", () => {
  test("buildadvflag.php places byline and publishing date in one row and separates Experiment notes header/body", () => {
    const src = fs.readFileSync(
      path.join(__dirname, "../../buildadvflag.php"),
      "utf8"
    );
    expect(src).toContain("slideinfo-byline-row");
    expect(src).toContain("slideinfo-byline");
    expect(src).toContain("slideinfo-date");
    expect(src).toContain("slideinfo--no-icon");
    expect(src).toContain("expnotes-header");
    expect(src).toContain("expnotes-body");
    expect(src).not.toContain("<b>Experiment&nbsp;notes:</b>");
  });

  test("choosology.css lays out the byline and the notes", () => {
    const css = fs.readFileSync(
      path.join(__dirname, "../../style/choosology.css"),
      "utf8"
    );
    expect(css).toMatch(
      /\.slideinfo-byline-row[\s\S]*?display:\s*flex;[\s\S]*?justify-content:\s*space-between;/
    );
    expect(css).toMatch(
      /\.slideinfo-date[\s\S]*?margin-left:\s*auto;[\s\S]*?text-align:\s*right;/
    );
    expect(css).toMatch(
      /\.expnotes[\s\S]*?text-transform:\s*uppercase;[\s\S]*?border:\s*1px solid #2874a6;/
    );
    expect(css).toMatch(
      /\.expnotes-body[\s\S]*?overflow:\s*visible;/
    );
  });
});
