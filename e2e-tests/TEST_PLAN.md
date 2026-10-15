# DairyPro E2E Test Plan

> **Date:** 2026-10-11
> **Scope:** 15 test suites covering the full DairyPro multi-tenant dairy management platform
> **Framework:** Playwright (Chromium only, 2 workers)
> **Base URL:** `http://localhost:3000` (frontend) / `http://localhost:8000/api/v1` (backend)

---

## 1. Current Coverage (implemented suites, 2026-10-13)

| Spec File | Coverage |
|---|---|
| `s01-health.spec.ts` | Backend health, frontend login page (headed, 2 tests) |
| `s02-auth.spec.ts` | Login success/failure, /auth/me, logout + token revocation, profile update+revert |
| `s03-portal-setup.spec.ts` | Portal Owner creates Anand Dairy + Gokul Dairy Farm, owners Ramesh Patil / Suresh Deshmukh, business stats + temp CRUD + system settings |
| `s04-branch-management.spec.ts` | Branch 2 for both businesses, branch stats/update, forged-context 403, switch + switch-back |
| `s05-taxonomy-products.spec.ts` | **All 4 branch contexts**: brands, categories, subcategories, 4 products each, retail+wholesale prices on every product |
| `s06-customers-ledger.spec.ts` | **All 4 branch contexts**: 4 customers each, check-phone, search, ledger, adjustments, soft-delete+restore, CSV import |
| `s07-subscriptions.spec.ts` | **All 4 branch contexts**: morning+evening subscriptions, duplicate 422, pause/resume, logs, analytics, expired, listing |
| `s08-inventory-stock.spec.ts` | **All 4 branch contexts**: add stock 100, adjust +10/-5, movements, alerts, dashboard, report |
| `s09-deliveries.spec.ts` | **All 4 branch contexts**: generate from subscriptions, listing, assign/reassign, auto-assign, delivered/failed/cancelled, atomic stock+ledger, PDF, stats |
| `s10-mobile.spec.ts` | **All 4 branch contexts**: staff assigned listing + slot filter, mobile delivered/failed/cancelled + GPS, over-delivery 400, offline batch sync (partial success), staff statistics, OLA route/geocode contract checks, stock+ledger on mobile completion **(verified green 2026-10-14)** |

**Legacy specs kept for reference** (superseded by S01–S10): `portal-setup.spec.ts`, `business-owner-1-workflow.spec.ts`, `business-owner-2-workflow.spec.ts`, `business-owner-1-branch-2-workflow.spec.ts`, `business-owner-2-branch-2-workflow.spec.ts`.

**Gaps (pending):** S11 POS, S12 Invoices & Payments, S13 Reports, S14 Users/Roles/Isolation, S15 Purchase Management.

---

## 2. Proposed 15 Test Suites

### S01 — Environment & Health Smoke
**Purpose:** Verify servers are up, DB is reachable, frontend loads.
**Operations:**
- Check backend health endpoint (`GET /`)
- Check frontend login page renders
- Verify DB connection (via API)
**Duration:** ~30 seconds
**Dependencies:** None (gate suite)

### S02 — Authentication & Session
**Purpose:** Verify login/logout, token management, profile.
**Operations:**
- Login success (portal owner, business owner)
- Login failure (wrong password, inactive account)
- Logout
- Token expiry (24-hour)
- Profile update (name, email, phone, password)
- `/auth/me` endpoint
**Duration:** ~2 minutes
**Dependencies:** S01

### S03 — Portal Owner: Business Setup, Management & System Settings
**Purpose:** Create businesses + owners (ROOT dependency for all other suites).
**Operations:**
- Create Business 1 + Business Owner 1
- Create Business 2 + Business Owner 2
- Update business details
- Delete business (soft delete)
- Business statistics
- System settings (OLA Maps test, bulk update)
**Duration:** ~3 minutes
**Dependencies:** S01, S02
**Note:** This is the ROOT suite — all other suites depend on it.

### S04 — Branch Management & Context Switching
**Purpose:** Verify branch CRUD, switching, context enforcement.
**Operations:**
- Create Branch 2 (for Business 1 & 2)
- Switch branch context
- Branch statistics
- Branch CRUD (update, delete)
- Branch context enforcement (X-Branch-Context header)
**Duration:** ~3 minutes
**Dependencies:** S03

