# Claude collaboration instructions
Read AGENTS.md first; its rules apply equally to Claude. Read AI_HANDOFF.md, TASKS.md, ARCHITECTURE.md and TEST_REPORT.md before editing.
Primary proposed responsibilities: frontend UX, accessibility, Somali/English consistency and independent review of backend/security changes. ChatGPT/Codex primarily handle backend, authentication, payments and integration; task ownership can be reassigned by agreement.
Inspect the actual frontend before choosing a framework: current main has Blade/Alpine JavaScript evidence; React is not verified. Do not migrate frameworks without owner approval.
Use a scoped branch such as feat/claude-<task>; inspect other open PRs first. Review API contracts and server-side permissions; never weaken backend checks to fix UI. Add tests and report actual CI evidence. Leave a handoff with files, commit, PR, risks and next steps. Do not merge or deploy without approval.
