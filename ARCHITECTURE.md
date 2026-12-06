# CaafiHub V1 architecture
## Owner-approved direction
GitHub -> GitHub Actions (primary CI and validation: PHP + JS) -> Railway (primary deployment). GitLab is optional independent validation. Supabase Auth is the intended identity provider; PostgreSQL is the application database. Verify deployment gates and live integration separately.
## Observed baseline
Main commit 7e8d44b130ba771df4714196731a7a6ad26fcae4 contains Laravel API/controller/service code, PostgreSQL migrations, Blade templates, Alpine-style bindings and JavaScript under public/assets/js. UI decision (owner, 2026-12-04): stay on Blade + Alpine; the React experiment (frontend/) was removed in feat/claude-redesign. PHP and JS tests run in GitHub Actions. Recent merge history includes Supabase login, supply chain, nearby sellers, business credit and delivery tracking; merge history alone does not prove live behavior.
## Product boundaries
Somalia-first pharmaceutical B2B/B2C marketplace. Intended roles: distributor, wholesaler, retailer/pharmacy, clinic, customer and super admin. Retailers can buy and sell subject to permissions. Seller-managed fulfillment; tracking must not imply platform-operated delivery. Preserve verified seller and prescription restrictions. Changes to role capabilities require owner review.
## Security and integration
Laravel owns business logic and authorization; enforce tenant isolation on every protected endpoint. Validate identity tokens server-side. Keep provider secrets server-side; payment gateway integrations require verified callbacks, idempotency, ledger/refund/settlement design and legal review. No escrow unless explicitly approved after provider/legal verification.
## Unknowns
Live deployment SHA, actual production DB configuration, live Supabase behavior, payment gateway readiness, complete role coverage, release gates and regulatory compliance remain to be verified. Document decisions and evidence before changing architecture.

### T11: scoped platform administration

The server checks the local user role and requires no marketplace organization for platform privileges. Existing `admin` identities are Super Admins and retain their previous access. New restricted accounts can be provisioned through the existing `caafihub:create-admin` console command with `--role=reviewer` or `--role=support`. No public role-management endpoint is introduced.

| Server operation | Super Admin | Reviewer | Support |
|---|---|---|---|
| Read all order summaries | Yes, includes payment metadata | No | Yes, operational fields only |
| List and approve pending businesses | Yes | Yes, only pending non-customer organizations | No |
| Suspend or reinstate, edit trade rules, manage medicines, or read audit log | Yes | No | No |
| Read credit and batch-expiry risks | Yes | No | No |

- `GET /admin/orders`: optional `status`, `stuck=1`, `buyer_org_id`, `seller_org_id`. Stuck is time since placement greater than 24 hours for placed, confirmed or shipped orders. Customer names, addresses and phone numbers are excluded, including for Super Admin. Support additionally receives no business names or payment fields. No global write access is added.
- `GET /admin/risks/credit`: lines with overdue unpaid, non-cancelled credit or positive outstanding credit at or above the limit, including exposure on inactive lines. Credit amounts are in cents. The date boundary matches order credit rules.
- `GET /admin/risks/expiry`: stocked batches already expired or expiring within the next 30 days by default, inclusive of both today and the requested future date. Use `days=1..180` to adjust the window; inactive listings are flagged rather than hidden.
- All three views use `page` and `per_page` (1 to 100, default 50) and return a Laravel simple-pagination object with `data` and `next_page_url`.
- `POST /admin/orgs/{id}/status` requires `reason` (1 to 500 trimmed characters) for a suspension. Current reasons appear only on the Super Admin organization endpoint. The status, reason and audit event commit together. Restoring an organization clears its current reason and keeps the audit history. Do not put personal or patient data in moderation notes.

The UI must supply a reason before offering suspension and handle the Reviewer/Support roles explicitly. This backend does not change trade, payments, or data access for marketplace accounts. Roll out the forward migration with the matching UI after staging and restore checks. The migration refuses rollback while restricted accounts or active suspension records exist; the old server denies both limited role strings.

## UI
Blade + Alpine 3 (vendored), shared tested logic in public/assets/js/core.js, Somali/English dictionary in i18n.js (parity enforced by tests/js). Customer = storefront layout (layouts/store); businesses and admin = sidebar workspace (layouts/dash). Fonts self-hosted; CSP allows only this origin.

## Commission & fees (fee engine, Dec 2026)
- Rules are append-only versions with `effective_from` (scheduled changes) and a required reason; the newest version in effect wins.
  `commission_rules`: scope `default` (per channel: b2c, b2b_pharmacy, b2b_clinic, b2b_other), `category` (prescription / otc, per
  channel) and `seller` (one seller org, all channels; replaces the spec's separate seller_fee_overrides). `platform_fee_rules`: app fee
  per channel (b2c customers / b2b businesses) with the exemptions (small order below an amount, first order free) as columns
  (replaces the spec's separate fee_exemptions). Fee changes are audited in the existing `admin_audit_log` (`fees.*`, old + new + reason).
- Channel = who buys: customer -> b2c; retailer -> b2b_pharmacy or b2b_clinic (business_kind); wholesaler/distributor buying -> b2b_other.
- Commission per order line: seller rule -> category rule -> default; each line rounded down to the cent. App fee once per order.
- Fee locking: `order_fee_breakdowns` is written in the same transaction that places the order; never recalculated.
  `orders.total_cents` stays the goods subtotal (pay later and stock logic unchanged); the buyer pays `buyer_total_cents`
  (goods + app fee + delivery fee, delivery 0 for now). Orders placed before the engine have no fees.
- Ledger (mobile money): payment = buyer total; payout = payment - commission - app fee (entries `commission`, `app_fee`); refund = full payment.
  Cash/pay-later orders: the seller collects; commission + app fee are reported as "to collect from sellers" (no automatic collection yet).
- Activation switch (`fee_activation`, append-only, newest row wins): fees are OFF after deploy. While off, orders carry no commission
  and no app fee (locked as source `inactive`), the rates stay editable and the admin preview shows what they would be. Only the
  Super Admin switches fees on: `POST /admin/fees/activation` with `active`, a reason, and the word `ACTIVATE`; audited as
  `fees.activation`. Switching on or off never changes orders already placed.
- Price lock: the cart sends `expected_total_cents` (the total the buyer saw, from a fresh quote). `POST /orders` refuses with 409
  (nothing created, no stock reserved) when the server's total differs, or when fees are added on top of the goods and no expected
  total was sent. Orders with no fees on top still work without it.
- The browser never decides money: cart total = `POST /checkout/quote`; admin preview = `POST /admin/fees/preview`; the money panel uses
  the server's `expected` amounts.

