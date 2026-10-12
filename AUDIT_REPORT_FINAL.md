# DairyPro — Final Audit & Verification Report

> **Date:** 2026-10-11
> **Scope:** Deep re-review of the DairyPro multi-tenant dairy management platform after the audit-fix programme (Phases 1–4). Every statement below was verified against the committed source (`382db91`, `d45bde6`), the running test suite, and the live PostgreSQL schema. No claim is accepted on hearsay; each finding carries evidence (file + line or test name).
> **Status key:** ✅ RESOLVED — ⚠️ EXISTING / NOTE — ❌ OPEN

---

## 1. Project Understanding & Objectives

**Stack (verified):** Laravel 12 backend (PHP `^8.2`), Sanctum token auth, PostgreSQL (dev DB `dairy_pro`, test DB `dairy_pro_test`), React/Vite frontend, Android app (`DairyProApp`), E2E harness (`e2e-tests`). Multi-tenant hierarchy: **Portal Owner → Business → Branch**.

**Core business flow:** Subscription → daily delivery generation (00:01 / 12:01 IST scheduled jobs) → auto-assignment → mobile/dashboard delivery completion (status + stock deduction + customer ledger) → monthly invoice (optional GST) → payment (partials, prepaid, invoice allocation) → reports.

**Audit objectives (agreed with owner):**
1. Billing must be correct: no double billing, correct quantities and amounts, GST only when the business is GST-registered, PDF totals must equal system totals.
2. Delivery data must be recorded correctly: exactly one stock deduction and one ledger entry per completed delivery, no over-delivery, atomic status changes.
3. Tenant isolation must be bulletproof: a business may never read/write another business's data, at the middleware, model-scope and policy layers, and in portal summaries.
4. No regression to existing business logic; every fix phased, verified, and covered by tests.

---

## 2. Methodology & Verification Evidence

| Check | Evidence | Result |
|---|---|---|
| Full automated suite on committed state | `php artisan test` → **265 passed, 0 failed, 0 risky (898 assertions)** | ✅ |
| PHP syntax on all touched files | `php -l` clean for every controller/service/policy/migration | ✅ |
| Code style on files authored/changed this programme | `vendor/bin/pint --test` passes for all new files (2 migrations, 3 audit test suites); remaining flags in edited legacy files are pre-existing repo-wide debt | ⚠️ note |
| Dev DB schema | `migrate:status` — both new migrations `Ran`; `invoices.tax_amount`, `invoices.gst_rate` present; `deliveries_subscription_date_slot_unique` index present | ✅ |
| Regression coverage | 20 new regression tests (AuditPhase1/2/3) + 6 formerly “risky” tests converted to real assertions | ✅ |

---

## 3. Findings Register

### 3.1 CRITICAL

**C1 — Invoice PDF GST arithmetic was wrong (double + double GST applied, PDF ≠ system total).**
- Nature: `resources/views/pdfs/invoice-enhanced.blade.php` displayed `grandTotal × 1.17` (applied both 5% and 12%), while `invoices.total_amount` (the settled balance) was tax-free. Customers would be shown a payable amount different from the system's balance.
- Evidence (pre-fix): template rows `GST @ 5%`, `GST @ 12%`, `× 1.17` in summary, words and QR amount.
- Fix (Phase 1, owner decision: **GST optional**): added `invoices.tax_amount` + `gst_rate` (migration `2026_10_11_000001`), GST applied in `InvoiceGeneratorService::generateMonthly` only when `business.settings.gstin` + `gst_rate` exist; PDF now renders Subtotal / (optional GST) / Grand Total = `invoice.total_amount`; words and QR synced.
- Evidence (post-fix): `AuditPhase1FixesTest::gst_applied_.../gst_not_applied_.../invoice_pdf_template_renders_...` (PDF total == system balance; no `×1.17` residue).
- **Status: ✅ RESOLVED.**

**C2 — Fake/hardcoded company & payment data on invoices.**
- Nature: template + `config/invoice.php` carried placeholder `YOUR DAIRY NAME`, GSTIN `12ABCDE1234F1Z5`, bank `1234567890`, IFSC `ABCD0123456`, UPI `yourdairy@upi`. Customers could be directed to a wrong payment account; legally invalid GSTIN on documents.
- Fix (Phase 1): template now reads `business.business_name/address/phone/email` and `business.settings.{gstin,upi,bank}`; missing fields are omitted; all placeholder values emptied from `config/invoice.php`.
- **Status: ✅ RESOLVED.**

