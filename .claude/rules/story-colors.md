---
paths:
  - "font-options.php"
  - "view.php"
  - "lite/view.php"
  - "ajax/screenajax.php"
  - "vised/{screeneditor,advsettings}.php"
  - "scripts/editor-panels.js"
---

# Screen colours and "Automatic" text

- **Screen colours and "Automatic" text:** a screen's own `screenbgcolor` / `screenboxcolor` / border apply only when `use_defaults = 0` (`choosology_screen_own_colors()` in `font-options.php`); editor-made screens carry `use_defaults = 1`, so Experiment settings colours reach them. With no author colour ("Automatic"), text and choices keep the story's stored style colour unless it is unreadable on the panel (contrast < 3), then turn light on a dark panel or black on a light one (`choosology_readable_color()`, mirrored by `ChoosologyPanels.readableColor()`). "Panel" is the current screen's: Classic swaps `<style id='adv_play_type'>` (`choosology_adv_play_type_rules()`) on every screen change (`play_type` in `ajax/screenajax.php`), and Lite and the screen editor's preview get it from `choosology_adv_reading_presentation()`. The site's own words on a story panel (Classic side panel, choice cover and ending panel; Lite's story sheet) follow the same rule: `choosology_panel_text_css()` goes in the same `style` as the panel's background, on page load and in `ajax/screenajax.php` (`panel_text`), since a screen can change the panel. Text there should inherit; a box with its own light background needs its own dark text colour. A stored black title follows the panel too (`choosology_title_style_css()`).
