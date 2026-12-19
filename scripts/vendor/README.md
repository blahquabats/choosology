# Vendored libraries

Third-party front-end libraries, stored exactly as their publishers ship them so the site
never depends on a CDN at runtime. Each lives in a versioned folder; pages reference those
paths directly (the version in the path doubles as the cache buster).

`.gitattributes` marks this folder `-text`, so git never rewrites line endings and the
hashes below stay valid on every checkout. Check them with:

    cd scripts/vendor && openssl dgst -sha256 -binary <file> | base64

| File | Source | SHA-256 (base64) |
| --- | --- | --- |
| `jquery-3.8.0/jquery.min.js` | npm `jquery@3.8.0` `dist/jquery.min.js` (latest 3.x) | `Qsm+tn0R947bY3ltDZv7B00PwaILR61y/Lf7Dz3Gpv4=` |
| `jquery-migrate-3.6.0/jquery-migrate.min.js` | npm `jquery-migrate@3.6.0` `dist/jquery-migrate.min.js` (the production build: patches silently) | `b6QJwscsMNfiHEBzOcWkgCwzNGYNmx3F4+onUrtqS2I=` |
| `jquery-ui-1.14.2/jquery-ui.min.js` | npm `jquery-ui@1.14.2` `dist/jquery-ui.min.js` | `mblSWfbYzaq/f+4akyMhE6XELCou4jbkgPv+JQPER2M=` |
| `jquery-ui-1.14.2/themes/base/jquery-ui.min.css` | npm `jquery-ui@1.14.2` `dist/themes/base/jquery-ui.min.css` | `C7B7AU3MEY9emLq5TNqS5jCwucRksfw1oqzKdSp9r1c=` |
| `jquery-ui-1.14.2/themes/base/images/*` | the six `ui-icons_*.png` that CSS references, from `dist/themes/base/images/` of the same package | see the package listing at data.jsdelivr.com |
| `sammy-0.7.5/sammy.min.js` | Sammy.js 0.7.5 (github.com/quirkey/sammy), the minified build in the repo since the initial import; npm has only 0.7.6 | `s+djUAU0b+OJeNn2VrTXw087h7hw1wk9LZ50s7iM7vw=` |
| `jquery-dateformat-1.0.3/jquery-dateFormat.min.js` | npm `jquery-dateformat@1.0.3` `dist/jquery-dateFormat.min.js` (byte-identical to 1.0.2's) | `bO4fLiry+5H5zovUWX0jZHWOR70cnOqh54/wTLo6u0E=` |
| `konva-10.3.0/konva.min.js` | npm `konva@10.3.0` `konva.min.js` (via jsDelivr; matches its published hash) | `8X39mruMlZU/CYk8/vqvngm5IFAS9qLjl23JRsifbX0=` |
| `jquery.cycle-3.0.3/jquery.cycle.all.min.js` | https://cdnjs.cloudflare.com/ajax/libs/jquery.cycle/3.0.3/jquery.cycle.all.min.js (the file the site used before vendoring) | `hoZ4IJEICzE5WkO5BNpeld27HjOZrSOuz0IWD8MoKdM=` |
| `minicolors-2.1.12/jquery.minicolors.min.js`, `.css`, `.png` | MiniColors 2.1.12 (github.com/claviska/jquery-minicolors), in the repo since the initial import | — |

Licenses: jQuery, jQuery Migrate, jQuery UI, Sammy, jquery-dateFormat, Konva and MiniColors are MIT; jQuery Cycle is dual MIT/GPL; TinyMCE is
GPL-2.0-or-later. Each minified file keeps its license banner.

## jQuery 3 and Migrate

`index.php` loads jQuery, then jQuery Migrate, then the plugins. Migrate restores the few
older APIs that jQuery Cycle 3.0.3 and Sammy 0.7.5 still call (`$.expr[':']`, `$.isFunction`,
`.bind`, `.delegate`); our own scripts don't need it (`tests/Unit/JqueryCompatTest.php`
keeps them off removed APIs). To see Migrate's warnings while testing, swap in the
development build `jquery-migrate.js` from the same npm package: it logs each one to the
console as `JQMIGRATE: …`.

## TinyMCE 7.6.1 (slim)

`tinymce-7.6.1/` keeps the package's folder layout but only the files the editors
actually load (screen editor in `vised/screeneditor.php`, About text in
`mystuff/account.php`), about 1.4 MB instead of the full package. TinyMCE finds them
through `base_url` = `window.CHOOSOLOGY_TINYMCE_BASE` (set in `index.php`). To use
another plugin, copy `plugins/<name>/plugin.min.js` from the same version into
`tinymce-7.6.1/plugins/<name>/` and add its hash here. TinyMCE is GPL-2.0-or-later
(`license.md`); the editors set `license_key: "gpl"`.

Source: npm `tinymce@7.6.1` (fetched from cdnjs, hashes match the package listing at
data.jsdelivr.com).

| File under `tinymce-7.6.1/` | SHA-256 (base64) |
| --- | --- |
| `tinymce.min.js` | `BdJO1TGdVD5cXwGUttFmh3elpKK3vP1VFKA5B8ifyjo=` |
| `themes/silver/theme.min.js` | `0kg9w+rCxInBYja3prPPnCzFrs5gJH5tHefcHbeNT+Y=` |
| `models/dom/model.min.js` | `OJctl+VdW2UWDwXsUajlxzexTHxdNJ/TwKFlCA1LY3M=` |
| `icons/default/icons.min.js` | `xW7OXh/LTbtGx/i8c7UXjjnZw3N8AKMcP3btucv+WKs=` |
| `plugins/lists/plugin.min.js` | `dbEYUX/wCmt/sJIsUp6rMVZ4NWBAr/te+543rEEiSY0=` |
| `plugins/link/plugin.min.js` | `zMrZ4vn64UkGJqRvFWXPEeNNhsdbt2DuPwRAoTY50S8=` |
| `plugins/image/plugin.min.js` | `ODVLue4AluH/3bQcG8aUe27asCEMmy45HRNDNh3MTKk=` |
| `plugins/table/plugin.min.js` | `sUHc5ZBp0CvRxaYP2OG+Yb2XitiW9SYhb5oDsFBQRbc=` |
| `plugins/code/plugin.min.js` | `mBf+mEpFTD7fIpZY3HY4iW9tOxIipN/NPPWXOA7PsTE=` |
| `plugins/wordcount/plugin.min.js` | `dUc5975D3WWuo5IUNB77iDgd+dFmZo8BTYcqWiGLMeI=` |
| `plugins/autoresize/plugin.min.js` | `y8wIeQppYxrt+Ma4xq2Jzz58m0e9AxvN+s5dHEOi8a0=` |
| `skins/ui/oxide/skin.min.css` | `UjxOSEpInncLisHmJQUgQn07kGI2P3fI/Sy954fmVC8=` |
| `skins/ui/oxide/content.min.css` | `AyZD3ZB1ZU+L31/U2TLtNjnDiATcmFcrvnvHTGJ1d74=` |
| `skins/ui/oxide/content.inline.min.css` | `FEjbIcokBy8nR2FcxWfJ9mPx07PquofwIi/WP/PL99Q=` |
| `skins/content/default/content.min.css` | `JF9HWwf4vYuFqq5b1nB3oje/heUxhXNrsbwgkqyiszo=` |
| `license.md` | `L8047Owb7c8SyPx7bYdFNwKK42oDzp1OmiQ+qDcf5+o=` |
