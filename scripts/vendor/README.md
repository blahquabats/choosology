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

Licenses: jQuery UI, Konva and MiniColors are MIT; jQuery Cycle is dual MIT/GPL. Each
minified file keeps its license banner.

Not vendored yet: TinyMCE 7.6.1 (loaded from cdnjs by `vised/vised.js`,
`vised/screeneditor.php` and `mystuff/account.php`).
