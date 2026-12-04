# CaafiHub agent collaboration rules
Applies to ChatGPT, Codex, Claude and other contributors.
- GitHub is the source of truth. GitHub Actions PHP and JS checks are primary CI and validation. Railway is primary production deployment. GitLab is optional secondary validation, never a replacement.
- Before work, inspect main, open PRs, recent commits, CI and AI_HANDOFF.md. Claim a task in TASKS.md; use a separate scoped branch and avoid overlapping changes. Coordinate via PR comments and handoff records.
- Preserve business rules unless the owner approves changes. Never overwrite another agent's work or force-push shared branches.
- Add regression tests; run composer test and composer test-js where available, using isolated PostgreSQL and synthetic data. Report exact commands, commit SHA, CI links and failures; never invent results.
- Require independent review, passing GitHub Actions and owner approval before merging or production deployment. Verify actual deployment gates; do not assume these rules are technically enforced.
- Never expose secrets, customer data or production credentials. No destructive migrations, real payment tests or production changes without explicit approval.
- Enforce server-side role and organization isolation, prescription controls, payment integrity and auditability. Escalate legal, safety and security blockers.
- Update TASKS.md, AI_HANDOFF.md, TEST_REPORT.md and ARCHITECTURE.md as relevant in the same PR. Owner decisions override agent preferences.
