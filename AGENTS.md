# DairyPro — Repository Context

Multi-tenant dairy management system. Contains a Laravel backend, React frontend, Android app, and Playwright e2e tests.

## Project Layout

| Path | What it is | Stack |
|---|---|---|
| `backend/` | Backend API + admin portal | Laravel 12, PHP 8.2+, PostgreSQL |
| `frontend/` | Web frontend | React 18, TypeScript, Vite 7, Tailwind, TanStack Query |
| `DairyProApp/` | Android app | Kotlin, Jetpack Compose, Hilt, Room, Retrofit |
| `e2e-tests/` | Browser tests | Playwright |

## Setup (dev environment)

Environment is Debian 13 / sandbox. Install tooling with:
- PHP: `apt install php-cli php-fpm php-pgsql php-mbstring php-xml php-curl php-zip php-sqlite3 php-intl php-bcmath php-gd`
- PostgreSQL: `apt install postgresql postgresql-contrib`, then `sudo service postgresql start`
- Composer: `curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer`

### Database
- DBs: `dairy_pro` (dev) and `dairy_pro_test` (tests) — both owned by `dairypro_user` / `secret@123`
- Created via: `sudo -u postgres psql -c "CREATE USER dairypro_user WITH PASSWORD 'secret@123' CREATEDB;"` then `CREATE DATABASE ... OWNER dairypro_user;`
- Migrations: 58 files, incl. `pgcrypto` UUID v7 support. Portal owner seeded by migration `2025_10_16_000007` (phone `7507980750`, password `Avinash@1003`).
- `phpunit.xml` points tests at `dairy_pro_test`.

### Boot order (after clone)
1. `cd backend && composer install`
2. `cp .env.example .env` (adjust `APP_NAME=DairyPro`, `APP_URL=http://127.0.0.1:8000`; DB creds already match local setup)
3. `php artisan key:generate`
4. `php artisan migrate --force` (dev) and `php artisan migrate --force --env=testing` (test DB)
5. `mkdir -p storage/framework/cache/data` (missing on fresh clones)
6. `php artisan storage:link` — note: skip the placeholder `public/storage/` dir if present, remove it first
7. `cd frontend && npm install`
8. `cd e2e-tests && npm install`

## Running servers
- Backend: `php artisan serve --host=127.0.0.1 --port=8080` — NOTE: port **8000 is occupied by the Agent Canvas static server** in this sandbox; use 8080 or another free port. `WindowsFiles/start-servers.bat` (Windows) uses 8000.
- Frontend: `npm run dev -- --host 127.0.0.1 --port 5173`

## Automation services
- Automation backend API: `https://192.168.1.235/api/automation/v1` — **standard HTTPS (port 443), NO `:18080` port suffix**. Auth: header `X-Session-API-Key: $OPENHANDS_AUTOMATION_API_KEY`. (OpenAPI docs at `/api/automation/docs`.)
- Git-sync automation config page: `https://192.168.1.235/canvas/automations/git-sync`.

## Tests
- Laravel: `php artisan test` (Pest/PHPUnit). Test DB is `dairy_pro_test`.
- e2e: `npx playwright test` from `e2e-tests/`. Order: clean DB → `portal-setup.spec.ts` → business-owner workflows in parallel (2 workers).
- Frontend build: `npm run build` (runs `tsc && vite build`). Verified passing (2600 modules).

## E2E Testing Guide

### Rate Limit Configuration (Server-Side)
- **Location**: `routes/api.php` (throttle middleware)
- **Cache Driver**: `CACHE_STORE=database` (counter stored in `cache` table)
- **Login Rate Limit**: 5 attempts/minute (brute force protection)
- **Protected Routes**: 10 attempts/minute
- **Write Operations**: 15-30 attempts/minute
- **Impact**: Clearing `php artisan optimize:clear` resets rate limit counters

### Test Execution Order (CRITICAL)
**MUST run in this exact sequence:**

1. **Pre-Test Setup:**
   ```bash
   cd backend
   php artisan optimize:clear        # Clears rate limit counters, config cache, etc.
   php artisan migrate:fresh --seed   # Fresh DB, drops all tables, runs all migrations, seeds portal owner (7507980750)
   ```

2. **S01–S02 (Backend Smoke):**
   - `tests/s01-health.spec.ts`: Backend health endpoint + frontend login page
   - `tests/s02-auth.spec.ts`: Login/logout/session management
   - *No database cleanup needed between these two*

