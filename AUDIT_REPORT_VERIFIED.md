# DairyPro — Verified Full Audit Report

> **Date:** 2026-10-11
> **Method:** Every claim was verified directly against source code, database migrations, configuration files, and (where relevant) the live PostgreSQL database (constraint query + PDO connectivity). No claim is accepted on hearsay; each carries evidence (path + line + function).
> **Status key:** `✅ CONFIRMED` — `⚠️ PARTIAL / caveat` — `❌ INCORRECT`

---

## Table of Contents

1. [Project Understanding](#1-project-understanding)
2. [Service / Server Startup Procedure](#2-service--server-startup-procedure)
3. [CRITICAL (C1-C3)](#3-critical-c1-c3)
4. [HIGH (H1-H4)](#4-high-h1-h4)
5. [MEDIUM (M1-M8)](#5-medium-m1-m8)
6. [NEW Findings (N1-N4)](#6-new-findings-n1-n4)
7. [Corrections to the Original Report](#7-corrections-to-the-original-report)
8. [Verified-Correct Areas](#8-verified-correct-areas)
9. [Observations & Opinions](#9-observations--opinions)
10. [Prioritized Recommendations](#10-prioritized-recommendations)

---

## 1. Project Understanding

**Stack (confirmed):**
- **Laravel 12** backend at `DairyPro/` (PHP `^8.2`) — `composer.json`.
- React + Vite frontend at `frontend/`; Android app at `DairyProApp/`; E2E tests at `e2e-tests/`.
- Multi-tenant hierarchy: **Portal Owner → Business → Branch**.
- Authentication: Laravel Sanctum token (`laravel/sanctum: ^4.0`).
- Database: **PostgreSQL only** (pgsql driver, 127.0.0.1:5432).

**Core business flow:** Subscription → delivery generation (twice daily) → auto-assignment → mobile delivery update → stock deduction + customer ledger → monthly invoice → payment.

**Note:** The audit's "daily delivery generation" is technically **twice per day** (morning 00:01 and evening 12:01 IST).

---

## 2. Service / Server Startup Procedure

| Service | Command | Evidence | Result |
|---|---|---|---|
| Database | PostgreSQL `dairy_pro` (user `dairypro_user`) | `config/database.php` pgsql | ✅ |
| Backend | `php artisan serve` | `start-servers.bat`, `composer.json` | ✅ port 8000 |
| Queue worker | `php artisan queue:listen --tries=1` | `QUEUE_CONNECTION=database` (`config/queue.php`) | ✅ |
| Scheduler | `php artisan schedule:work` | `routes/console.php` — exactly **11** jobs | ✅ |
| Frontend | `npm run dev` | `start-servers.bat`, Vite | ✅ port 5173 |
| Tests | `composer test` | `phpunit.xml` + `.env.testing` → **PostgreSQL `dairy_pro_test`** | ✅ (live DB connectivity OK) |

### 2.1 Correction on `start-servers.bat`
- Original audit claimed the paths are hardcoded to `C:\xampp\htdocs\DairyPro` — **❌ INCORRECT.** The actual file uses:
  ```bat
  start "DairyPro Backend" cmd /k "cd /d F:\DairyPro\DairyPro && php artisan serve"
  start "DairyPro Frontend" cmd /k "cd /d F:\DairyPro\frontend && npm run dev"
  ```
  Paths match the current project location.
- **NEW:** There is **no `.env` file** in `DairyPro/` (only `.env.example` and `.env.testing`). Without it, commands such as `php artisan serve` will not run fully configured until a `.env` is created from `.env.example`.

### 2.2 The 11 scheduled jobs
All scheduling lives in `routes/console.php` (wired through `bootstrap/app.php`); there is **no** `app/Console/Kernel.php` (Laravel 11+ style).

1. `deliveries:generate-morning` — 00:01 IST
2. `deliveries:auto-assign-morning` — 00:06
3. `deliveries:generate-evening` — 12:01
4. `deliveries:auto-assign-evening` — 12:06
5. `prices:activate-scheduled` — 00:00
6. `stock:check-next-day-alert` — 18:00
7. `invoices:generate-monthly` — 1st of month 00:01
8. `backup:create` — 02:00
9. `backup:clean` — 03:00
10. `ledger:verify-balances --fix` — 04:00
11. `subscriptions:auto-renew` — 01:00

**Caveat:** The comment "Job 9 (Queue Worker) runs via Supervisor" is stale — none of the 11 jobs is a queue worker.

### 2.3 Ola Maps
`OLA_MAPS_API_KEY=` is blank in `.env.example`; `config/services.php` reads `env('OLA_MAPS_API_KEY')` with no default → `null`. Confirmed: route optimization/geocoding will not function.

---

## 3. CRITICAL (C1-C3) — all 3 CONFIRMED

### C1 — Invoice PDF GST arithmetic is wrong (× 1.17)
**Evidence — `resources/views/pdfs/invoice-enhanced.blade.php`:**
```php
$grandTotal * 0.05   // "GST @ 5%"
$grandTotal * 0.12   // "GST @ 12%"  — both applied
$grandTotal * 1.17   // "Total (including tax)"
$grandTotal * 1.17   // "Grand Total Payable"
```
"Amount in Words" and the QR amount are also `× 1.17`.

**CONFIRMED.** Applying both 5% and 12% GST is incorrect (each item carries a single rate). More importantly, the PDF total diverges from the system's invoice `balance`. A customer pays the PDF figure while the system recognizes only the original total → **financial mismatch and legally wrong GST.** Highly sensitive defect.

### C2 — Fake/hardcoded company data on invoices
**Evidence:** `invoice-enhanced.blade.php` and `config/invoice.php` carry placeholders: `YOUR DAIRY NAME`, `GSTIN 12ABCE1234F1Z5`, bank account `1234567890`, IFSC `ABCD0123456`, UPI `yourdairy@upi`, plus `config/invoice.php` `tax.default_rate = 0.17`.

**CONFIRMED.** Customers receiving invoices see incorrect GSTIN / bank details → risk of payments going to the wrong account.

### C3 — Cross-tenant data leak (unvalidated Portal context header)
**Evidence — `app/Http/Middleware/HandlePortalOwnerContext.php`:**
```php
$businessId = $request->header('X-Business-Context');
if ($businessId) { $request->attributes->set('portal_business_context', $businessId); }
```
The header is trusted blindly, with **no ownership check**.

**Evidence — `app/Models/Scopes/PortalOwnerContextScope.php`:** uses the header value as-is (for `business_owner` it only fills `business_id` from the user row when the header is absent); there is **no check** that the header's business belongs to the user. The final `where('business_id', $businessId)` can expose another tenant's rows.

**Evidence — `app/Policies/InvoicePolicy.php`:** `view/update/delete/send/download/markAsPaid` all return `true` for `business_owner`/`portal_owner`, with no business/branch check against the user.

**Additional:** Portal summary raw queries (`getPortalPaymentSummary`, `getPortalInvoiceSummary`, `getPortalDeliverySummary`) are driven purely by request context with no ownership validation.

**CONFIRMED:** a `business_owner` can send `X-Business-Context` with another business's UUID and read that tenant's customers/deliveries/invoices/payments. **This is the most severe tenant-isolation breach** — financial data exposed.

---

## 4. HIGH (H1-H4) — all 4 CONFIRMED

- **H1 — Payment applied to another customer's invoice.** `PaymentController::store` validates `invoice_id` only with `exists:invoices,id`; no check that the invoice belongs to the payment's customer. `recordInvoicePayment()` also performs no customer match. Customer A's money can settle Customer B's invoice → ledger credited to A, invoice paid for B.

- **H2 — Mobile update has no over-delivery cap.** Dashboard `DeliveryController::update` uses `max:` . `$delivery->package_quantity`; `MobileController::updateDeliveryStatus` and `syncBatch` validate only `numeric|min:0.001`. A staff member can record 100 delivered on a 10-unit order → excess stock deduction + excess billing. The two paths behave inconsistently.

- **H3 — Duplicate billing of prepaid / pay-per-parcel.** `InvoiceGeneratorService::generateMonthly` sums all `status === 'delivered'` deliveries with **no `billing_type` filter**. The scheduled job selects only postpaid customers, but (a) the API endpoint accepts any customer, and (b) mixed-billing customers have their prepaid deliveries billed anyway → double collection against already-spent prepaid wallet balances.

- **H4 — Invoice payment race + overpayment.** `recordInvoicePayment()` reads `Invoice::findOrFail()` outside a transaction, then does `paid_amount + amount` without `lockForUpdate` — two concurrent payments can read the same stale value and one is lost. The `/payments` path also has **no `amount <= balance` check**, allowing overpayment → negative balance. (Note: the alternate `/invoices/{id}/payment` path does enforce `max:invoice.balance`.)

---

## 5. MEDIUM (M1-M8) — 8/8 CONFIRMED

- **M1 — Discount lost on partial delivery.** `Delivery::getActualDeliveredAmount()` returns `unit_price * delivered_package_count` (ignoring discount) for partials, while full deliveries use `total_amount` (which includes discount). `MobileController` also recalculates `total_amount` ignoring discount; the dashboard path does not → the same delivery gets different amounts by path.
- **M2 — Fractional quantity inconsistency.** Sending `delivered_quantity: 1.5` → `(int)1.5 = 1` becomes `delivered_package_count`, but `total_amount = 1.5 × unit_price`. The DB column is integer (`Delivery` casts) → billing vs. stats mismatch.
- **M3 — Delivery generation race.** No `(subscription_id, delivery_date, delivery_slot)` unique constraint on `deliveries`; `DeliveryGeneratorService::generateForDate` does a check-then-insert (non-atomic) → concurrent calls can create duplicates → duplicate billing.
- **M4 — Payment against wrong branch.** `PaymentController::store` accepts any customer (only `exists`) with no cross-check that the customer is in the recorded branch/business → branch-level reconciliation errors.
- **M5 — Wrong config key.** `config('dairy.invoice_due_days', 15)` references `config/dairy.php`, which does **not exist**, so the value is always 15 (while the PDF text claims "within 10 days").
- **M6 — Known failing tests.** `TransactionAtomicityTest::test_customer_deletion_should_be_atomic` and `test_customer_restoration_should_be_atomic` are marked `@group needs-fix`.
- **M7 — Dead duplicate mobile endpoints.** `DeliveryController::assignedDeliveries / updateStatus / syncBatch` are defined but **not routed**; mobile routes point to `MobileController`. Fixing one path does not fix the other.
- **M8 — `stats()` ignores discount.** `DeliveryController::stats()` (the claim's "DashboardController" is a naming error) computes `actual_amount = delivered_package_count * unit_price`, omitting discount.

---

## 6. NEW Findings (N1-N4)

### N1 ⚠️ Mobile deliveries never create a ledger entry
`MobileController::updateDeliveryStatus` and `syncBatch` do **not** inject or call `LedgerService`. Stock is deducted (`StockMovementService::deductForDelivery`), but the customer ledger entry is never created. The dashboard path (`DeliveryController::handleStatusChange`) does create it.
> **Consequence:** deliveries completed from the mobile app produce no accounting entry → ledger imbalance. This serious defect was **absent from the original audit.**

- **N2 — Mobile over-delivery risk:** `delivered_quantity` lacks a `max` rule.
- **N3 — Partial commit:** `DeliveryController::update` writes `delivered_package_count` outside the transaction; if `handleStatusChange` fails, the quantity is persisted while status stays pending (minor).
- **N4 — Missing `.env`:** servers won't run fully configured; combined with the dead `dairy.*` key, the app runs on fallback values.

---

## 7. Corrections to the Original Report

| Original claim | Verified result |
|---|---|
| `start-servers.bat` paths hardcoded to `C:\xampp\...` | ❌ INCORRECT — actual uses `F:\DairyPro\...` |
| "Verified Correct": Customer ledger `(reference_type, reference_id)` unique constraint | ⚠️ PARTIAL — DB has only a **non-unique index**; app-level `exists()` check exists, but true concurrency can still duplicate |
| M8 "DashboardController::stats()" | ⚠️ Naming — the controller is `DeliveryController::stats()` |

---

## 8. Verified-Correct Areas

| Area | Verdict | Caveat |
|---|---|---|
| Delivery completion in one transaction | ✅ `DeliveryController` ~line 1091 | Test DB rollback is per-test; real-DB fallback not separately proven |
| Stock deduction `lockForUpdate` | ✅ `StockMovementService` line 73 | — |
| Staff branch isolation | ✅ via `getBranchId` | — |
| Invoice uniqueness `(customer_id, invoice_month)` + `invoice_number` | ✅ migration + live DB | `invoice_number` is **global** (not per-business) → tenant-collision risk |
| Failed/cancelled deliveries not billed | ✅ `status === 'delivered'` filter | — |
| **Ledger idempotency** | ⚠️ | unique absent; app-level check only |
| Concurrency double-deduction test | ⚠️ | sequential requests, not truly parallel |
| POS counter-sales always `paid` | ✅ | — |

---

## 9. Observations & Opinions

1. **Single canonical delivery path.** The biggest architectural smell: delivery completion state (stock, ledger) is implemented in **two places** — `DeliveryController` (atomic + ledger) and `MobileController` (stock only). Divergent paths by design can cause ledger imbalance. Financial transactions should not have alternate routes.
2. **Tenant isolation is the most severe issue.** C3 undermines the entire multi-tenant proposition; the raw `portal_owner` summary queries compound it. I would fix ownership validation first.
3. **Database constraints are the real defense.** Many defects (M3 race, ledger idempotency, C1 amount integrity) are better solved at the **DB layer** (unique/check constraints) plus a single mutation path, rather than app-level `exists()` checks.
4. **Configuration dead-ends.** `config('dairy.invoice_due_days')` targets a non-existent file; combined with no `.env`, the app runs on fallbacks. Validate configuration at startup.
5. **Fat controllers.** Business side-effects should stay in one set of services (LedgerService, StockMovementService, DeliveryGeneratorService) so each rule has one source of truth.

---

## 10. Prioritized Recommendations

### P0 — Immediate (money / security / legal)
1. **C1** — Remove the double GST (×1.17); compute `total` from the authentic rate; make the PDF `total` equal the system `total_amount`; sync words and QR.
2. **C2** — Replace placeholders in `config/invoice.php` + template with dynamic real business data; validate payment details.
3. **C3** — Add business-ownership validation in `PortalOwnerContextScope`, `HandlePortalOwnerContext`, and policies; guard portal summary SQL.

### P1 — Tenant / ledger / integrity
4. **(H1 + M4)** — In `PaymentController::store`, verify customer & invoice share the branch/business; add `lockForUpdate` to `recordInvoicePayment()`.
5. **(N1)** — Record the ledger entry on the mobile path; unify dashboard and mobile behind one service.
6. **(H4)** — `lockForUpdate` + `amount <= balance` (and invoice status) on the `/payments` path.
7. **(M3)** — Unique constraints for `deliveries (subscription_id, delivery_date, delivery_slot)` and `customer_ledger (reference_type, reference_id)`.

### P1-P2 — Validation / billing
8. **(H2 + M2)** — Mobile `delivered_quantity` integer with `max:package_quantity`, matching dashboard.
9. **(H3)** — Add `billing_type` filter in `generateMonthly`.

---

*— End of report —*

*This report is built from the observed evidence and my independent re-verification of the source. Each claim maps to specific files/lines; none is marked verified unless the code actually confirms it. The P0/P1 items concern money, tenant isolation, and legal GST compliance and should be addressed before launch.*