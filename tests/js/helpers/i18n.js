/**
 * Loads scripts/i18n.js with the English catalogs, for tests of scripts that use window.i18n.
 * Usage: require("./helpers/i18n")(["editor", "common"]);
 */
const fs = require("fs");
const path = require("path");

module.exports = function loadI18n(namespaces) {
  const messages = {};
  (namespaces || []).forEach((ns) => {
    const raw = JSON.parse(fs.readFileSync(path.join(__dirname, "../../../lang/en", ns + ".json"), "utf8"));
    Object.keys(raw).filter((k) => k[0] !== "_").forEach((k) => {
      messages[k] = typeof raw[k] === "string" ? raw[k] : raw[k].message;
    });
  });
  window.CHOOSOLOGY_I18N = { locale: "en", messages };
  window.eval(fs.readFileSync(path.join(__dirname, "../../../scripts/i18n.js"), "utf8"));
  return window.i18n;
};