### S05 — Taxonomy & Products
**Purpose:** Verify brands, categories, subcategories, products, prices.
**Operations:**
- Create brands (2 per business)
- Create categories (4 per business)
- Create subcategories (4 per business)
- Brand-category mapping
- Create products (4 per business)
- Set product prices (retail, wholesale)
- Price history
- Product history
**Duration:** ~5 minutes
**Dependencies:** S04

### S06 — Customers, Ledger & CSV Import
**Purpose:** Verify customer CRUD, ledger, statement PDF, CSV import.
**Operations:**
- Create customers (8 per business)
- Customer search
- Check phone (duplicate detection)
- Customer ledger
- Statement PDF
- Customer adjustments
- Restore customer (soft delete)
- CSV import (validate + import)
**Duration:** ~5 minutes
**Dependencies:** S04

### S07 — Subscriptions
**Purpose:** Verify subscription CRUD, pause/resume, analytics.
**Operations:**
- Create subscriptions (for customers)
- Pause subscription
- Resume subscription
- Subscription analytics
- Expired subscriptions
- Subscription logs
**Duration:** ~4 minutes
**Dependencies:** S05, S06

### S08 — Inventory & Stock
**Purpose:** Verify stock management, movements, alerts.
**Operations:**
- Add stock (for products)
- Adjust stock
- Stock movements
- Stock alerts (next-day)
- Inventory dashboard
- Inventory report
- Insufficient stock (negative stock prevention)
**Duration:** ~4 minutes
**Dependencies:** S05

### S09 — Delivery Lifecycle (Dashboard)
**Purpose:** Verify delivery generation, assignment, status changes.
**Operations:**
- Generate deliveries (for subscriptions)
- Assign delivery (to staff)
- Reassign delivery
- Auto-assign deliveries
- Update delivery status (delivered, failed, cancelled)
- Stock deduction (on delivery)
- Ledger entry (on delivery)
- Delivery PDF
- Delivery statistics
**Duration:** ~6 minutes
**Dependencies:** S06, S07, S08

### S10 — Mobile Delivery API
**Purpose:** Verify mobile API for delivery staff.
**Operations:**
- Get assigned deliveries
- Update delivery status (delivered, failed, cancelled)
- Batch sync (offline)
- Over-delivery rejection (delivered_quantity > package_quantity)
- Mobile statistics
- Route optimization (OLA Maps)
- Reverse geocode
**Duration:** ~5 minutes
**Dependencies:** S09

### S11 — POS / Counter Sales
**Purpose:** Verify counter sales, receipts, analytics.
**Operations:**
- Create counter sale
- Check customer (prepaid balance)
- Daily summary
- Receipt PDF
- POS analytics
- Prepaid balance usage
**Duration:** ~4 minutes
**Dependencies:** S05, S06, S08

### S12 — Invoices & Payments
**Purpose:** Verify invoice generation, payments.
**Operations:**
- Generate monthly invoice (tax-free)
- Invoice PDF
- Issue invoice
- Partial payment
- Overpay rejection (amount > balance)
- Outstanding invoices
- Payment summary
**Duration:** ~5 minutes
**Dependencies:** S09

### S13 — Reports & Analytics
**Purpose:** Verify reports, analytics, export.
**Operations:**
- Dashboard statistics
- Sales trend report
- Delivery status report
- Top products report
- Deliveries report
- Sales report
- Stock movements report
- Customer aging report
- Stock levels report
- Invoices report
- Export report (CSV/PDF)
**Duration:** ~4 minutes
**Dependencies:** S12

### S14 — Users, Roles, Permissions & Multi-Tenant Isolation
**Purpose:** Verify user management, dynamic permissions, role-based access, tenant isolation.
**Operations:**
- Create users (manager, accountant, delivery staff, counter staff)
- User CRUD
- Dynamic permissions (grant, revoke, deny)
- Role-based access (delivery staff cannot access accounting)
- Branch assignment
- Multi-tenant isolation (cross-tenant header forgery)
- Branch of another business (403)
- Portal summary isolation
**Duration:** ~6 minutes
**Dependencies:** S03, S04

### S15 — Purchase Management
**Purpose:** Verify suppliers, purchase orders, goods receipts, supplier payments.
**Operations:**
- Create suppliers
- Supplier ledger
- Supplier performance
- Purchase orders (create, send, confirm, cancel)
- Goods receipts (create, process, cancel, reverse)
- Supplier payments
- Supplier monthly statements
- Supplier monthly payments
**Duration:** ~6 minutes
**Dependencies:** S04

---

## 3. Dependency Graph

