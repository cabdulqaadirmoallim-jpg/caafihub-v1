# CaafiHub React frontend (parallel migration)

React 19 + TypeScript + Tailwind CSS 4 + Vite, built **next to** the live Blade/Alpine UI.
The Blade UI stays live and is not removed until each React screen passes functionality, security and regression
tests, and the owner approves.

## How it fits

- **One set of business rules.** `public/assets/js/core.js` and `i18n.js` (cart, API client with session refresh,
  validation, Somali/English texts) are shared with the Blade UI. The Vite plugin in `vite.config.ts` loads them as
  `virtual:ch-core`; they are not copied. A change there is a change in both UIs, and `tests/js` keeps covering them.
- **Same session.** Same `localStorage` keys (`ch.token`, `ch.refresh`, `ch.lang`). Someone who logs in on a React
  screen lands on the existing Blade dashboard, and the reverse.
- **Same API.** Same-origin calls to the Laravel JSON API. The server stays the only authority for roles and business rules.
- **Isolated.** All React code lives in `frontend/`. The repo root has no `package.json`, so Railway's PHP build is
  unchanged. Nothing here is served in production yet.

## Run locally

```bash
php artisan serve                 # Laravel API on http://127.0.0.1:8000
cd frontend && npm ci && npm run dev   # http://localhost:5173/app/login (API calls proxied to Laravel)
```

`npm test` (Vitest), `npm run typecheck`, `npm run build` (output: `frontend/dist`, base path `/app/`).
CI job `react` runs all three on every PR.

## Migration plan

| Step | Screens | Blade source | Status |
|---|---|---|---|
| 1 | Scaffold, shared core, i18n, **Login** | `auth/login` | #20 |
| 2 | Register wizard | `auth/register` | #21 |
| 3 | Shop + cart + checkout (customer, pharmacy, clinic, supplier "Buy") | `partials/shop` | #22 |
| 4 | Orders + tracking + Order again | `partials/orders` | |
| 5 | Inventory (listings, batches) | `partials/inventory` | |
| 6 | Credit | `partials/credit` | |
| 7 | Admin (businesses, trade map, catalog) | `partials/admin` | |
| 8 | Serve `/app` from Laravel in production (build step on Railway), **inject `<meta name="ch-currency">`** (React reads the currency from it like Blade; without it, it shows USD), browser E2E per role | — | Needs owner approval |
| 9 | Switch the default routes to React; retire Blade screens one by one | — | Needs owner approval |

**Exit criteria per screen:** same API calls and payloads as the Blade screen; Somali and English; role and
permission behaviour unchanged (server-enforced); keyboard and screen-reader usable; Vitest tests; CI green.

**Migration gates** (carried over from ChatGPT's #19):
1. Inventory each Blade screen and its API response shapes in a parity matrix before porting it.
2. Review auth and session handling before changing anything. React calls the shared `core.js`; it does not reimplement token storage.
3. Validate prescription restrictions, seller verification, tenant isolation and server-side permissions on every
   ported screen. Do not add payment features the backend doesn't support.
4. Run the existing PHP/JS checks plus the React build and tests, then component and browser E2E tests on isolated staging.
   Owner approval is required before any routing or Railway change. Keep the Blade rollback path until React is accepted.