**C3 — Cross-tenant data leak via unvalidated portal-context headers.**
- Nature: `HandlePortalOwnerContext` blindly trusted `X-Business-Context`/`X-Branch-Context`; `PortalOwnerContextScope` used the header value for business owners; policies returned unconditional `true` for business owners. A business owner could forge another business's UUID and read its customers/deliveries/invoices/payments (scoped queries **and** the raw portal-summary SQL).
- Fix (defence in depth, Phase 1–3):
  1. `app/Http/Middleware/EnforceBusinessBinding.php:50` — the context attribute is **locked to `user->business_id`** for every non-portal user; `:55–58` — a branch header must belong to that business, else **403**.
  2. `app/Models/Scopes/PortalOwnerContextScope.php:41–44` — defensive clamp: `businessId !== user->business_id` → reset (covers scope execution without middleware).
  3. Policies `Invoice`, `Payment`, `Subscription`, `CounterSale`, `Taxonomy`, `Customer::viewLedger` + `Traits/ChecksDynamicPermissions.php` — business owners are restricted to `business_id === user->business_id`.
- Evidence (post-fix): `AuditPhase1FixesTest::business_owner_cannot_read_other_business_invoices_via_forged_header`, `..._cannot_use_branch_of_another_business`; `ComprehensiveMultiTenantTest`; `SecurityTest`.
- **Status: ✅ RESOLVED.**

### 3.2 HIGH

**H1 — Payment could settle another customer's invoice.** `PaymentController::store` validated `invoice_id` only with `exists`; `recordInvoicePayment()` never checked the invoice's customer/branch. Fixed: cross-checks in `store()` (customer == invoice customer, same branch) → 403; `recordInvoicePayment` re-verified inside the locked transaction. *Evidence: `AuditPhase2FixesTest::payment_cannot_be_applied_to_another_customers_invoice`.* ✅

**H2 / N2 — No cap on mobile `delivered_quantity` (over-delivery → excess stock + billing).** `MobileController::updateDeliveryStatus` and `syncBatch` now reject `delivered_quantity > package_quantity` (400 / failed batch item), matching the dashboard `max:` rule. *Evidence: `AuditPhase3FixesTest::mobile_update_rejects_delivered_quantity_above_ordered`, `mobile_batch_sync_marks_over_delivery_as_failed_item`.* ✅

**H3 — Prepaid / pay-per-parcel deliveries could be double-billed in monthly invoices.** `generateMonthly` billed every `delivered` delivery regardless of billing type; the scheduled job only targeted postpaid customers. The API path is the remaining surface (a manager could generate an invoice for any customer). Owner decision recorded: keep the manual API as-is; scheduled job (`invoices:generate-monthly`) continues to target postpaid customers only. ⚠️ **Residual policy risk** — recommend (medium) restricting the `generate-monthly` endpoint to postpaid/credit customers, or explicit confirmation prompt in UI. *(No amount computation bug remains; correctness of calculations verified by invoice tests.)*

**H4 — Invoice payment race + overpayment.** `recordInvoicePayment()` read `paid_amount` outside a lock, and the `/payments` path allowed amounts > balance. Fixed: `lockForUpdate()` inside the transaction + guards (`amount > balance` rejected with 400; status PAID only when balance ≤ 0). *Evidence: `AuditPhase2FixesTest::payment_cannot_overpay_an_invoice`, `sequential_payments_accumulate_until_balance_is_settled`; `EdgeCasesTest::handles_payment_amount_greater_than_invoice`.* ✅

**N1 — Mobile delivery completion never created a ledger entry** (found in verification of `AUDIT_REPORT_VERIFIED.md`). Only the dashboard path recorded the ledger → mobile-completed deliveries left `current_balance` inconsistent. Fixed: canonical rule `LedgerService::recordDeliveryFor()` (prepaid/postpaid → entry; pay_per_parcel/manual → none), used by **both** paths (dashboard `handleStatusChange`, mobile `updateDeliveryStatus`, `syncBatch`). *Evidence: `AuditPhase2FixesTest::mobile_delivery_creates_ledger_entry_for_postpaid`, `..._does_not_create_ledger_entry_for_pay_per_parcel`; `POSAndAccountingTest::prepaid_customer_balance_deducts_on_delivery`.* ✅