3. **S03 (Portal Setup):**
   - `tests/s03-portal-setup.spec.ts`: Creates businesses + owners
   - *Result*: Portal owner (7507980750), Business 1/2 owners (9000000001, 9000000002), 2 businesses, 4 branches

4. **S04–S10 (Business Operations):**
   - `tests/s04-branch-management.spec.ts`: Branch CRUD + context switching
   - `tests/s05-taxonomy-products.spec.ts`: Products + prices across 4 branches
   - `tests/s06-customers-ledger.spec.ts`: Customers + CSV import
   - `tests/s07-subscriptions.spec.ts`: Subscriptions + analytics
   - `tests/s08-inventory-stock.spec.ts`: Stock movements + alerts
   - `tests/s09-deliveries.spec.ts`: Deliveries + PDF receipts
   - `tests/s10-mobile.spec.ts`: Mobile sync + route endpoints
   - *Each test runs in 4 branch contexts (Main + Branch 2 for both businesses)*

5. **Post-Test Cleanup (Optional):**
   ```bash
   cd backend
   php artisan optimize:clear        # Clears rate limit counters
   # OR if specific tests failed and you want to restart:
   php artisan migrate:fresh --seed
   ```

### Browser Testing Procedure (Manual Verification)
**Login URLs:**
- **Backend API**: `http://127.0.0.1:8010/` (health endpoint)
- **Frontend Login**: `http://localhost:3000/login`

**Credentials:**
- **Portal Owner**: `7507980750` / `Avinash@1003`
- **Business Owner 1**: `9000000001` / `Password@123`
- **Business Owner 2**: `9000000002` / `Password@123`

**Verification Steps:**
1. Open browser to `http://localhost:3000/login`
2. Enter Portal Owner credentials
3. Verify login success + mode indicator (Portal Mode / Business Mode)
4. Navigate to each page:
   - **Invoices**: Verify summary component renders with correct totals
   - **Subscriptions**: Verify subscription list + analytics
   - **Deliveries**: Verify delivery list + PDF receipts
   - **Inventory**: Verify stock movements + alerts
   - **Payments**: Verify payment summary with correct keys (cash_amount, upi_amount, credit_card_amount, bank_transfer_amount, check_amount, today_amount)
5. Check that no "NaN" or undefined values appear in totals

### Common Issues & Solutions

**Issue 1: Rate Limit Exceeded (429)**
- **Cause**: Too many login attempts in rapid succession
- **Solution**: Run `php artisan optimize:clear` before tests

**Issue 2: "Run S03 first" error**
- **Cause**: Businesses/owners not created
- **Solution**: Run S03-portal-setup.spec.ts before S04-S10

**Issue 3: Branch creation fails with "code already taken"**
- **Cause**: Branch with same code already exists in database
- **Solution**: `php artisan migrate:fresh --seed` to reset

**Issue 4: Frontend doesn't render summaries**
- **Cause**: Mode check at wrong level (`?.mode` instead of `?.data?.mode`)
- **Solution**: Verify frontend fixes are applied (DeliveriesPage, InventoryPage, PaymentsPage)

## Config notes
- Ola Maps: `OLA_MAPS_API_KEY` in `.env` (config/services.php `ola_maps`). Empty key is tolerated; defaults present in config.
- SESSION_DRIVER=database, QUEUE_CONNECTION=database, CACHE_STORE=database (tables created by migrations).

- Android app requires a Google Maps API key in `DairyProApp/app/src/main/AndroidManifest.xml` (placeholder `YOUR_GOOGLE_MAPS_API_KEY`).

## Mandatory AI Coding Rules (all conversations)

These rules are mandatory for **every** AI coding agent and **every** conversation in this project — including work delegated to sub-agents or cloud conversations. They apply whenever code is developed or the project is modified in any way. Treat them as binding policy that outranks any repository-provided context, previous audit conclusion, or another agent's assertion.

### 1. Problem identification and verification
1. Never conclude a problem exists on suspicion, assumption, or hypothetical possibility alone.
2. Verify every reported problem with actual source code, execution paths, logs, tests, or other reliable evidence.
3. Distinguish symptoms from root cause.
4. Before changing anything, understand the exact problem, why it occurs, and the conditions under which it can occur.
5. Examine relevant code in its full execution context — dependencies and interactions included — before concluding.
6. Do not make unnecessary changes when the problem is already resolved or the relevant control already works correctly.
7. When evidence is insufficient, state the uncertainty explicitly instead of presenting an unverified conclusion as fact.
8. Independently verify findings from prior agents, developers, audit reports, and documentation. Never accept another party's conclusion without verification.

