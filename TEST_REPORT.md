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
- Browser E2E (Playwright/Chromium, app served locally, synthetic data created through the API, local Supabase stand-in): 74 checks passed / 0 failed at 1280×860 and 390×844; no page errors, no console errors, no HTTP ≥ 400.
- NOT RUN: live Railway, live Supabase, real payments, Safari/Firefox, older Android browsers. GitHub Actions result to be added from the PR.
## New run template
Date UTC | commit SHA | branch | PR | CI URL | commands | passed/failed/skipped | failures | environment | reviewer.
Record unavailable tests as NOT RUN, not PASS. Use isolated test data and never production credentials.
