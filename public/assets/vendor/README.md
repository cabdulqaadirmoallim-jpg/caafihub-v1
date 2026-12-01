# Vendored front-end assets (served from this origin; nothing is loaded from a CDN)

| File | What | Version / source |
|---|---|---|
| `alpine-3.14.8.min.js` | Alpine.js (CDN build) | Bundled with esbuild from github.com/alpinejs/alpine tag `v3.14.8` + `@vue/reactivity` 3.1.5 (github.com/vuejs/vue-next tag `v3.1.5`), flags `CDN=true`, `ALPINE_VERSION="3.14.8"`. MIT, see `ALPINE-LICENSE.md`. |
| `fonts/InterVariable.woff2` | Inter variable font | github.com/rsms/inter `docs/font-files/InterVariable.woff2`. SIL OFL 1.1, see `fonts/INTER-LICENSE.txt`. The UI turns on the `cv08` feature (serif capital I) so Somali words such as "Iibso" stay readable. |

To upgrade Alpine, rebuild from the new tag and rename the file; update the `<script>` tag in `resources/views/layouts/base.blade.php`
(the test `tests/js/static.test.mjs` checks that tag). The Content-Security-Policy (`app/Http/Middleware/SecurityHeaders.php`) only allows this origin.
