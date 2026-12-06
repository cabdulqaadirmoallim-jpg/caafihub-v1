# Test evidence register
## Verified historical baseline — 2026-12-03 UTC
Commit: 7e8d44b130ba771df4714196731a7a6ad26fcae4
GitHub Actions CI #32: https://github.com/cabdulqaadirmoallim-jpg/caafihub-v1/actions/runs/47207522745
- PHP job 144615689866: PHPUnit (PostgreSQL) passed, 59 tests / 853 assertions.
- JS job 144615690674: node --test tests/js/*.test.mjs, 34 passed / 0 failed.
- Dependency audit log: no security vulnerability advisories found.
- Total: 93 tests passed. This is historical evidence from logs, not a new run for these documentation changes.
## Not established by this run
Live Railway deployment, live Supabase auth, real payment gateways, full browser E2E, production security and regulatory compliance.
## Run — 2026-12-04 ~16:20 UTC | feat/claude-redesign | commits 8a652ff + review fixes | local (not CI) | Claude
- `node --test tests/js/*.test.mjs`: 37 passed / 0 failed.
- `vendor/bin/phpunit` (PostgreSQL 16, local): 60 tests, OK.
- Browser E2E (Playwright/Chromium, app served locally, synthetic data created through the API, local Supabase stand-in): 76 checks passed / 0 failed at 1280×860 and 390×844; no page errors, no console errors, no HTTP ≥ 400.
- NOT RUN: live Railway, live Supabase, real payments, Safari/Firefox, older Android browsers. GitHub Actions result to be added from the PR.
## Run — 2026-12-05 ~11:40 UTC | feat/claude-redesign + T11 UI, tested with #26 merged locally | Claude
- node --test: 39 passed / 0 failed. phpunit (PostgreSQL 16, with #26): 64 tests OK.
- Browser E2E (local, synthetic data, local Supabase stand-in): 108 checks passed / 0 failed at 1280×860 and 390×844, all three admin roles; no page/console errors, no HTTP ≥ 400.
- Without #26: admin pages degrade to a "needs the latest server update" message; suspend still works.
## Run — 2026-12-05 ~18:30 UTC | feat/claude-forgot-password (base 396c6ab) | local (CI on the PR) | Claude
- phpunit (PostgreSQL 16): OK (73 tests, 1022 assertions), incl. 9 new in tests/Feature/PasswordResetTest.php. node --test: 40 passed / 0 failed (1 new).
- Browser E2E (local, synthetic data, local Supabase stand-in extended with /recover, PUT /user, logout scope=global): 34 checks passed / 0 failed at 1280×860 and 390×844. Live Supabase email delivery: NOT RUN.
## Run — 2026-12-06 ~00:30 UTC | feat/claude-v1-ui-finance-rx-mfa (on #31 c8a3ec3) | local (CI on the PR) | Claude
- phpunit (PostgreSQL 16): OK (81 tests, 1137 assertions). node --test: 43 passed / 0 failed.
- Browser E2E (local, synthetic data, local Supabase stand-in with real TOTP codes): 88 checks passed / 0 failed at 1280×860 and 390×844, all switches off and then on (2FA required, prescriptions on, commission 250 bps); no page errors, no HTTP ≥ 500.
- Regression: the earlier browser suite (e2e.py) 108/108 on this branch with all switches off.
- New CI check: tests/Feature/FrontendApiContractTest.php — every API call in the page JavaScript matches a server route + method, and every API route is used by a page.
- NOT RUN: live Supabase 2FA, real mobile-money reconciliation, staging (owner chose local testing).
## Run — 2026-12-06 ~02:30 UTC | feat/claude-assistant (on #32) | local | Claude
- node 45 passed; phpunit 83 OK. Chat helper browser run (e2e_bot.py): 41/41 at 1280×860 and 390×844 (customer, pharmacy, wholesaler has none), no HTTP ≥ 400, no page errors.
## Run — 2026-12-06 ~08:30 UTC | feat/claude-fee-engine (base 22e6a95) | local (CI on the PR) | Claude
- phpunit: OK (92 tests). node: 46 passed. New: FeeEngineTest (7), FinanceApiTest updated for locked fees (+2), contract test covers all fee routes.
- Browser: fees 40/40 (cart quote, buyer/seller breakdown, Super Admin tab: change, validation, schedule + cancel, seller rate + preview, money panel); regression 108/108, chat helper 43/43, 2FA/money/prescriptions 88/88 (money amounts updated to locked fees). Laptop + phone, no HTTP >= 500.
## New run template
Date UTC | commit SHA | branch | PR | CI URL | commands | passed/failed/skipped | failures | environment | reviewer.
Record unavailable tests as NOT RUN, not PASS. Use isolated test data and never production credentials.

### T11 admin backend regression coverage

`tests/Feature/AdminOperationsTest.php` tests role boundaries, privacy exclusions, order pagination and stuck filtering, credit and expiry boundaries, and suspension reason validation, persistence and audit behavior using synthetic data and the test authentication provider. Existing suspension tests now submit reasons. Run `vendor/bin/phpunit` against isolated PostgreSQL and `node --test tests/js/*.test.mjs`; no live writes or live Supabase testing are part of this change.

## Run — 2026-12-06 UTC | fix/claude-fee-activation-price-lock (T16) | local (not CI) | Claude
- PHPUnit: 94 tests OK, 1346 assertions (PostgreSQL 16 local).
- JS: 46 pass (`node --test tests/js/*.test.mjs`).
- Browser (Playwright, fake Supabase): e2e_fees 52/52, e2e_v1 88/88, e2e 108/108, e2e_bot 43/43.
- Verified: fees OFF after migration; quote has no app fee while off; wrong confirmation word refused; activation by Super Admin only;
  fee change while cart open -> order not placed, new total shown; second press places exactly one order at the new total.
- NOT RUN: staging, live Supabase, live mobile money.
