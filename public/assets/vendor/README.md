# Vendored front-end assets (served from this origin; nothing is loaded from a CDN)

| File | What | Source |
|---|---|---|
| `alpine-3.14.8.min.js` | Alpine.js 3.14.8, official CDN build, unmodified | npm package `alpinejs@3.14.8`, file `dist/cdn.min.js`. SHA-256 (base64) `tgDjY9mdlURNtUrL+y3v/smueSqpmgkim82geOW1VkM=`, matching jsDelivr's published hash. MIT, see `ALPINE-LICENSE.md`. |

To upgrade: download the new `dist/cdn.min.js`, check its hash against
`https://data.jsdelivr.com/v1/packages/npm/alpinejs@<version>?structure=flat`, rename the file, and update the
`<script>` tag in `resources/views/layouts/base.blade.php` (checked by `tests/js/static.test.mjs`).
The Content-Security-Policy in `app/Http/Middleware/SecurityHeaders.php` only allows this origin.
