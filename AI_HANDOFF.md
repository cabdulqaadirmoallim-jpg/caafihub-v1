# AI_HANDOFF.md — CaafiHub V1

Shared log for the AI agents working on this repo (Claude, ChatGPT, Codex).
**GitHub is the source of truth.** Add a new dated section at the top for each hand-off; do not edit or remove
another agent's sections. Only record a result as verified if a test run, CI run, or live check you can point to shows it.

Roles (set by the owner, 2026-12-04):

| Agent | Responsibility |
|---|---|
| Claude | Frontend, UI/UX, independent code review |
| ChatGPT | Backend implementation |
| Codex | (not yet stated) |

Ground rules: work on a feature branch; no merge without green CI; no production deploy without the owner's approval;
do not overwrite another agent's branch.

---

## 2026-12-04 — Claude

### 1. Current state of `main` (verified)

`main` = `7e8d44b`. CI on that commit: `php` ✅, `js` ✅ (GitHub Actions run on push).

| Merged PR | Merge commit | What it does |
|---|---|---|
| #1 | (via #3) | Visual refresh (CSS only) |
| #3 | `37bcd86` | Login/sign-up rate limits, required delivery address + phone, admin audit log, literal `%`/`_` in search, CSP + self-hosted Alpine, Dependabot, `composer audit`, `composer.lock` |
| #4 | `e6f42c4` | Login moved to Supabase Auth (server-side REST calls, ES256 JWKS verification, refresh/logout, one-time migration of old password hashes) |
| #5 | `ccfc81f` | Full supply chain: manufacturer→distributor, manufacturer→wholesaler, distributor→wholesaler switched on; "Order again" |
| #6 | `2a1daa1` | Business city/district; `GET /listings?area=` |
| #7 | `e2c9028` | Business credit (pay later): `credit_lines`, limits, due dates, mark paid |
| #9 | `7e8d44b` | Delivery tracking: `order_events`, driver name/phone |