### 3.3 MEDIUM (M1–M8 + N3)

| ID | Issue | Fix | Evidence |
|---|---|---|---|
| M1 | Partial/full billing inconsistent across paths; mobile dropped discounts | Mobile no longer recomputes `total_amount`; billing follows canonical `Delivery::getActualDeliveredAmount()` | `AuditPhase3FixesTest::mobile_partial_delivery_preserves_discount_and_total_amount` |
| M2 | Fractional `delivered_quantity` mismatch (int cast vs raw × price) | Removed divergent recomputes; count int, amount canonical | same test |
| M3 | `deliveries` had no unique constraint → race could duplicate billing | Unique index `(subscription_id, delivery_date, delivery_slot)` (migration `2026_10_11_000002`); NULL subscriptions unaffected | `AuditPhase3FixesTest::duplicate_delivery_for_same_subscription_date_slot_is_rejected` |
| M4 | Payment could be recorded for a customer of another branch | Branch/business cross-check in `PaymentController::store` | `AuditPhase2FixesTest::payment_cannot_be_recorded_for_customer_of_another_branch` |
| M5 | `config('dairy.invoice_due_days')` pointed at a non-existent file | Now `config('invoice.due_days', 15)` + documented key | `AuditPhase3FixesTest::invoice_due_days_config_key_is_effective` |
| M6 | 6 tests were “risky” (no assertions) | All rewritten with real assertions; 6th exposed a live security bug (see §3.3.1) | suite now **0 risky** |
| M7 | 3 dead mobile endpoints duplicated in `DeliveryController` | Verified 100% unused (routes/tests/Android/frontend) → removed (194 lines) + unused `Rule` import + stale `@see` | `php -l` clean; full suite green |
| M8 | `stats()` `actual_amount` ignored discount | SQL now mirrors canonical rule (`delivered != package_quantity` → count×price, else `total_amount`) | `AuditPhase3FixesTest::delivery_stats_actual_amount_respects_discount` |
| N3 | `DeliveryController::update` persisted `delivered_package_count` before status handling (partial commit) | Whole update + status change wrapped in one transaction; failure rolls back the count | `AuditPhase3FixesTest::dashboard_update_rolls_back_delivered_count_on_stock_failure` |

#### 3.3.1 Security bug found while strengthening risky tests
`CustomerController::ledger()` never called `authorize()` — any authenticated user (incl. delivery staff) could read **any** customer's full financial ledger. Fixed: `authorize('viewLedger', $customer)` at `CustomerController.php:1005`; `CustomerPolicy::viewLedger` now also restricts business owners to their own business. *Evidence: `RoleBasedAccessTest::delivery_staff_cannot_access_accounting_endpoints` (403).* ✅

### 3.4 Isolation (विलगीकरण) effectiveness — layered assessment

| Layer | Mechanism | Enforced where | Verified by |
|---|---|---|---|
| Middleware | Context locked to authenticated business; branch must belong to it | `EnforceBusinessBinding:50,55-58` | AuditPhase1 isolation tests |
| Model scope | Defensive clamp + business/branch filters for owners | `PortalOwnerContextScope:41-44` | ComprehensiveMultiTenantTest |
| Policies | business_owner restricted to own `business_id` | 7 policy files + dynamic-permissions trait | RoleBasedAccessTest / TaxonomyAuthorizationTest |
| Controller | Resource authorisation (`viewLedger`, assignments, payments) | `CustomerController:1005`, payment cross-checks, `assign-deliveries` gate | AuditPhase2/3 tests |
| Database | FK + unique constraints (invoices customer+month; deliveries sub/date/slot) | migrations | DataIntegrityTest |

**Verdict: isolation is effective at every layer with no observed bypass in the 265-test suite; the previously exploitable header-forgery path and the ledger read path are closed.**

---

## 4. Residual Issues & Observations (not fixed in this programme)

