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
## UI
Blade + Alpine 3 (vendored), shared tested logic in public/assets/js/core.js, Somali/English dictionary in i18n.js (parity enforced by tests/js). Customer = storefront layout (layouts/store); businesses and admin = sidebar workspace (layouts/dash). Fonts self-hosted; CSP allows only this origin.
