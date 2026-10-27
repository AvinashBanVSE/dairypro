# DairyPro — Project Memory

## Cross-branch data leaks (2026-10-26) — FIXED on test servers 230/231
- **Two independent leaks**: (1) frontend QueryCache branch-unaware (BranchSwitcher didn't invalidate static keys; `products-for-order`/`suppliers-for-order` etc.), (2) backend `ProductController::categories()/subcategories()` eager-loaded nested `brands`/`category` WITHOUT branch scoping → cross-branch + cross-business brands leaked; `SubcategoryResource::category` could be a cross-branch row → filtered out by global scope → `CategoryResource(null)` → HTTP 500.
- **Fixes**: BranchSwitcher `BRANCH_SCOPED_QUERY_PREFIXES` (~70 prefixes) + `invalidateBranchScopedQueries()` called in both switch paths; form pages (PO/GR/RawMat/Delivery/Subscription) query keys now carry `branchScope = user?.branch_id ?? selectedBranchId ?? 'all'`; ProductController closure-scoped eager-loads + null-safe guards; 3 resources null-safe (`whenLoaded(..., fn () => $rel ? ... : null)`). `RawMaterialProcessingFormPage` was calling non-existent `/product-variants` (404) → now `/products`.
- **Verify**: BO/Manager/Accountant/CounterStaff all leak-free; Wagholi PO form shows only Wagholi products; branch switch live-updates dropdowns. Full detail + LEAKTEST-* test-data marker in daily log `2026-10-26.md`.
- **Key IDs**: Anand biz `dec40cde-5bee-469c-bd4e-340ebb01fef5`; Main branch `01a17123-c2be-73ae-bbeb-7b22fa889c3c`; Wagholi `01a17123-eb92-7037-b178-0315cac3b2de`.
- Sandbox has NO PHP binary — run `php -l` on 230; login rate limit 5/min on 230 (sleep between staff logins).

## OpenHands hooks system (2026-10-25) — install-guard design verified
- Installed SDK 1.54.0 has a full **hooks system** — an "install → stop & review" guard is native, not a third-party skill:
  - Config file: project `.openhands/hooks.json` (falls back to `~/.openhands/hooks.json`). Schema: `{ "PreToolUse": [ { "matcher": "<tool>|/*regex*/|*", "hooks": [ { "type": "command", "command": "...", "timeout": 60 } ] } ] }` (PascalCase or snake_case keys; legacy `{"hooks": {...}}` wrapper accepted). Matcher supports exact, `*`, auto-detect regex, or `/regex/`.
  - Events: PreToolUse, PostToolUse, UserPromptSubmit, SessionStart, SessionEnd, Stop. Hook types: `command` (bash — stdin = JSON event; env vars OPENHANDS_PROJECT_DIR / OPENHANDS_SESSION_ID / OPENHANDS_EVENT_TYPE / OPENHANDS_TOOL_NAME), `prompt` (LLM eval), `agent` (sub-conversation with tools).
  - Block semantics (Claude-Code compatible): JSON stdout `{"decision":"deny","reason":"...","additionalContext":"..."}` OR exit code **2** → blocks; exit 0 = allow; exit 1 = non-blocking (fall-open). Deny reason is surfaced back to the agent.
  - Agent-server wiring: `hook_config` on the conversation create request (in `agent_settings`) is forwarded to LocalConversation; `POST /hooks` endpoint loads `.openhands/hooks.json` for clients. `HookExecutionEvent` gives observability.
- **To implement an install guard**: `.openhands/hooks.json` PreToolUse matcher `/terminal|.../` → script greps stdin JSON command for `apt|pip|composer|npm install|curl|sh|wget|dnf|yum|brew|cargo` → exit 2 + reason; optionally PostToolUse/UserPromptSubmit/agent-hook for deep review. Limitation: hooks only see tool events, not raw network — blocking outbound net egress itself would need separate sandbox/egress rules.
- Evidence: site-packages `openhands/sdk/hooks/{config,executor,manager,conversation_hooks,types}.py`, `openhands/agent_server/hooks_router.py`, `agent_server/event_service.py:1189-1274`. See daily log `2026-10-25.md`.

## Billing dashboard — portal_summary mode contract (2026-10-25)
- `/invoices` + `/payments` return `data.mode='portal_summary'` (not a flat list) for Portal Mode (owner, no business) AND Business Mode (business, no branch). Branch Mode returns the normal paginated list. Any page that lists invoices/payments MUST detect `data.mode==='portal_summary'` and render PortalInvoiceSummary/PortalPaymentSummary — see InvoicesPage/PaymentsPage (correct) vs BillingDashboard (fixed in 418deba).
- `formatIndianDate(undefined)` throws (parseISO(Invalid)) → previously crashed BillingDashboard into the error boundary in Business Mode. Don't render dates from summary rows.
- Right DB ids: Anand `dec40cde-5bee-469c-bd4e-340ebb01fef5`, Gokul `d703603e-c313-43f2-8976-69cdbc56dc51`; roles live in `user_roles` table. Old `88f18d26-...` id is stale.
- Live verification: browse `http://192.168.1.231/billing/dashboard?cb=N` (cache-bust); UI test suite runs on server 231 (`dairypro-ui-tests`, xvfb present), NOT in sandbox.

## Repo facts (verified 2026-10-19)
- Workspace root: `/home/openhands/workspace/project/dairypro` — fresh clone, clean git tree on `main`. Origin: `https://github.com/AvinashBanVSE/dairypro.git`.
- Monorepo: `backend/` (Laravel 12 + PostgreSQL, 315 PHP files, 57 migrations, **218 unique routes** in `routes/api.php` — the earlier "159" figure is stale; 27 controllers, 10 of which have zero route coverage per `BACKEND_TEST_COVERAGE_REPORT.md`), `frontend/` (React 18 + Vite, 97 src files), `DairyProApp/` (Kotlin/Compose/Hilt/Room/Retrofit, 51 .kt files), `e2e-tests/` (Playwright, 15+ spec files — now includes ui-01…ui-14 series).
- Root `README.md` points to a `DOCUMENTATION/` folder that **does not exist** in this clone — the real operating reference is `AGENTS.md` (setup, DB creds, test order, server ports).
- `AGENTS.md` is the authoritative setup/test guide. Key quirks: use port 8080 for `php artisan serve` (8000 is taken by Agent Canvas static server); backend at 127.0.0.1:8080; frontend dev at 5173.

## Fresh-clone state (as of 2026-10-19)
- `backend/vendor`, `frontend/node_modules`, `e2e-tests/node_modules` all **missing** → tooling (PHP, composer, psql, PostgreSQL) not installed in sandbox; node/npm are present.
- No `backend/.env` (only `.env.example` exists). DB creds: `dairypro_user` / `secret@123`, databases `dairy_pro` and `dairy_pro_test`.
- Portal owner seed: phone `7507980750` / `Avinash@1003`. Business owners: `9000000001`/`9000000002`, password `Password@123`.

## Git config (fixed 2026-10-19)
- Repo-local identity set: `user.name=openhands`, `user.email=openhands@all-hands.dev` (was missing → commits would fail). `core.editor` = no-editor guard (no vi/nano; `GIT_EDITOR=code --wait` env set but `code` not in PATH — only matters if an editor is launched interactively).
- No global `~/.gitconfig`, no `/etc/gitconfig` (OK). No credential.helper / no ~/.ssh / gh not logged in → **no push capability to origin yet**; needed for git-sync.
- Remote: `origin https://github.com/AvinashBanVSE/dairypro.git`, branch `main` tracks `origin/main`. No custom hooks, no .gitattributes, no git-lfs (pack 1.47 MiB, fine).
- **Push credential (2026-10-20, user-supplied PAT):** stored ONLY in `~/.git-credentials` (mode 600, `umask 077`), helper `store` set repo-locally (`.git/config`, not global). No token in git config or in any memory file. Push verified `77ed3f6..f4cf65d`. Rotate by overwriting `~/.git-credentials`; delete file to revert to prompting. The server-side git-sync PAT is separate (on the automation backend, only pushes `automations/`).

## Automation / git-sync (verified 2026-10-19)
- `openhands-automation` skill covers git-sync. Backend `https://192.168.1.235/api/automation/v1` reachable (docs+openapi 200), auth `X-Session-API-Key: $OPENHANDS_AUTOMATION_API_KEY`.
- Git-sync endpoints: `GET /git-sync/status`, `PUT /git-sync/config`, `POST /git-sync/check`, `POST /git-sync/sync`. Config fields: `enabled`, `interval_seconds` (0=manual-only), `repo_url`, `branch`, `path`, `token` (GitHub PAT), `encryption_key`, `author_name`, `author_email`.
- Current status: `enabled=false`, repo_url empty, branch main, path `automations`. Zero automations registered. Config UI: `https://192.168.1.235/canvas/automations/git-sync`.
- **ACTIVE (configured 2026-10-19)**: `enabled=true`, repo_url `https://github.com/AvinashBanVSE/dairypro.git`, branch `main`, path `automations`, `interval_seconds=3600` (60 min), author `AvinashBan <a7507980750@gmail.com>`, token=gith**_PAT (user-supplied, server-side only, `token` returned as `null` in GET). First sync succeeded: `last_synced_commit=ed8835b` matching remote main HEAD. `dirty_count=0` → `automations/` dir not yet created on remote; it will appear when automation changes exist.

## Test servers (NOT production — verified 2026-10-20; full doc: `TEST_SERVERS.md` in repo root)
- **⚠️ Scope (user-clarified): these are OUR OWN LOCAL TEST MACHINES, not production hosts.** Their purpose is to
  observe/reproduce what happens in production and to diagnose problems there — they serve no live customers.
- **api-backend 192.168.1.230** (`API-Backend`): Laravel API + PostgreSQL 16. nginx :8010 → `/var/www/dairypro-backend/backend/public`; PHP 8.3-FPM; DB `dairy_pro` on 127.0.0.1:5432. Health: `GET :8010/` → 200 `{"message":"DairyPro API is running"}`. Note: `.env` has `APP_ENV=production` (artifact; app is LAN-only).
- **api-frontend 192.168.1.231** (`Web-Frontend`): SPA static host, nginx :80 → `/var/www/dairypro-frontend/frontend/dist`; `location /api/` proxies to `http://192.168.1.230:8010` (single origin, no CORS).
- Both: user `avinash` (NOPASSWD sudo). Password is stored OFF-repo at `~/.dairypro-ssh-cred` (mode 600; each line `avinash@<IP> <password>`) — NEVER record the password in memory/docs/repo. Deploy dirs are git clones, branch `main`.
- **Auto-deploy watchers:** systemd template `dairypro-watcher@.service` → `/usr/local/bin/dairypro-watcher.sh <backend|frontend>` (every 60 s fetch origin/main, diff HEAD, run `/usr/local/bin/deploy-<role>.sh`). Logs: `/var/log/dairypro-watcher.log` (errors/deploys only — silence=healthy) and `/var/log/dairypro-deploy.log`.
- **Auth (migrated 2026-10-20 from HTTPS+store to SSH):** remote `origin git@github.com:AvinashBanVSE/dairypro.git`; keys `~/.ssh/dairypro_deploy_backend` / `_frontend` (ed25519, read-only GitHub deploy keys ids 167032571 / 167032573). `~/.ssh/config` has `Host github.com ... IdentityFile ... IdentitiesOnly yes`. Empty `.git-credentials` files removed.
- **Incident 2026-10-19 16:29 UTC:** both servers' `.git-credentials` emptied ~8 s apart with no in-server cause (no ssh/cron/agent) → likely external management action; root cause still unexplained.
- **git-sync** (`https://192.168.1.235`, `/api/automation/v1`, header `X-Session-API-Key`) is configured to push `automations/` to `main` hourly (author AvinashBan) — this triggers no-op deploys on both watchers; mitigation documented in TEST_SERVERS.md §7.
- **Remote access rules (user-defined 2026-10-21):** Tests run ONLY on the test servers (230/231) via the
  password in `~/.dairypro-ssh-cred` (sshpass, since agent's pubkey is not deployed). NEVER attempt SSH from the
  sandbox to other/unknown Windows hosts — those test runners are out of reach. Connection method is
  **password-based** only; no agent SSH key is installed on the servers.
- **Pre-test log wipe (user-required before e2e):** clear backend + frontend logs BEFORE running the UI suite so
  fresh errors are easy to spot. Backend: `/var/www/dairypro-backend/backend/storage/logs/laravel.log`
  (truncate via sudo). Frontend: nginx logs (`/var/log/nginx/access.log`, `error.log` — frontend proxies /api to
  230:8010). Do this immediately before each e2e run, not during.

## Option B — readable codes (implemented 2026-10-21; FULLY VERIFIED on 230/231)
- Single source: `backend/app/Services/CodeGeneratorService.php` (acronym/sequence/collision-retry).
- Formats: business `{acronym}-{NNN}` (global), branch `{biz}-{MAIN|acronym}-{NNN}` (per business), customer `CUST-{biz}-{NNN}` / supplier `SUP-{biz}-{NNN}` (per business).
- Uniqueness now **per business** for branch/customer/supplier codes (3 new migrations `2026_10_19_0001..0003*_make_*_codes_unique_per_business.php` — relaxations of old global unique).
- Entry points auto-gen: Business::boot creating hook, BranchController::store, CustomerController::store, CustomerImportController, PopulateBranchDataJob, SupplierController::store. Frontend: supplier + branch code fields optional with help text.
- e2e re-pointed: `getByPlaceholder(/auto-generated if left blank/)` (was `SUP001`/`Enter branch code (e.g., MAIN)`).
- **Verification (done on servers):** full backend suite **313/313 passed (1026 assertions)** on 230;
  `tsc && vite build` exit 0 + `SUP001` = 0 in src & dist on 231. Both servers on `origin/main` @ `38a8828`, git clean.
- **Critical fix**: Portal owner/staff may not carry `business_id` on user row; controllers now resolve it from branch context (`$user->business_id ?? Branch::find($branchId)?->business_id`) to avoid TypeError in code generation.
- **Known gotcha found**: CSV import had a `$branch`-before-assignment bug (fixed `38a8828`); watch unit-test NOT NULL fields (`customer_history.changed_by`, `suppliers.address`) when writing raw model tests.
- SSH creds for 230/231 (`avinash`, password) stored at `~/.dairypro-ssh-cred` (mode 600) + `~/.ssh/config` aliases; do NOT put password in memory.
- See daily log `2026-10-21.md` for full file list + verification notes + server ops lessons (incl. never scp onto deploy dirs).

## Useful details
- Root audit reports (`AUDIT_REPORT_FINAL.md` etc., dated 2026-10-11, verified against commit `382db91`) contain pre-existing verification of stack/tenancy model.
- Android Google Maps key is a placeholder (`YOUR_GOOGLE_MAPS_API_KEY`) in `DairyProApp/app/src/main/AndroidManifest.xml`.
- **E2E suite (2026-10-21):** old specs (`s01`–`s10`, `portal-setup`, `business-owner-*`, total 15) were **removed**
  by the user and replaced with **14 new `ui-01`…`ui-14` specs** under `e2e-tests/tests/` + shared helpers
  (`fixtures/helpers.ts`: `loginAs` waits for `/users/accessible-resources`, `paceLogin` rate-limit guard,
  `selectBusinessOption/selectBranchOption/expandNavGroup`; `fixtures/monitor.ts`: console/network monitor +
  `assertCleanMonitor` with known-500 ignore list). Default run excludes the old names via `testIgnore`.
  New tests were authored against **Option B code formats** — `ui-07` still uses the OLD branch placeholder
  `Enter branch code (e.g., MAIN)` while source now says `Enter branch code (auto-generates if left blank)`
  → that locator will FAIL (0 matches) until fixed.
- These tests were last run on **external Windows hosts on the LAN that the sandbox cannot reach**; the code
  changes since then (supplier/branch/customer code formats) are the prime suspects for new failures.

## Mandatory AI coding rules (2026-10-23)
- User mandated a full ruleset ("AI CODING AGENT — MANDATORY CODE MODIFICATION RULES", 10 sections / 85 rules / 9 top principles) binding **every** AI and **every** conversation in this project, incl. sub-agents/cloud delegates.
- Implemented by appending `## Mandatory AI Coding Rules (all conversations)` to the END of repo-root `AGENTS.md` (122 insertions; 1 deletion was just EOF newline fix). Root `AGENTS.md` is the only instruction file and the guaranteed injection point.
- Nothing else touched: no code/config/DB/test changes, no commit. Full rationale + verification in daily log `2026-10-23.md`.

See daily log `2026-10-19.md` for session notes.
## Coverage docs (2026-10-22, RECONCILED)
- `BACKEND_TEST_COVERAGE_REPORT.md` + `BACKEND_TEST_COVERAGE_VERIFICATION.md` were reconciled by an independent re-parse. **Final figures (both docs agree):** 218 unique routes (216 controller-backed + 2 closures), 64 test endpoints, **61/216 = 28.2% covered**, 367 test methods, 1005 assertions, 27 controllers (10 zero-coverage, 3 full), 29 status-only tests (7 positive). Per-controller: DeliveryController 7/10, UserController 3/10, PaymentController 2/5.
- Verification v1's "63 endpoints / 60 covered / DOC-1 store() error" were ITS OWN parser bugs (apostrophe-URL in `SecurityTest.php:58`; mis-quotation of §8.5) — corrected in the docs; report's numbers were closer to truth than v1's.
- See daily log `2026-10-22.md` for full reconciliation detail.

## Remediation tests (2026-10-22, Task C) — coverage 28.2% → 41.7%
- 6 new test files in `backend/tests/Feature/` (SystemSetting, Permission, Supplier, SupplierPayment, SupplierMonthlyPayment, Route). Full suite on 230: **377 passed (1283 assertions)** — up from baseline 313/313.
- 3 code bugs were discovered by the new tests, then **FIXED** (user approved code changes): `SupplierController::search()` (InputBag→string 500, fixed via `input('query')`), `SupplierLedgerService` missing `recordSupplierPayment()`/`getPaymentStats()`/`reverseSupplierPayment()` (all added — store/statistics/destroy were 500), and `SupplierMonthlyPaymentController::index()` missing `authorize('viewAny')` (counter_staff/delivery_staff could read financial data — security). Fix commit `995f0f0`.
- Remaining zero-coverage controllers (deferred, need complex fixtures): GoodsReceipt (0/10), PurchaseOrder (0/10), RawMaterialProcessing (0/8), SupplierMonthlyStatement (0/8).
- New coverage parser: `/tmp/coverage_final3.py` (regex route-pattern matching; literal test URLs match `{param}` routes). See daily log 2026-10-22 Session B for test-creation gotchas.
## Reports coverage (2026-10-22)
- ReportController (11 routes) now 100% covered — commit `7491e4c` fixed 5 real bugs there (see `2026-10-22.md`): `sales()` relation name, strict-types `round()` on PG SUM strings, `quantity_available`→`package_count`, `invoices()` aggregate needing `reorder()`, `export()` `filters ?? []`.
- Full backend suite on 230: **469 tests / 1598 assertions green** (was 439/1431).

## Phase B implementation (2026-10-23, Session B)
- **D4 fixed (Option B):** new `EnforceBodyBranchContext` middleware (alias `enforce.body.branch`) on 6 write routes (`POST /inventory/add-stock|adjust-stock`, `/payments`, `/pos`, `/purchase-orders`, `/goods-receipts`). Foreign branch→403, non-UUID→400, nonexistent→404. **`Str::isUuid` guard MUST precede `Branch::find()`** — the lookup itself 500s on a malformed UUID.
- **F-02 fixed:** new `ValidateContextHeaders` middleware in `bootstrap/app.php` api-prepend, **before** `HandlePortalOwnerContext`.
- **Laravel 12 ordering gotcha:** route-level middleware (`enforce.business`) runs BEFORE global api prepend. So F-02 is only reachable for actors passing those gates (chiefly portal owners) — which is exactly the exposed path. Don't expect the global prepend to fire for business owners.
- **New tests:** `BodyBranchContextTest` (6), `ContextHeaderValidationTest` (5). NOT RUN — no PHP in sandbox.
- **7 controllers still keep their raw body fallback** (deliberate): `InventoryController`/`InvoiceController`/`RouteController` don't import `ValidateBranchContext`, and importing it would shadow their private `getBranchId()` with an incompatible one. Middleware covers all 5 confirmed write paths instead.
- **Mistake to avoid:** `git checkout -- <file>` reverts to HEAD, NOT the session-start working tree. It destroyed 2 uncommitted hunks (POSController/PaymentController); both reconstructed. Always check `git status --short <file>` first.

## DairyPro frontend TS gotchas (learned 2026-10-26)
- `apiService.get<T>(url, params)` in `frontend/src/services/api.ts:105` returns `Promise<ApiResponse<T>>` (already wrapped). In `useQuery`, do NOT pass `ApiResponse<T>` as the type param, and do NOT unwrap `.data` in the queryFn — just return the response. Otherwise TS2769.
- Optional relations (e.g. `gr.purchase_order` in `GoodsReceipt`) trigger TS18049 on access. Extract to a typed local const for narrowing: `const po: {id:string; order_number:string}|null = gr.purchase_order ?? null`.
- `useEffect`/`useMemo`/`useState` all need explicit imports from `'react'` — React 17+ JSX transform doesn't auto-export hooks.
- `npm run build` = `tsc && vite build`; `npx tsc --noEmit` is the fast CI-check.
- CSRF on POST endpoints: without `X-Requested-With: XMLHttpRequest` header, Laravel returns 302 redirect instead of 4xx JSON. Axios adds this automatically; curl needs it explicit.
- Frontend bundle hash after commit `44c22f1`: `index-hdDsBm9A.js` on 192.168.1.231.

## Auto-deploy verification (2026-10-26 19:38 UTC)
- Watcher @backend (pid 300, up 2d) recovered after 19:32 git-reset cleanup of stale working tree.
- Deploy 8d2732d -> 5c620b3 succeeded end-to-end at 19:35:53 UTC (fetch→pull→composer→migrate→reload→health).
- Backend + frontend healthy; supplier_id exposed, sent_at removed, /send returns 404.

## PO page improvement (2026-10-19 evening) — UNCOMMITTED, awaiting authorization
- 10 modified files (4 backend: ProductVariantResource, ProductController, PurchaseOrderController, PurchaseOrderService; 6 frontend: PurchaseOrderFormPage, ProductsPage, GoodsReceiptFormPage, RawMaterialProcessingFormPage, SupplierMonthlyStatementDetailsPage, types/index.ts). Branch `main`, HEAD `5b091e6`, clean except these. 4 untracked report MDs left untouched.
- Purchase price type `purchase` now fully wired: backend setPrice/priceHistory/show/update accept it; ProductVariantResource exposes it; PO form auto-fills unit_cost from purchase_price; ProductsPage create/edit/list/view/history handle it.
- PO date rules: order_date >= today (store), expected_delivery >= max(order_date, today); edit keeps supplier/order_date immutable (not sent, disabled); rule 6 preserved (Notes-only updates not rejected for historical order_date).
- PO backend hardening: `authorize('create')` in store(); supplier/product branch-or-business ownership check (`validatePurchaseOrderData(..., $branchId)` + `belongsToPoContext()`).
- **OPEN FOLLOW-UP:** ui-12 — draft POs not GRN-eligible; `getPendingPurchaseOrders` filters `whereIn('status',['confirmed','partial'])`. Deliberately NOT changed (out of PO-page scope; policy decision needed).
- **VERIFY AFTER PUSH** (on servers; NOT runnable in sandbox): `php artisan test` on 230; Playwright in `dairypro-ui-tests` on 231.
- **HARD RULE:** commit+push triggers auto-deploy watcher. MUST get explicit user authorization before any commit/push.

## PO purchase-price + ownership/date hardening — COMMITTED & PUSHED (2026-10-19)
- Commits: `9c775e8` (14 code/test files) + `a738439` (memory). Pushed to `origin main` (`5b091e6..a738439`). Both test servers should now be at `a738439` (watcher auto-deploy; TEST_SERVERS.md runbook "Expected HEAD ed8835b" is stale).
- Decision 1 applied: `PurchaseOrderService::belongsToPoContext` = exact-branch-only (`$recordBranchId === $branchId`); removed business-fallback + unused Branch import + unused params. Decision 2 applied: ProductsPage edit only POSTs purchase price when actually changed.
- Tests added & committed: PO cross-branch supplier/product reject (400), past order_date & delivery<order reject (422), update preserves unchanged historical delivery date / rejects changed past (rule 6); purchase price unit + API tests.
- Backend deploy uses `composer install --no-dev` → PHPUnit/Pest NOT installed on 230 → watcher does NOT run tests. Tests are a manual SSH step.
- BLOCKER: running backend (`php artisan test` on 230) + Playwright (231) tests needs SSH (owner's password/private key); sandbox has no SSH key, no composer, no postgres. Push+deploy complete; tests pending SSH access.
- Verify-after-deploy: `curl -s http://127.0.0.1:8010/` (backend, 200), `curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/` (frontend, 200); `sudo tail /var/log/dairypro-deploy.log`.
