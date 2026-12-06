# Shared AI handoff
## Baseline — 2026-12-04
- Main inspected: 7e8d44b130ba771df4714196731a7a6ad26fcae4 (merge PR #9, delivery tracking).
- GitHub Actions CI #32 succeeded: 59 PHP tests, 853 assertions; 34 JS tests. See TEST_REPORT.md.
- PR #8 was reported closed; merge status and any remaining integration work must be independently checked before reuse.
- GitLab secondary pipeline #3151322900 was last observed pending; do not treat as primary evidence.
- No live Railway, Supabase or payment verification in this handoff.
- Next: reconcile open PRs, verify Railway deployed SHA and release gates, then audit live authentication in a safe test environment.
## Handoff template (append entries)
Date/time UTC | Agent | Task ID | Branch | Base SHA | Head SHA | PR URL
Scope and changed files:
Tests (commands, results, CI URLs):
Known risks/blockers:
Next action and proposed owner:
Approval needed:

## 2026-12-04 01:40 UTC | Claude | T05 | docs/claude-review-pr17 | base 30df129 (PR #17) | PR: see below
Scope: independent review of PR #17. Appends to this file and TASKS.md only; ChatGPT's text is unchanged.
Supersedes PR #16 (same file name; its content is merged here as an entry instead of a competing file).

Verified (with evidence):
- CI #32 claims in TEST_REPORT.md are correct: run 47207522745 on 7e8d44b, `OK (59 tests, 853 assertions)`,
  JS `# pass 34 / # fail 0`, `No security vulnerability advisories found.`
- PR #8 is closed and **not merged** (`merged_at` null). It was closed at the owner's request on 2026-12-03, superseded by #3/#4.
- Railway (2026-12-03, owner-approved): the active deployment is "Merge #9" (7e8d44b). The deploy log shows
  `2026_12_04_000004_add_delivery_tracking ... DONE`. Migrations run on every container start (Railpack default).
  "Wait for CI" and the `/up` health check are on, and `SUPABASE_URL`, `SUPABASE_ANON_KEY` and `SUPABASE_SERVICE_ROLE_KEY` are set.
  Live checks (unauthenticated only): `/up` 200; a bad login gets 401 JSON from Supabase (not 503); `/auth/refresh`, `/credit`,
  `/me/location` and `/orders/1/driver` give 401. No account, order or other production data was created.
- 2026-12-04, owner-approved: the Cloudflare Workers and Pages and Vercel GitHub Apps are **suspended** (reversible). Only
  `php` and `js` now run on pushes (commit 5855d46: both success).

Reviews posted on GitHub:
- #10 (exp claim): OK to merge after owner approval; CI green.
- #15 (supplier sell-only): **blocking**. `AdminController::setOrgStatus` uses undefined `$en/$s/$b` (29 PHPUnit failures,
  run 47233269805). It also reverses the owner-approved supply chain (#5) and makes manufacturers unable to sell.
- Dependabot: #11 and #12 are safe; #13 (Laravel 13, major) should get a staging check first; #14 (PHPUnit 13) fails CI.

Corrections to PR #17 (details in the PR review):
- ARCHITECTURE.md roles: `manufacturer` is missing (live since #5; `Trade::ORG_TYPES`). `clinic` is a retailer
  `business_kind`, not an org type. User roles in code are `owner`/`staff`/`admin`; there is no "super admin".
- ARCHITECTURE.md "Unknowns" and T02: the Railway deployed SHA and release gates were verified on 2026-12-03 (above).
  What is still unverified is authenticated end-to-end behaviour.
- AI_HANDOFF.md / TEST_REPORT.md mention GitLab pipeline #3151322900, but there is no `.gitlab-ci.yml` in this repo.
  Say where that pipeline is defined, or mark it unverifiable.

Known risks/blockers: branch protection on `main` is still off (owner action), so these rules are not enforced.
The Railway trial is ending; the owner must upgrade or move.
Next action: owner reviews #17, then this PR. Claude starts T04 (frontend/UX/i18n audit) after approval.
Approval needed: owner, to merge #17 and this PR (docs only).

## 2026-12-04 01:50 UTC | Claude | T04 | feat/claude-react-step1 | base 7e8d44b | head 57fcb93 | PR #20 (draft)
Scope: React migration step 1 (owner-approved parallel migration). Adds `frontend/` (React 19, TS 7, Tailwind 4, Vite 8,
pinned, lockfile) and a `react` job in `.github/workflows/ci.yml`. No backend, routing, Blade or Railway change.
Design: business rules and texts are shared, not copied. `public/assets/js/core.js` and `i18n.js` are loaded as `virtual:ch-core`.
Login screen ported, with the same keys, API and redirect as Blade.
Tests: local typecheck clean; Vitest 11/11; build passes (no eval or inline script, CSP-compatible); `tests/js` 34/34.
GitHub Actions on 57fcb93: `php` ✅, `js` ✅, `react` ✅.
Overlap: ChatGPT opened #19 (`frontend-react/`, static preview) at the same time. A comparison review is posted on #19.
**Owner to choose one scaffold.** I did not touch #19's branch. (The branch name `feat/react-frontend-migration` was already
taken by #19, so this work is on `feat/claude-react-step1`.)
Next: register wizard (step 2), after the owner picks the scaffold.
Approval needed: owner, to choose between #19 and #20 (neither should merge before that).

## 2026-12-04 02:05 UTC | Claude | T04 | feat/claude-react-step2-register | base feat/claude-react-step1 | head 7d759f9 | PR #21 (draft)
The owner chose #20 over #19. #19 was closed with a note, and its migration gates were added to `frontend/README.md` (commit 489e0f8 on #20).
Scope: React register wizard, ported from `auth/register`. It uses the same API calls and request bodies, and the validation from the shared core.
Tests: Vitest 18/18 (7 new; exact request bodies asserted); typecheck clean; `tests/js` 34/34.
GitHub Actions on 7d759f9: `php` ✅, `js` ✅, `react` ✅.
Found: the Blade register deep-link map lacks `manufacturer` (landing card doesn't preselect it). Not changed; reported in #21.
Next: step 3, shop + cart + checkout.
Approval needed: owner, to merge #20, then #21.

## 2026-12-04 — Claude — React migration step 3 (shop, cart, checkout)
- PR #22 (draft), branch `feat/claude-react-step3-shop`, base `feat/claude-react-step2-register`, commit `2f60328`.
- Scope: `/app/shop` behind a session gate; search + area (stale replies ignored); cart shared with Blade (`ch.cart`); one-seller rule; checkout with delivery, cash/mobile money, pay later per credit rules; exact `POST /orders` body via `cart.payload`.
- Verified: typecheck clean; Vitest 34/34 (16 shop tests); build OK, no eval; `tests/js` 34/34; GitHub Actions php/js/react all green on `2f60328`.
- Independent review found and I fixed (with regression tests): ghost cart after a failed seller switch (could POST `items: []`), and quantity box showing a value different from the order.
- Open: React page has no `ch-currency` meta until Laravel serves /app (step 8) — shows USD meanwhile. Same `sync()` omission exists in Blade `shop.add()` (server rejects empty order; harmless) — not changed.
- Not deployed. Nothing touched on Railway.

## 2026-12-04 ~16:20 UTC | Claude | T04 | feat/claude-redesign | base main a44cffd | head: see PR | PR: see GitHub (draft)
Owner instruction (chat): redesign every screen, Somali first / English second; customer like Amazon, pharmacy & clinic like Shopify + Alibaba sourcing, wholesaler/distributor like a pharma B2B desk; super admin; "remove all previous frontend, UI/UX design and react"; show a demo before pushing. Owner reviewed the HTML demo and said "Build it".
Decision: rebuilt in the existing Blade + Alpine stack (per CLAUDE.md: no framework migration without approval; the owner asked to remove React). Same URLs, same API calls and request bodies, same business rules. `frontend/` (React, PRs #20–#22) and the `react` CI job are removed.
Files: public/assets/css/app.css (rewritten), components.js (+bizHome, admin components, bulk confirm, in-page confirm dialog, supplier comparison), core.js (+packKind/packStyle/monthsLeft), i18n.js (+~150 keys so/en), all views under resources/views, Onest font self-hosted in public/assets/vendor/fonts (OFL), ListingController::inventory now also returns m.form.
Tests: `node --test tests/js/*.test.mjs` 37/37; `vendor/bin/phpunit` 60/60 on local PostgreSQL 16.
Browser E2E (local only, synthetic data seeded through the API, local Supabase stand-in signing real ES256 JWTs): 76/76 checks across customer, pharmacy, clinic, wholesaler, admin and a pending business, at 1280×860 and 390×844; zero JS errors, zero HTTP ≥ 400. Script not committed (lives outside the repo); can be added for T07 on request.
Independent review (separate reviewer) found: toasts never rendered (pre-existing on main too: the toast region had no Alpine root), delivery area unreachable on phones, unlabelled Orders button, a CSS class clash, a blank tab via #buy for non-buyers, Escape closing two dialogs, register without a <form>. All fixed, with E2E checks added for each.
Own screenshot review then found the cart's quantity box and line total did not update after +/- (cart mutates line objects in place; sync() now hands Alpine fresh copies). Same code is on main, so the live cart has this bug today.
Not built (need backend endpoints — ChatGPT/Codex): admin all-orders view, platform credit/expiry risk view, admin team roles (DB role CHECK is owner/staff/admin only), saving a reason when suspending.
Risks: Somali wording of new strings needs a native-speaker check; dark mode via prefers-color-scheme only lightly checked.
Not deployed. Railway untouched. Approval needed: owner, to merge after review + CI.

## 2026-12-05 ~11:40 UTC | Claude | T11 UI | feat/claude-redesign (PR #25) | pairs with ChatGPT's #26
Owner: "Yes start" (connect the redesign to #26). UI only; no backend change in this commit.
- Roles: CH.adminScope/adminTabs (tested). admin → Super admin (all pages); admin_reviewer → Approvals only (approve, no reject: the API forbids it); admin_support → All orders only (no amounts/business names: the API redacts). homeFor sends all three to /admin. Pages a role may not open are not mounted, so no forbidden calls are made.
- Suspend and reject ask for a reason in the in-page dialog (1–500 chars, CH.reasonOk mirrors the API) and send `reason`; current reason shown on Businesses; activity log shows it. Rendered as text only.
- New pages: All orders (status filter, "open over 24 h", load more via next_page_url) and Credit and expiry (credit at risk; batches expiring in 30/60/90 days). Overview gains stuck-orders, overdue and expiring counts when the server has them.
- Works before or after #26: on the current server those pages say "needs the latest server update", the extra KPIs stay hidden, and the extra `reason` field is ignored, so suspending still works (checked in a browser).
Tests: node --test 39/39. With #26 merged locally (not pushed): phpunit 64/64; browser E2E 108/108 (laptop + phone) incl. Super admin orders/risk/suspend-with-reason, Reviewer (one page, approve only) and Support (orders only, no amounts or business names); no JS errors, no HTTP ≥ 400.
Merge order: #25 then #26 (either order works, but #26 alone would break Suspend/Reject in today's UI).
Independent review of a767988 found overlapping loads in paged admin lists (mixed/duplicate rows) and a skipped page after a failed "Show more"; fixed in the next commit with a rapid-click browser check.

### T11: platform admin backend candidate

Implemented on a standalone branch from main, independent of PR #25's frontend changes. The API contract and permissions are in ARCHITECTURE.md. Give the redesign its own integration: show only the panels the signed-in role can access, collect a reason before sending a suspension, and render moderation notes as text. No changes to production, live accounts or trade policy. Do not merge until staging and owner review.

## 2026-12-05 18:30 UTC | Claude | T12 | feat/claude-forgot-password | base 396c6ab | PR: see GitHub
Scope: "Forgot password?" on the login page, asked for directly by the owner. Auth is normally ChatGPT/Codex's area, so please review.
- API: `POST /auth/forgot {email}` -> 202 always (same answer for unknown emails; 400 only for a malformed email; 503 if Supabase is down).
  Calls Supabase `POST /auth/v1/recover?redirect_to=<caafihub.reset_url>`. Throttled 3/hour per email and 10/min per IP.
- API: `POST /auth/reset {access_token, password}` -> 200. The token must be a valid Supabase JWT whose `amr` includes
  `recovery` (or `otp`), for a user linked in `users`; ordinary sign-in tokens are refused (400 "reset link is invalid or has expired").
  Then Supabase `PUT /auth/v1/user` and `POST /logout?scope=global` (all sessions signed out). Throttled 20/min per IP.
- Pages: `/forgot-password`, `/reset-password` (reads `#access_token=…&type=recovery`, clears it from the address bar at once,
  sends it only to our server). Somali and English text; the Somali needs the native-speaker check.
- Old accounts with a local password hash and no Supabase account get no email (Supabase has no account for them); they still log in
  with the old password, which moves them to Supabase. Creating an account at reset time would let anyone disable that old password.
- Changed: AuthController, SupabaseAuth (recover, updatePassword, verifyRecovery; logout takes a scope), AppServiceProvider
  (auth-forgot, auth-reset limiters), config/caafihub.php (reset_url, limits), routes, views, core.js/components.js/i18n.js,
  app.css, tests (PasswordResetTest, FakeSupabase, core.test.mjs), phpunit.xml.
Owner setup before it works live (no code can do these):
1. Supabase > Authentication > URL Configuration > Redirect URLs: add `<APP_URL>/reset-password`.
2. Supabase > Authentication > Emails > SMTP: set a custom sender. Supabase's built-in sender only emails the project's team
   members and is rate-limited (Supabase docs, "Send emails with custom SMTP").
3. Optional: edit the "Reset password" email template (Somali + English).
Risks: amr value for a recovery-link session is taken from Supabase's JWT claims reference, not yet seen on the live project;
if live reset says "link invalid", check the token's amr first.
Next: owner does setup 1–2, then one live test with a real inbox. Approval needed: merge and deploy.

## 2026-12-06 00:30 UTC | Claude | T13 | feat/claude-v1-ui-finance-rx-mfa | base c8a3ec3 (#31) | PR: into integration/v1-finance-rx-mfa-20261205
Owner decisions (05 Dec, chat): CaafiHub holds mobile-money payments and takes a commission (rate not given yet); 2FA for everyone;
no staging for now (test locally); prescription screens built but switched off.
Integration of #28/#29/#30 (#31) on top of main 5bbd6b6: merges cleanly; phpunit 78/78 before my changes.
UI added (Blade/Alpine, Somali first):
- 2FA: /security page (set up with a locally drawn QR + "open in my app" link + key, enter code, remove). After login and on any
  403 "Second factor verification is required" the user is sent there. Menu link "Amniga" only when 2FA is on. Vendored
  qrcode-generator 1.4.4 (MIT, hash in public/assets/vendor/README.md).
- Money: Super Admin "Lacagta" panel on mobile-money orders: record payment received → payout to seller (amount = total − commission,
  same integer maths as the server) or refund; ledger list; confirm dialog; transaction number checked. Buyer/seller order drawer
  shows the money status (seller sees payout + commission; buyer sees refund only).
- Prescriptions: customer "Dir warqadda dhakhtarka" upload (PDF/JPG/PNG ≤ 2 MB), "My prescriptions" list; pharmacist tab
  "Warqadaha dhakhtarka" (open file, approve/reject with reason) only for authorised pharmacists; Super Admin "Farmashiistayaasha"
  drawer to authorise/revoke staff with licence number + expiry.
Server changes I made on top of #31 (please review, ChatGPT/Codex):
- bootstrap/app.php: ValidationException rendered as {"error": first message}, status 422 kept (UI showed "HTTP 422").
- AuthController::me adds `features: {mfa, prescriptions}` so pages do not probe switched-off features (each probe was a 503 =
  noise in Railway's 5xx metrics).
- PrescriptionController::index adds medicine_name, strength, seller_name (joins; no buyer identity added).
- New GET /admin/orgs/{oid}/staff (Super Admin): staff of an org with pharmacist authorization; readable while the feature is off.
Findings in #31 for ChatGPT/Codex (not changed by me):
1. 2FA has no recovery path: a user who loses the phone is locked out; needs an admin "reset 2FA" (Supabase admin factor delete) + audit.
2. GET /orders/{id}/finance returns commission and seller payable to the buyer too (UI hides it); consider a buyer-only view.
3. An approved prescription still cannot be ordered (dispensing_enabled false) — the actual Rx checkout is not built.
4. Prescription files are encrypted with APP_KEY: rotating APP_KEY makes old files unreadable; no retention/deletion rule yet.
5. Refunds are full-amount only and impossible after payout; partial refunds/returns are not modelled.
Owner items (cannot be done in code): commission rate (CAAFIHUB_COMMISSION_BPS); legal check of holding customer money; pharmacy/clinic
licensing and health-data privacy rules in Somalia; 2FA recovery policy; live 2FA test with a real phone after deploy.
Approval needed: review + merge into #31, then #31 into main, then deploy.

## 2026-12-06 02:30 UTC | Claude | T14 | feat/claude-assistant | base b016f1f (#32) | PR: into feat/claude-v1-ui-finance-rx-mfa
Owner request (06 Dec, chat): build a customer/retailer chatbot and connect it. Working unattended; decision taken: no external AI
(no cost, no customer data sent to a third party); an AI model can be added later only with the owner's approval.
- What it is: a "Caawimaad / Help" button (customers, pharmacies, clinics; not wholesalers/admins). It understands common Somali and
  English questions (CH.assistIntent in core.js, tested) and answers from the user's own data through existing endpoints only:
  GET /listings (find medicine, lowest prices), /orders and /orders/{id} (status, driver, reorder), /my/inventory (expiring/low stock),
  /credit (pay later), prescriptions (when on). FAQ answers for payment, delivery, 2FA/password, contact. Buttons hand off to the
  existing screens (shop search, orders, stock, pay later, call driver, reorder). No new API, nothing stored, no logs of messages.
- Placement: under drawers/dialogs (z-index 35 < .scrim 40); full screen on phones; page bottom padding so it never covers content.
- Open owner questions: support contact (phone/email) for "talk to someone"; whether to add an AI model (which provider, budget,
  privacy wording) later.
Tests: node 45 (intent + stock alerts), phpunit 83 (contract test covers the helper's API calls), browser 41/41 laptop + phone.

## 2026-12-06 05:30 UTC | Claude | owner decisions + merge/deploy of #31/#32/#33
Owner decisions (06 Dec, chat):
- Commission is NOT a fixed rate. #28 supports only one global rate (CAAFIHUB_COMMISSION_BPS), so it stays unset: recording money
  answers "Financial policy is not configured" until the variable-rate rule is defined (owner to say how it varies) and built.
- Yes: CaafiHub holds customers' mobile-money payments.
- Support contact: caafihub@gmail.com (chat helper "talk to someone" + 2FA "lost your phone?").
- Prescriptions are checked by a licensed pharmacist; CaafiHub keeps the pharmacist's licence on file (matches the Super Admin
  authorisation with licence number + expiry). Prescriptions stay switched off until the owner turns them on.
- Not answered yet: 2FA recovery procedure, AI for the chat helper -> 2FA stays off; helper stays without external AI.
Owner approved: merge #33 -> #32 -> #31 -> main and deploy (all new features off by default).

## 2026-12-06 08:30 UTC | Claude | T15 | feat/claude-fee-engine | base 22e6a95 | PR: see GitHub
Owner request (06 Dec): build the "Commission & Fee Management" spec (pasted plan) in CaafiHub V1. Built in the existing Blade/Alpine
stack (the spec says React; React was removed on the owner's instruction). Finance is ChatGPT/Codex's area: please review.
- Migration 2026_12_07_000000_create_fee_engine: commission_rules, platform_fee_rules (append-only versions), order_fee_breakdowns
  (locked per order), ledger kind 'app_fee'. V1 defaults seeded: 5% customers, 2% pharmacies buying, 2% clinics buying,
  0% other B2B (not in the spec), $0.20 customer app fee free under $3, first order free off, business app fee off.
- FeeEngine service; OrderService::place locks fees; OrderService::toArray adds `fees` (buyer never sees commission/payout);
  GET /orders adds buyer_total_cents; POST /checkout/quote; Super Admin: GET /admin/fees, POST /admin/fees/commission,
  POST /admin/fees/app-fee, DELETE /admin/fees/{commission|app-fee}/{id} (only not-yet-started), POST /admin/fees/preview,
  GET /admin/fees/audit-log, GET /admin/revenue.
- FinanceController (#28) now uses the locked fees instead of CAAFIHUB_COMMISSION_BPS (no longer read): payment = buyer total,
  payout = payment - commission - app fee, refund = full payment; reconciliation returns `fees` + `expected`;
  /orders/{id}/finance hides commission/payout from the buyer. FinanceApiTest rewritten accordingly (+2 tests).
- Not built (owner to decide): delivery fee (who sets it, who gets it), promotional discounts, a full product category list
  (category rules use prescription / non-prescription for now), multi-seller checkout (cart is one seller per order), automatic
  collection of commission/app fee on cash and pay-later orders (reported as "to collect from sellers").
Deploy note: once deployed, new orders immediately carry the V1 defaults (5% / 2% / $0.20). Approval needed: merge + deploy.

## 2026-12-06 UTC | Claude | T16 | fix/claude-fee-activation-price-lock | base 91f05c8 (main) | PR: see below
Owner review of PR #34 (both Priority High):
1. Fees activated automatically on deploy. Fix: `fee_activation` table, OFF by default (migration inserts an OFF row). FeeEngine::active();
   inactive -> commission 0 and app fee 0 on new orders (source `inactive`). Super Admin activates with reason + typed `ACTIVATE`
   (POST /admin/fees/activation, 403 for other roles, 409 if already in that state, audited `fees.activation`). Fee tab has an ON/OFF panel.
2. Checkout price could change between preview and order. Fix: cart fetches a fresh quote at "order", stops with a message if it differs
   from what was shown, and sends `expected_total_cents`; the server refuses with 409 if the total differs, or if fees exist and no
   expected total was sent. Refused orders create nothing and reserve no stock.
Production note: PR #34 is deployed with fees ACTIVE since 07:22 UTC (before this fix). Railway logs showed no POST /orders since then.
After this deploys, the migration's OFF row switches them off; the Super Admin must activate deliberately.
Tests: PHPUnit 94 OK (FeeEngineTest: activation + price-lock tests, others activate fees in setUp); JS 46 OK;
e2e_fees 52/52 (UI activation, wrong word refused, fee change mid-checkout shows new total, one order placed); e2e_v1 88/88
(amounts with fees off); e2e 108/108; e2e_bot 43/43. Local only (fake Supabase), not staging.
Approval needed: merge + deploy.
