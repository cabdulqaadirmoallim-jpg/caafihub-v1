# CaafiHub V1 — Laravel 12 + PostgreSQL (API + web UI)

Port of the Flask + SQLite prototype. **Business rules, URLs (no `/api` prefix), JSON shapes and
error messages are unchanged.** This is a complete project: run `composer install` and go.

## Setup
```bash
composer install
cp .env.example .env
php artisan key:generate          # then set DB_* and CAAFIHUB_SECRET in .env
php artisan migrate
php artisan caafihub:create-admin you@example.com
php artisan serve
```
Requires PHP 8.2+ with `pdo_pgsql`, PostgreSQL 14+.

## Web UI (Blade + Alpine.js, Somali / English)
Open `/` after `php artisan serve`. One sign-up wizard and one dashboard per role; each page is a thin shell
that calls the same JSON API with the JWT (kept in `localStorage`) and redirects itself if the role doesn't match.

| Page | Who | What |
|---|---|---|
| `/register`, `/login` | everyone | 3-step sign-up (type → business → account), password strength meter, auto-login |
| `/customer` | customer | search retailers' listings, cart, checkout, orders. Rx items are locked (the API also refuses them) |
| `/retailer` | pharmacy | Buy (from wholesalers/distributors) · Sell (listings, batches) · Orders (buyer and seller side) |
| `/clinic` | clinic | Buy · Orders. A clinic **is a `retailer` organization** (same trade rules); `organizations.business_kind` ('pharmacy' \| 'clinic') is only a profile label chosen at sign-up |
| `/wholesaler` | wholesaler, distributor | Sell (listings, batches with shelf-life status) · Orders (confirm / ship / cancel). A Buy tab appears only if the trade map lets that type buy (V2) |
| `/admin` | admin | verify / suspend businesses, trade map switches, medicine catalog |

Business rules stay on the server. The UI only mirrors them as hints (disabled buttons, warnings) and shows the
server's own error messages, translated. Additive backend support: `GET /meta/org-types` (public),
`capabilities` in `GET /me`, `GET /admin/trade-relationships`, `business_kind` on register.
Businesses that are not verified yet see a "waiting for verification" screen instead of the trading tabs.

Notes: the display currency is `CAAFIHUB_CURRENCY` (default USD; prices are integer cents). Alpine.js is loaded from
the jsDelivr CDN (pinned 3.14.8, see `resources/views/layouts/base.blade.php`); to self-host, copy the file to
`public/assets/js/` and change that one `<script>` tag. There is no Node build step.

## Tests
Create a `caafihub_test` database (credentials in `phpunit.xml`), then `vendor/bin/phpunit`.
`tests/Feature/FlowTest.php` = the 9 Flask tests + legacy-password test + licence regression test; `tests/Feature/UiSupportTest.php` = clinic profile, capabilities, meta/admin reads, page shells.
UI logic: `composer test-js` (Node 20+, no install needed): cart/status rules, i18n parity and key coverage, server-message translations, HTML balance of every view.

## Layout
| Flask | Laravel |
|---|---|
| `schema.sql` | `database/migrations/2026_01_01_000000_create_caafihub_schema.php` |
| `@auth(admin=, verified=)` | `app/Http/Middleware/AuthJwt.php` (`auth.jwt`, `:admin`, `:verified`) |
| `ApiError`, `body()`, `to_int()` | `app/Support/{ApiError,Input}.php` |
| `can_trade/can_sell/shelf_cutoff` | `app/Services/Trade.php` |
| order placing / status / `order_dict` | `app/Services/OrderService.php` |
| routes | `routes/api.php` + 5 controllers |
| `flask create-admin` | `php artisan caafihub:create-admin` |
| (no UI in the prototype) | `resources/views/**`, `public/assets/{css,js}` |
| scrypt password hashes | `app/Support/LegacyScrypt.php` |

