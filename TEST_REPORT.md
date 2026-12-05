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
## New run template
Date UTC | commit SHA | branch | PR | CI URL | commands | passed/failed/skipped | failures | environment | reviewer.
Record unavailable tests as NOT RUN, not PASS. Use isolated test data and never production credentials.

### T11 admin backend regression coverage

`tests/Feature/AdminOperationsTest.php` tests role boundaries, privacy exclusions, order pagination and stuck filtering, credit and expiry boundaries, and suspension reason validation, persistence and audit behavior using synthetic data and the test authentication provider. Existing suspension tests now submit reasons. Run `vendor/bin/phpunit` against isolated PostgreSQL and `node --test tests/js/*.test.mjs`; no live writes or live Supabase testing are part of this change.