```
S01 (Health)
  ↓
S02 (Auth)
  ↓
S03 (Portal Setup) ← ROOT
  ↓
S04 (Branch Mgmt)
  ↓
  ├─→ S05 (Taxonomy/Products) ──→ S07 (Subscriptions) ──→ S09 (Deliveries) ──→ S10 (Mobile)
  │                                    ↓                              ↓
  │                                    └────────────────────────────→ S12 (Invoices) ──→ S13 (Reports)
  │
  ├─→ S06 (Customers) ──────────────→ S07 (Subscriptions)
  │                                    ↓
  │                                    └────────────────────────────→ S09 (Deliveries)
  │
  ├─→ S08 (Inventory) ──────────────→ S09 (Deliveries)
  │                                    ↓
  │                                    └────────────────────────────→ S11 (POS)
  │
  ├─→ S14 (Users/Roles/Isolation)
  │
  └─→ S15 (Purchase Mgmt)
```

**Critical Path:** S01 → S02 → S03 → S04 → S05 → S06 → S07 → S08 → S09 → S10 → S12 → S13

---

## 4. Priority Order (Execution Order)

| Priority | Suite | Reason |
|---|---|---|
| 1 | S01 — Environment & Health Smoke | Gate suite — verify servers are up |
| 2 | S02 — Authentication & Session | Verify login/logout before any other operations |
| 3 | S03 — Portal Owner Setup | ROOT dependency — creates businesses + owners |
| 4 | S04 — Branch Management | Creates branches (needed for all tenant-specific operations) |
| 5 | S05 — Taxonomy & Products | Creates products (needed for subscriptions, inventory, POS) |
| 6 | S06 — Customers & Ledger | Creates customers (needed for subscriptions, deliveries, POS) |
| 7 | S07 — Subscriptions | Creates subscriptions (needed for deliveries, invoices) |
| 8 | S08 — Inventory & Stock | Adds stock (needed for delivery completion, POS) |
| 9 | S09 — Delivery Lifecycle | Generates deliveries (needed for mobile, invoices) |
| 10 | S10 — Mobile Delivery API | Tests mobile API (depends on deliveries) |
| 11 | S11 — POS / Counter Sales | Tests POS (depends on products, customers, stock) |
| 12 | S12 — Invoices & Payments | Tests invoices (depends on deliveries) |
| 13 | S13 — Reports & Analytics | Tests reports (depends on invoices) |
| 14 | S14 — Users, Roles, Permissions & Isolation | Tests user management + tenant isolation |
| 15 | S15 — Purchase Management | Tests purchase management (independent) |

---

## 5. 2-Worker Parallelism Strategy

### Phase 1: Sequential (1 worker)
**Suites:** S01, S02, S03, S04
**Reason:** These suites create shared state (businesses, branches) that all other suites depend on.

### Phase 2: Sequential (1 worker)
**Suites:** S05, S06, S07, S08 (**all 4 branch contexts**: both businesses × both branches)
**Reason:** These suites create tenant data (taxonomy, customers, subscriptions, stock) that later suites depend on. They run sequentially because they mutate the same tenant; each suite internally loops across all 4 branch contexts.

### Phase 3: Parallel (2 workers, by tenant)
**Suites:** S09–S15 (NOT YET IMPLEMENTED)

**Why this works:**
- Each business is an isolated tenant
- Data is independent (no cross-tenant interference)
- Each worker runs the full chain for its tenant

**Dependencies within a worker:**
- S05 and S06 are independent (can run in parallel within the same tenant)
- S07 depends on S05 and S06
- S08 depends on S05
- S09 depends on S06, S07, S08
- S10 depends on S09
- S11 depends on S05, S06, S08
- S12 depends on S09
- S13 depends on S12
- S14 depends on S03, S04
- S15 depends on S04

---

## 6. Setup & Teardown

### Prerequisites
- Node.js v18+
- Backend running: `http://localhost:8000`
- Frontend running: `http://localhost:3000`
- PostgreSQL database accessible
- Dependencies installed: `npm install`

### Database Cleanup
```bash
cd DairyPro
php artisan migrate:fresh --seed
```

### Credentials
```bash
# Portal Owner (seeded)
PORTAL_OWNER_PHONE=7507980750
PORTAL_OWNER_PASSWORD=Avinash@1003

# Business Owner 1 (created by S03)
BUSINESS1_OWNER_PHONE=9000000001
BUSINESS1_OWNER_PASSWORD=Password@123

# Business Owner 2 (created by S03)
BUSINESS2_OWNER_PHONE=9000000002
BUSINESS2_OWNER_PASSWORD=Password@123
```