## Migrating existing Flask users
Flask passwords (`salt:hash`, scrypt) are accepted by `LegacyScrypt` (pure PHP, ~2 s, once per
account) and are replaced by a Laravel hash on first successful login. Set `CAAFIHUB_SECRET` to the
Flask value and issued JWTs stay valid. Data (users, stock, orders) must be copied separately
(e.g. `pgloader`); no live database was provided, so none was migrated.

## Platform differences (not business changes)
- SQLite `BEGIN IMMEDIATE` → `SELECT … FOR UPDATE` row locks + deadlock retry.
- `LIKE` → `ILIKE`; name ordering `COLLATE "C"`; `NULLS FIRST` on batch expiry (SQLite parity).
- 0/1 flags stay `smallint`, so JSON still returns `0/1`.
- JWT secret fallback derives from `APP_KEY` (PHP has no per-process secret).
- Raw SQL / query builder, no Eloquent models, to keep queries identical to the prototype.

## Prototype bug fixed
`str(None)` stored `"None"` as `license_no` for customers sending `license_no: null`, so the 2nd one
got `409`. Now stored as `NULL` (regression test included).

## Validation status
- ✅ CI (GitHub Actions) runs PHPUnit against PostgreSQL 16, `composer audit`, and the Node UI tests on every pull request and on `main`.
- ✅ The live deploy (Railway) serves `main`. Merge only when CI is green.
- ⚠️ Still manual: concurrency (two simultaneous orders on the last unit) and a click-through of each role in a real browser before each release.

## Security and operations
- **Login limits:** `POST /auth/login` allows 5 attempts per minute per email and 30 per minute per IP; `POST /auth/register` allows 10 per minute per IP.
  Over the limit the API returns `429 {"error":"Too many attempts. Try again later."}` with `Retry-After`.
  Change with `CAAFIHUB_LOGIN_PER_EMAIL`, `CAAFIHUB_LOGIN_PER_IP`, `CAAFIHUB_REGISTER_PER_IP`.
  Counters live in the `cache` table (`CACHE_STORE=database`, the default), so run `php artisan migrate` after deploying.
- **Proxies:** the app trusts `X-Forwarded-For` from any proxy (`trustProxies(at: '*')`) because it is only reachable through the host's edge proxy. Do not expose `php artisan serve` directly to the internet.
- **Admin audit log:** verifying/suspending a business, trade-map changes and new catalog medicines are recorded in `admin_audit_log`. Read the latest 200 with `GET /admin/audit-log` (admin only).
- **Delivery details:** every order must include `delivery_address` (5-300 characters) and `delivery_phone` (7-15 digits; optional `+`, single spaces or dashes). Buyer and seller both see them on the order.
- **Front-end:** Alpine.js 3.14.8 is served from `/assets/vendor` (official build, SHA-256 checked by a test). A Content-Security-Policy allows scripts, styles and API calls from this site only.
- **Dependencies:** `composer.lock` is committed, so local, CI and Railway installs use the same tested versions. Dependabot opens weekly update PRs for Composer packages and GitHub Actions.

## PostgreSQL (Docker)

```bash
docker compose up -d db          # Postgres 16 on 127.0.0.1:5432 (user/pass: postgres/postgres)
cp .env.example .env             # then set DB_USERNAME=postgres DB_PASSWORD=postgres DB_DATABASE=caafihub
composer install && php artisan key:generate
php artisan migrate
php artisan caafihub:create-admin   # see Console/Commands/CreateAdmin.php
composer test                       # PHPUnit uses the caafihub_test DB (phpunit.xml)
```

Without Docker, install PostgreSQL 14+ and create the two databases manually:
`CREATE DATABASE caafihub; CREATE DATABASE caafihub_test;`
The PHP `pdo_pgsql` extension is required.

## JWT secret

`firebase/php-jwt` 7.x (needed to avoid advisory PKSA-y2cr-5h3j-g3ys / CVE-2025-45769) rejects HS256 keys shorter than 32 bytes.
Set `CAAFIHUB_SECRET` to a random string of 32+ characters (e.g. `openssl rand -hex 32`). If you reuse the Flask secret and it is shorter, login will fail until you replace it (existing Flask tokens then stop working; users just log in again).
