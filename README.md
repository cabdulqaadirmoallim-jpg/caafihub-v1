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
- ✅ `php -l` on every file; `LegacyScrypt` checked against Python `hashlib.scrypt` vectors; `Input` helpers checked against Python semantics.
- ✅ UI: `node --test` (27 tests: cart/status/error/API logic, i18n so=en parity, all keys used by views exist, every server message translated, HTML balanced); pages' CSS checked in headless Chrome at desktop and mobile widths using the real stylesheet.
- ⚠️ **Not yet run:** `composer install`, migrations, PHPUnit, concurrency (two simultaneous orders), and the Alpine pages in a real browser against the live API — the build environment had no PostgreSQL, no network (Alpine CDN unreachable). Click through each role once before production.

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

## Authentication protection

`POST /auth/register` and `POST /auth/login` are rate-limited to five requests per minute per client IP (`throttle:5,1`). Configure Laravel trusted proxies correctly behind Railway or another reverse proxy; otherwise IP-based throttling may group users incorrectly or trust spoofed forwarded headers. The automated security suite includes a regression test for the sixth login attempt returning HTTP 429.