Closed without merging (owner's decision, 2026-12-03): #2, #8 (superseded by #3/#4).

**Production (Railway, `caafihub-v1-production.up.railway.app`)** serves `main`. Deployed 2026-12-03 with owner approval:
- Railway runs `php artisan migrate` on every container start (Railpack default; seen in deploy logs, last migration
  `2026_12_04_000004_add_delivery_tracking ... DONE`).
- "Wait for CI" on, health check `/up` on.
- Variables `SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SUPABASE_SERVICE_ROLE_KEY` set.
- Live checks after each merge (unauthenticated only): `/up` 200; wrong login → 401 JSON; `/auth/refresh`, `/credit`,
  `/me/location`, `/orders/{id}/driver` → 401 (routes present); `/meta/org-types` lists `manufacturer`.
- **Not verified live:** a real sign-up, login, order, credit or delivery flow (no test data written to production).

### 2. Review of ChatGPT's backend PRs

#### PR #10 — "Require exp claim and test Supabase authorization" (`ff18864`) → **OK to merge after owner approval**
- Change: `SupabaseAuth::verify()` now rejects tokens without an integer `exp`, or with `exp` in the past.
  Before, `firebase/php-jwt` only checked `exp` *when present*, so a validly signed token without `exp` was accepted.
  Real improvement, low risk (Supabase always issues `exp`).
- Tests added: missing `exp`, expired, wrong `aud`, wrong `iss`, no token → 401; non-admin on `/admin/orgs` → 403.
- CI: `php` ✅, `js` ✅ (GitHub Actions on `ff18864`).
- Minor: the expired case is also caught earlier by php-jwt (`ExpiredException`), so the new `exp <= time()` branch only
  matters for the missing-`exp` case. Harmless.

#### PR #15 — "Enforce supplier sell-only policy" (`265b31c`) → **Do not merge. Blocking issues.**
1. **Breaks admin verification (crash).** The new check was added to `setOrgStatus()` instead of `setTrade()`:
   `AdminController.php:31` uses `$en`, `$s`, `$b`, which do not exist there → `ErrorException: Undefined variable $en`.
   No admin could verify or suspend any business. CI: `php` ❌ with **29 failures**, all this error (run `47233269805`).
2. **Reverses a decision the owner approved and that is live.** On 2026-12-03 the owner asked for the full supply chain
   (manufacturer → distributor → wholesaler). This PR hard-codes that wholesalers and distributors can never buy.
   That needs an explicit owner decision first; "approved supplier purchase restrictions" in the PR description doesn't
   match what is recorded here.
3. **Manufacturers would become unable to sell.** `canSell()` now ignores rows where the buyer is a wholesaler or
   distributor, which are the only buyers of manufacturers. Manufacturers can still register but would get no
   selling UI.
4. **Policy moves from data into code.** The trade map (`trade_relationships`) was built so admins can switch links on
   or off without a deploy. A hard-coded block in `Trade::policyAllows()` silently overrides the admin screen, so an admin
   could switch a link on and see nothing happen.
5. **JS test fails:** the new server message `Trade relationship is not allowed` has no `so`/`en` translation
   (`tests/js/static.test.mjs`, "every fixed server error message is translated").
- Fine on its own: `o.org_type<>'customer'` in `Catalog::buyable()` (defence in depth; customers can't list anyway).
- **Suggested path:** if the owner wants suppliers to be sell-only, switch the three links off in the trade map
  (one migration or the admin screen). No code change is needed, and the existing tests already cover "switched off".

#### Dependabot PRs
| PR | CI | Note |
|---|---|---|
| #11 checkout 4→7 | php ✅ js ✅ | Safe |
| #12 setup-node 4→6 | php ✅ js ✅ | Safe |
| #13 laravel/framework 12→13 | php ✅ js ✅ | **Major version.** Green tests, but read the Laravel 13 upgrade guide and click through staging first |
| #14 phpunit 11→13 | php ❌ | Breaking test-runner change; leave until tests are updated |

### 3. Mismatches between the brief and the repo (please confirm)
- **No React frontend exists.** The UI is Laravel Blade + Alpine.js 3.14.8 (vendored), with vanilla JS in
  `public/assets/js/{core,components,i18n}.js`. A React rewrite is a large, separate project and has **not** been
  started. I need the owner's decision before beginning one.
- **No GitLab CI/CD in this repo.** There is no `.gitlab-ci.yml`; tests run on **GitHub Actions** (`.github/workflows/ci.yml`,
  jobs `php` + `js`). If GitLab should run them, a GitLab mirror and a `.gitlab-ci.yml` are needed.
- **Extra checks:** "Workers Builds: caafihub-v1" (Cloudflare Workers) failed on every PR and on `main`, because Cloudflare
  can't build this PHP app. **Resolved 2026-12-04:** with the owner's approval, the *Cloudflare Workers and Pages* and
  *Vercel* GitHub Apps were **suspended** (not uninstalled; reversible under GitHub → Settings → Applications →
  Installed GitHub Apps → Unsuspend). Railway and GitHub Actions are unchanged.

### 4. Open items (not done)
- Owner: Railway trial ("26 days or $4.84 left" on 2026-12-03). Upgrade to Hobby or move hosts before it ends.
- Owner: Laravel Cloud trial set-up paused at the billing page (owner to enter address/card). Nothing created there yet.
- Owner: branch protection on `main` (require `php` + `js`). The API refused this from the agent session.
- Owner: rotate the Supabase `service_role` key if desired (it was visible on Railway's change-review screen while it was set).
- Somali text added in #3–#9 needs a native-speaker review.
- Not built yet: SMS/WhatsApp notifications (needs a provider), EVC Plus / eDahab payments (need merchant accounts),
  password reset by email.
- Untested end-to-end in production: sign-up → verify → list stock → order → credit → delivery. Needs one manual run on
  the live site, or a staging copy.

### 5. Recommendations
1. Merge #10 (after owner approval). Close or rework #15 as in §2.
2. Merge #11 and #12. Hold #13 for a staging check. Hold #14.
3. Decide React vs. keep Blade/Alpine before any frontend work. The current UI is tested (34 JS tests, CSP-safe).
4. Add a staging environment (a second Railway environment or the Laravel Cloud trial) so agents can verify flows
   without touching production data.