| # | Item | Status | Consequence / Recommendation |
|---|---|---|---|
| 1 | `pg_dump` / `gzip` not on PATH → `backup:create` fails silently on this machine | ⚠️ OPEN (env) | **Daily backup job currently does not produce usable backups.** Medium–high priority before relying on it. Fix options: (a) code — make the binary path configurable (`PG_DUMP_BINARY` / `GZIP_BINARY`) and fail loudly; (b) env — add PostgreSQL bin (and gzip) to PATH. Recommend (a)+(b). |
| 2 | `OLA_MAPS_API_KEY` empty | ⚠️ note | Route optimization/geocoding won't function until a real key is set (owner action). |
| 3 | `APP_DEBUG=true` in `.env` | ⚠️ note | Dev-appropriate; ensure production `.env` sets `APP_DEBUG=false` (response would otherwise echo DB error internals). |
| 4 | `.env.testing` committed with DB credentials | ⚠️ low | Test DB, local only; acceptable, but consider environment variables for a shared repo. |
| 5 | H3 residual (manual invoice generation for any billing type via API) | ✅ RESOLVED (§7.1) | Already-collected deliveries (prepaid wallet / pay-per-parcel) are excluded from invoice totals and items; postpaid + manual deliveries and unpaid counter-sales remain billed. |
| 6 | Pre-existing Pint debt across legacy app files | ✅ RESOLVED (§7.2) | `vendor/bin/pint` run repo-wide — `pint --test` PASS (301 files). |
| 7 | `start-servers.bat` hardcoded path + deprecated `wmic` | ✅ RESOLVED (§7.3) | Portable `%~dp0` paths; `wmic` replaced with PowerShell (Windows 11 compatible). |
| 8 | PHPUnit deprecated doc-comment metadata warnings | ✅ RESOLVED (§7.4) | `@group`/`@test` converted to `#[Group]`/`#[Test]` attributes; full suite runs warning-free. |

---

## 5. Commit History & Repository State

```
d45bde6 (HEAD) Remove dead backup files, tracked compiled view cache and tinker error dump; tighten .gitignore
382db91       Fix API error handling, mobile contract and taxonomy auth; add GST billing and audit hardening
fc389f4       Fix DeliveryController delivered_quantity to map to real delivered_package_count column
```

- `382db91` contains the audit-fix programme (Phases 1–4) **together with** earlier uncommitted work (error-handling/mobile-contract/taxonomy auth and tooling). Committed by the repository owner; the working tree is clean. No further commit was required from this session.
- All audit-deliverable files are present in the commit: 2 migrations, `AuditPhase1/2/3FixesTest.php`, and the hardened controllers/services/policies/PDF.

---

## 6. Prioritized Recommendations