### Execution Order
```bash
# Phase 1: Sequential (1 worker)
npx playwright test tests/s01-health.spec.ts --workers=1
npx playwright test tests/s02-auth.spec.ts --workers=1
npx playwright test tests/s03-portal-setup.spec.ts --workers=1
npx playwright test tests/s04-branch-management.spec.ts --workers=1

# Phase 2: Sequential (1 worker) - S05-S08 (single tenant: Business Owner 1)
npx playwright test tests/s05-taxonomy-products.spec.ts --workers=1
npx playwright test tests/s06-customers-ledger.spec.ts --workers=1
npx playwright test tests/s07-subscriptions.spec.ts --workers=1
npx playwright test tests/s08-inventory-stock.spec.ts --workers=1

# Phase 3: Parallel (2 workers, by tenant) - S09-S15 (NOT YET IMPLEMENTED)
npx playwright test tests/s09-deliveries.spec.ts tests/s10-mobile.spec.ts tests/s11-pos.spec.ts tests/s12-invoices.spec.ts tests/s13-reports.spec.ts tests/s14-users.spec.ts tests/s15-purchase.spec.ts --workers=2
```

---

## 7. Estimated Execution Time

| Phase | Suites | Duration | Execution |
|---|---|---|---|
| Phase 1 | S01–S04 | ~13 minutes | Sequential |
| Phase 2 | S05–S08 | ~120 minutes | Sequential (1 worker, 4 branch contexts per suite) |
| **Total** | **S01–S08** | **~133 minutes** | |

---

## 8. Login Rate-Limit Constraint (verified 2026-10-11)

`POST /api/v1/auth/login` is production-throttled to **5 attempts per minute per IP** (`throttle:5,1`), and ALL requests come from localhost. The 6th login attempt in any 1-minute window returns **429 Too Many Requests** (`{"message":"Too many requests","error":"Rate limit exceeded","retry_after":30}`).

**Login budget per suite:** S01 = 1, S02 = 3, S03 = 2, S04 = 3.

**Rule:** no suite may start until the previous suite's logins have left the 1-minute window. `run-all-tests.bat` enforces this by running `php artisan optimize:clear` between suites (S02→S03, S03→S04, S04→S05+), which resets the throttle counter — no wall-clock pause is needed.

**Why S03's UI login failed without pacing (reproduced):** S01 + S02 make 4 logins in ~20s; S03's UI login is the 5th (allowed) but its API-login is the 6th → 429 → navigation never happens → `waitForURL` timeout. `php artisan optimize:clear` resets the throttle counter between suites (verified 2026-10-13: all S01–S08 pass without any pauses).

**Debugging aid:** if a login step times out again, run `node diag-throttle.js`-style check or `php artisan cache:clear`, and confirm ≤5 logins per minute across the suites.

---

## 9. Next Steps

1. **Implement S01–S04** (sequential suites) — DONE, verified 13/13 green on 2026-10-11
2. **Implement S05–S08** (data suites running across all 4 branch contexts — both businesses × both branches) — DONE; verified green on 2026-10-13 with realistic dairy-domain data (4 products, 4 customers, subscriptions and stock per context)
3. **Implement S09–S10** (delivery lifecycle + mobile API) — DONE; verified green on 2026-10-14 (S10 required fixes: fresh subscriber+subscription per run to respect the `deliveries_subscription_date_slot_unique` constraint; login pacing for the 5/min throttle; meaningful OLA-map contract checks)
4. **Implement S11–S15** (POS, invoices, reports, users/isolation, purchase management) — pending
5. **Update `run-all-tests.bat`** to execute the implemented suites — DONE (Phase 1: S01–S04, Phase 2: S05–S08, Phase 3: S09–S10, with `php artisan optimize:clear` between suites to reset the login rate limit)
6. **Update `playwright.config.ts`** — DONE: `CI=false` (string) is truthy in JS, so local runs accidentally retried 2× and burned the login budget; now compared as `isCI = process.env.CI === 'true'` (retries only on real CI)
7. **Run the full suite** and verify all tests pass — Phase 1 (S01–S04) + Phase 2 (S05–S08) verified green on 2026-10-13; S10 verified green on 2026-10-14

---

*Plan compiled from direct source inspection of the DairyPro codebase on 2026-10-11.*
