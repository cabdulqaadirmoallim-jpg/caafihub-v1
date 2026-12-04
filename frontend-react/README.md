# React migration — phase 1
Isolated React + TypeScript + Vite + Tailwind scaffold. No production routing, backend changes, credentials or real data. Preview is intentionally not a functional marketplace.
Run locally with Node 22.12+ using npm ci, npm run dev, npm test, npm run build. The npm-generated lockfile is committed; CI uses npm ci. Component tests render primitives to static markup; browser interaction and accessibility tests remain pending.
## Audit baseline
Main 7e8d44b130ba771df4714196731a7a6ad26fcae4: Laravel 12, PostgreSQL, Blade/Alpine and JS; no root package.json found. Existing API routes have no /api prefix. Preserve /auth/register, login, refresh, logout, /me, catalog, listings, inventory, orders, credit and admin contracts. Existing core.js uses bearer tokens, single-flight refresh, role routing, cart validation and Somali/English translation. Do not blindly copy token storage or change auth semantics; review security and session handling first.
## Migration gates
1. Inventory actual Blade screens and API response shapes; establish parity matrix.
2. Implement tested auth adapter and role routing; then catalog, cart, orders, inventory, credit, admin, delivery and translations.
3. Validate existing prescription restrictions, seller verification, tenant isolation and server-side permissions. Do not introduce unsupported payment functionality.
4. Run existing PHP/JS checks plus React build and component/E2E tests on isolated staging. Require owner approval before any routing or Railway changes. Keep Blade rollback path.
