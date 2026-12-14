# Vendored libraries

Third-party front-end libraries, stored exactly as their publishers ship them so the site
never depends on a CDN at runtime. Each lives in a versioned folder; pages reference those
paths directly (the version in the path doubles as the cache buster).

`.gitattributes` marks this folder `-text`, so git never rewrites line endings and the
hashes below stay valid on every checkout. Check them with:

    cd scripts/vendor && openssl dgst -sha256 -binary <file> | base64

| File | Source | SHA-256 (base64) |
| --- | --- | --- |
| `jquery-ui-1.10.4/jquery-ui.min.js` | https://code.jquery.com/ui/1.10.4/jquery-ui.min.js (identical to `cdn/ui/1.10.4/jquery-ui.min.js` in github.com/jquery/codeorigin.jquery.com) | `oTyWrNiP6Qftu4vs2g0RPCKr3g1a6QTlITNgoebxRc4=` |
| `jquery-ui-1.10.4/themes/base/jquery-ui.min.css` | npm `jquery-ui@1.10.4` `themes/base/minified/jquery-ui.min.css` (via jsDelivr) | `Ux+ngarnE7srgly8LkkRfVxxqZQ2UlI7oGJ/3ogm2so=` |
| `jquery-ui-1.10.4/themes/base/images/*` | `themes/base/images/` at tag 1.10.4 of github.com/jquery/jquery-ui (same bytes as the npm package) | see the package listing at data.jsdelivr.com |
| `konva-10.3.0/konva.min.js` | npm `konva@10.3.0` `konva.min.js` (via jsDelivr; matches its published hash) | `8X39mruMlZU/CYk8/vqvngm5IFAS9qLjl23JRsifbX0=` |
| `jquery.cycle-3.0.3/jquery.cycle.all.min.js` | https://cdnjs.cloudflare.com/ajax/libs/jquery.cycle/3.0.3/jquery.cycle.all.min.js (the file the site used before vendoring) | `hoZ4IJEICzE5WkO5BNpeld27HjOZrSOuz0IWD8MoKdM=` |
| `minicolors-2.1.12/jquery.minicolors.min.js`, `.css`, `.png` | MiniColors 2.1.12 (github.com/claviska/jquery-minicolors), in the repo since the initial import | — |

Licenses: jQuery UI, Konva and MiniColors are MIT; jQuery Cycle is dual MIT/GPL; TinyMCE is
GPL-2.0-or-later. Each minified file keeps its license banner.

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
