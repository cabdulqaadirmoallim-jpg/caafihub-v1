# Shared task board
Status values: TODO, IN_PROGRESS, BLOCKED, REVIEW, DONE. Claim tasks with agent, branch and timestamp before editing. DONE requires evidence and applicable approval.
| ID | Task | Proposed owner | Status |
|---|---|---|---|
| T01 | Reconcile open PRs and latest main | ChatGPT/Codex | TODO |
| T02 | Verify Railway deployed SHA, health and CI release gate | ChatGPT/Codex | TODO |
| T03 | Audit Supabase login, registration, linking, refresh, logout and role isolation in test environment | ChatGPT/Codex | TODO |
| T04 | Audit actual frontend, responsive UX, accessibility and Somali/English flows | Claude | REVIEW (Claude, feat/claude-redesign: full redesign in Blade/Alpine; React removed per owner) |
| T05 | Independent backend/security review and regression tests | Claude | IN_PROGRESS (Claude, docs/claude-review-pr17, 2026-12-04 01:40 UTC; reviews posted on #10, #15, #17) |
| T06 | Verify payment provider contracts, webhook authenticity, idempotency, refunds and settlement | ChatGPT/Codex | TODO |
| T07 | Browser end-to-end tests for customer, retailer, wholesaler, clinic and admin | Shared | IN_PROGRESS (Claude ran 58 local E2E checks on feat/claude-redesign; CI-run suite still TODO) |
| T08 | Verify prescription controls, seller licensing, privacy and local regulatory requirements | Shared + owner | TODO |
| T09 | Verify backup/restore, migrations, monitoring and rollback | ChatGPT/Codex | TODO |
| T10 | Owner-approved release readiness review | Shared + owner | TODO |
| T11 | Admin order and risk views, scoped roles, suspension reasons | ChatGPT/Codex (backend) | REVIEW (Smart, feat/t11-admin-backend, 2026-12-05 UTC; backend only) |
| T12 | Forgot / reset password (Supabase recovery email) | Claude (asked directly by owner; auth review by ChatGPT/Codex) | REVIEW (Claude, feat/claude-forgot-password, 2026-12-05 UTC) |
| T13 | Screens for #31: 2FA, money held by CaafiHub, prescription review (switched off) | Claude (UI) + ChatGPT/Codex (API review) | REVIEW (Claude, feat/claude-v1-ui-finance-rx-mfa → integration/v1-finance-rx-mfa-20261205, 2026-12-06 UTC) |
| T14 | Chat helper for customers, pharmacies and clinics (no external AI) | Claude | REVIEW (Claude, feat/claude-assistant → feat/claude-v1-ui-finance-rx-mfa, 2026-12-06 UTC) |
| T15 | Commission & fee management (fee engine, Super Admin screens, checkout quote, ledger) | Claude (asked directly by owner; finance review by ChatGPT/Codex) | DONE (PR #34 merged 91f05c8, deployed 2026-12-06 07:22 UTC) |
| T16 | Fees need explicit Super Admin activation; checkout price lock (owner review findings, both High) | Claude | REVIEW (Claude, fix/claude-fee-activation-price-lock, 2026-12-06 UTC) |
| T17 | Patch Composer security advisories without a major upgrade | Smart | REVIEW (fix/caafihub-composer-security-20261211, 2026-12-11 19:02 UTC; draft only) |
Do not infer completion from a green CI run alone. No live payments or production data mutation during tests.