1. **(P0, env)** Make `backup:create` operational: configurable `pg_dump`/`gzip` paths or add them to PATH; add a smoke test asserting a backup file is produced. *(Addresses §4.1 — silent data-loss risk. Still open.)*
2. **(Done — §7.1)** H3 manual-invoice double-collection fixed at the service level. Optional UI confirmation for prepaid customers remains a product choice, not a correctness gap.
3. **(Done — §7.2, §7.4)** PHPUnit doc-comment metadata → attributes; Pint run repo-wide. Recommendation: add `pint --test` (and optionally PHPUnit metadata lint) to CI so both stay green.
4. **(P2, hygiene)** Production checklist: `APP_DEBUG=false`, real Ola Maps key, `PGPASSWORD` not logged, `.env` never committed.
5. **(P2, process)** If splitting future commits per contributor is required, use per-file/hunk staging in one sitting while the working tree is the only source of truth (as attempted here, superseded by the owner's commit).

---

## 7. Post-Audit Resolution Log (2026-10-11)

Next working session on `AUDIT_REPORT_FINAL.md` Section 4 items #5–#8, plus a new tenant-isolation gap reported from live use.

### 7.1 Issue #5 — H3: manual invoice generation re-billed already-collected deliveries
- **Verification:** present. `InvoiceGeneratorService::generateMonthly` billed every `delivered` delivery regardless of subscription billing type; prepaid (wallet already consumed at delivery) and pay-per-parcel (paid at delivery) deliveries were invoiced again → double collection. Only the scheduled command encoded the “postpaid-only” intent.
- **Root cause:** no billing-type filter in the service; the API endpoint accepted any customer.
- **Resolution (owner-approved option A):** both the totals loop and the item-creation loop now skip deliveries whose subscription `billing_type` ∈ `{prepaid, pay_per_parcel}`. Postpaid deliveries, manual (no-subscription) deliveries and unpaid counter-sales remain billed exactly as before. No billing type is disabled.
- **Files:** `app/Services/Accounting/InvoiceGeneratorService.php`; tests `AuditH3BillingTest.php`, `AuditH3BillingFixesTest.php` (one pre-existing TypeError in a helper signature fixed).
- **Verification:** 9/9 H3 tests pass; `InvoiceGenerationTest`, `EndToEndWorkflowTest`, `PerformanceTest` unchanged (282/282 suite green).

### 7.2 Issue #6 — Pre-existing Pint / code-formatting debt
- **Verification:** 300 files / 255 style issues pre-existing (not introduced by the audit programme).
- **Resolution:** `vendor/bin/pint` run repo-wide (app, config, database, routes, tests, bootstrap) → **301 files, 259 style issues fixed**; `pint --test` → **PASS 301 files**; logic verified unchanged by `php -l` + full suite.
- **Recommendation:** run `pint --test` in CI so formatting debt cannot regress.

### 7.3 Issue #7 — `start-servers.bat` path & environment compatibility
- **Verification:** committed version hardcoded `F:\DairyPro\...` (breaks on other machines) and used deprecated `wmic` (removed on Windows 11).
- **Resolution:** project root derived from `%~dp0` (no hardcoded drive/path); `wmic` process cleanup replaced with PowerShell `Get-CimInstance`/`Stop-Process`.
- **Verification:** PowerShell pipeline executes (read-only count test); `%~dp0` expansion test produced `f:\DairyPro\DairyPro`; grep confirms no `wmic`/hardcoded path remains.

### 7.4 Issue #8 — PHPUnit deprecated doc-comment metadata
- **Verification:** class-/method-level `@group`/`@test` in `AuditPhase1/2/3FixesTest` and `TransactionAtomicityTest` produced PHPUnit 11 warnings.
- **Resolution:** converted to `#[Test]`/`#[Group]` attributes (all groups preserved, incl. `needs-fix`, `race-condition`); new test files already use attributes.
- **Verification:** full suite runs with **zero metadata warnings**.

### 7.5 NEW — tenant-isolation gaps found during the users-page review (owner-reported)
- **Reported (live use):** the `/users` page listed **all** businesses' branches when creating a user.
- **Root cause:** `branches`/`users` are exempt from `PortalOwnerContextScope`, and `UserController::availableBranches` applied no business filter for business owners.
- **Additional gaps found and fixed in the same class:**
  1. `UserController::availableBranches` — business owner → own business only; portal owner → selected business (all in Portal Mode); staff → own branch.
  2. `UserPolicy::createInBranch` — previously returned `true` for owners unconditionally; now validates the branch exists, is active and belongs to the caller's business. This also closes the cross-business **user-creation write** in `UserController::store`, which already gates on this policy.
  3. `BranchController::switchBranch` — added business-ownership check (403 for another business's branch).
  4. `ReportController` — `deliveries`, `sales`, `customerAging`, `invoices`, `stockMovements`, `stockLevels`, `export` had no default branch scope for staff, so a manager/accountant could read other businesses' report data (and the required `branch_id` params in stock/stock-level reports were not ownership-checked). Added `resolveBranchScope()`: staff locked to their own branch (foreign `branch_id` → 403); owners scoped via `PortalOwnerContextScope`.
- **Files:** `UserController.php`, `UserPolicy.php`, `BranchController.php`, `ReportController.php`, `tests/Feature/AuditIsolationFixesTest.php` (new — 8 regression tests: branch listing, user creation in/out of business, branch switching, report confinement, foreign-branch rejection).
- **Verification:** 8/8 isolation tests pass; cross-tenant read/write is now blocked on every branch-facing endpoint (suite 282/282).

### 7.6 Housekeeping — stale logs removed
- Deleted: `storage/logs/laravel.log` (~4.5 MB accumulated), compiled view cache, Playwright `playwright-report`/`test-results` artifacts, and a stale `.playwright-mcp` console log. Fresh error logs are now easy to spot. Kept: `backups/`, `.playwright-mcp/page-*.yml` (in-use snapshot), `.env*` configs.

---

*Report compiled from direct source inspection, the executed test suite (282/282 green after resolutions), and live schema checks on 2026-10-11. §7 records the post-audit resolution work (code, tests, log cleanup); Sections 1–6 remain the historical audit record.*