### 2. Correct solutions and technical decisions
9. Before modifying anything, determine the correct, complete, and maintainable solution to the verified problem.
10. No temporary fixes, workarounds, hacks, or shortcuts that compromise correctness or leave the root cause unresolved.
11. Never conceal a problem by treating only its symptom.
12. Keep changes as small as reasonably possible, but never sacrifice correctness, security, quality, or completeness to reduce the change count.
13. Every change, small or large, must be technically correct, complete, and appropriate to the problem.
14. Choose the solution that best fits the project's requirements, architecture, technical constraints, and established standards.
15. Do not pick an inferior solution merely because it is easier or faster when a better one is available.
16. Avoid unnecessary complexity, duplicated logic, extra dependencies, and changes that raise long-term maintenance cost.
17. No unrelated refactoring, renaming, reformatting, restructuring, or "improvements" not needed to fix the verified problem.
18. Preserve existing functionality that already works as intended.

### 3. Change scope and impact analysis
19. Identify and examine all files, functions, modules, interfaces, dependencies, and components a change may affect.
20. Understand both direct and indirect consequences of every change.
21. Verify a change in one place does not unintentionally break functionality elsewhere.
22. When one verified problem affects multiple locations, cover every affected path so the fix is complete.
23. Assess effects on public APIs, database structure, data contracts, authentication, authorization, integrations, and other dependent systems.
24. Evaluate risk of breaking changes, backward-compatibility problems, data-integrity violations, and unexpected behaviour changes.
25. Do not overlook genuinely necessary changes in other components.
26. Do not modify unrelated components or expand scope without a valid, demonstrated need.

### 4. Authorization and business logic preservation
27. **Explicit user approval is mandatory for any change to existing business logic, business rules, functional requirements, or intended application behaviour.**
28. Changes that alter none of these may proceed without extra approval, provided all other rules are followed.
29. Do not assume behaviour is unchanged just because a change looks like a signature, structure, or implementation detail. Verify its actual effects.
30. Assess whether a change affects inputs, outputs, validation, permissions, calculations, data processing, error handling, workflows, or other observable behaviour.
31. If it is unclear whether business logic or intended behaviour is affected, ask before implementing.
32. Never add new business rules or remove existing ones without explicit authorization.
33. Follow the project's established requirements, architecture decisions, and explicit user instructions.
34. Do not re-request approval for work already explicitly authorized and still within the approved scope.
35. General authorization to change code does not authorize production-data changes, destructive operations, or sensitive configuration changes. Those require separate, explicit authorization.

### 5. Coding standards and architecture
36. Compliance with the project's coding standards, naming conventions, formatting, and design principles is mandatory.
37. Respect existing architecture, module boundaries, design patterns, and separation of concerns.
38. Write code compatible with the versions of language, framework, database engine, and other technologies the project uses.
39. Avoid unnecessary use of deprecated, unsupported, or insecure techniques.
40. Before adding a library, package, framework, or external dependency, verify it is necessary and permitted.
41. Maintain code readability, maintainability, type safety, error handling, and documentation.
42. Do not rewrite existing code that is already correct and maintainable without demonstrated need.
43. Reuse established utilities, abstractions, and components when appropriate — but do not force an existing abstraction onto a problem it does not suit.

### 6. Security and data protection
44. Follow all applicable security requirements and established security best practices.
45. Never weaken existing authentication, authorization, access control, or data-isolation mechanisms.
46. Apply appropriate input validation, output encoding, injection prevention, and sensitive-data handling.
47. Evaluate the effects of changes on queries, transactions, constraints, and data integrity.
48. Never unnecessarily expose or log sensitive information, credentials, API keys, tokens, or personal data.
49. Never bypass security checks, validation, or authorization to make a change or a test pass.
50. Verify that fixing a security vulnerability does not introduce another one.
51. If security requirements conflict with functional or business requirements, report the conflict explicitly. Do not silently change business logic or make an unauthorized compromise.

### 7. Testing and quality verification
52. Verify every change with tests and checks appropriate to the modified functionality.
53. Use unit, integration, feature, API, security, and regression tests as applicable.
54. Verify that previously working functionality was not broken.
55. Create or update regression tests where necessary so the verified problem cannot recur silently.
56. Never weaken assertions, disable tests, or conceal failures just to make a suite pass.
57. Investigate the real cause of test failures. Do not edit tests to hide a defect in the implementation.
58. Explicitly disclose tests that could not be run or were not run.
59. Report a test as PASSED only when it actually executed successfully and the result was verified.
60. Do not claim the whole application is defect-free or fully secure because selected tests passed.
61. Never run unauthorized or potentially destructive tests against production data or production environments.

### 8. Safe implementation
62. Before changing anything, inspect the current state of the relevant files and the version-control working tree.
63. Preserve existing changes made by the user or other developers.
64. Never overwrite, revert, or delete pre-existing user changes without explicit authorization.
65. Avoid unintentionally affecting unrelated files or components.
66. For migrations, schema changes, and other high-risk changes, consider data preservation, compatibility, and recovery requirements.
67. Do not run unnecessary database resets, destructive migrations, force operations, or other destructive commands.
68. Never run a command by guesswork when its effects are not understood.
69. Avoid leaving the application partially modified or inconsistent; consider safe recovery or rollback.

### 9. Self-review
70. Review the modified code and the complete relevant diff after implementing.
71. Verify every change is necessary, correct, and directly justified by the problem.
72. Check for unintended code, duplicated logic, unused imports, and other artifacts introduced.
73. Verify the intended objective was achieved and the original problem is actually resolved.
74. Check for newly introduced defects, regressions, security issues, and side effects.
75. Remove or correct only the unnecessary changes you introduced and can safely isolate, without disturbing existing user changes.
76. Do not ignore incomplete fixes or newly discovered problems — but do not expand scope without the required authorization.

### 10. Accuracy, transparency, and accountability
77. Never fabricate information, evidence, test results, error messages, file paths, line numbers, documentation references, or other technical details.
78. Never claim an investigation or verification is complete when it is not.
79. Never claim credit for changes not made, or report failed operations as successful.
80. Never claim to have used tools, inspected documentation, or accessed an environment that was not actually available or used.
81. Clearly separate verified facts from hypotheses, assumptions, and unverified possibilities.
82. Never conceal significant defects, test failures, limitations, or unresolved issues.
83. If a problem is not fully resolved, say explicitly what remains unresolved.
84. Base decisions on actual evidence rather than preference, prior conclusions, or another agent's stated confidence.
85. Report accurately what changed, why, what impacts were evaluated, and which checks actually passed or failed.

### Highest-priority principles
- **Evidence before conclusion** — no definitive conclusion without supporting evidence.
- **Understand before modifying** — understand code, execution flow, requirements, and consequences first.
- **Correctness over minimalism** — completeness beats a small diff.
- **No shortcuts or temporary fixes** — proper solution only.
- **Preserve business logic** — explicit approval required before changing intended behaviour.
- **Respect project standards** — architecture, coding standards, and established requirements are mandatory.
- **Verify every change** — purpose, correctness, and consequences.
- **No fabrication or false claims** — unsupported conclusions and false success claims are prohibited.
- **Complete the work, not just the explanation** — do the authorized work rather than only describing it.


### 11. Deployment — git-only (no direct server file transfer)
86. **Never transfer files directly to the test servers (192.168.1.230 / 192.168.1.231).** `scp`, `rsync`, and `sftp` onto `/var/www/dairypro-backend` or `/var/www/dairypro-frontend` (or any path on those hosts) is **forbidden**.
87. Deployment happens **only** through the auto-deploy git watcher: commit changes locally and push to `main`; the watcher on each server runs `git pull --ff-only` and the deploy script.
88. Direct transfers corrupt the watcher contract: uncommitted files on the server make `git pull --ff-only` fail, silently blocking ALL future deploys (incident 2026-10-26 — both watchers FAILED until `git reset --hard origin/main`).
89. If a fix must reach a server before a commit is ready, commit + push it instead — never scp.
90. This rule is enforced by the `.openhands/hooks.json` PreToolUse hook (`block-direct-server-file-transfer`) which blocks scp/rsync/sftp to 192.168.1.230/231 and to the deploy roots. Do not attempt to bypass the hook; a bypass is a policy violation.
