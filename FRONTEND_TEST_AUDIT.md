# DairyPro — Frontend UI Test Specification (Playwright, UI-only)

> **Audience:** An AI assistant (or human QA engineer) using VS Code + Playwright on a Windows machine.
> **Task:** Create and run a **complete browser-UI test suite** for the DairyPro multi-tenant dairy management system.
> **Constraint:** ALL test actions must be performed through the real browser UI — **no API calls for setup or assertion**.
> Every action must also monitor the **browser console** and **network requests**, so that any UI defect surfaces immediately in the test report.
>
> This document is **self-contained**. Everything the implementing AI needs is below: what to build, in what order, with what data, what to assert, and how to report. No additional input is required.

---

## Table of Contents

1. [Your Task (Read First)](#1-your-task-read-first)
2. [Environment Setup](#2-environment-setup)
3. [Servers, URLs, and Test Accounts](#3-servers-urls-and-test-accounts)
4. [Critical: Rate Limiting & Database Reset](#4-critical-rate-limiting--database-reset)
5. [Non-Negotiable Verification Rules (Console + Network)](#5-non-negotiable-verification-rules-console--network)
6. [Role × Mode × Permission Matrices (Source-Verified)](#6-role--mode--permission-matrices-source-verified)
7. [Realistic Test Data (Dairy Domain)](#7-realistic-test-data-dairy-domain)
8. [Execution Order — The Complete Flow (U01–U14)](#8-execution-order--the-complete-flow-u01u14)
9. [Detailed Test Cases U01–U14](#9-detailed-test-cases-u01u14)
10. [Playwright Selectors & Locator Cheat-Sheet](#10-playwright-selectors--locator-cheat-sheet)
11. [Report Template](#11-report-template)
12. [Common Pitfalls & Solutions](#12-common-pitfalls--solutions)

---

## 1. Your Task (Read First)

You are given this specification. You must:

1. **Read this entire document** before writing any code.
2. **Create a new Playwright test project** (or extend the existing `e2e-tests/` folder in this repository) that runs ONLY through the browser UI.
3. **Implement the 14 test suites U01–U14** described in Section 8/9, in EXACTLY that order.
4. **Every test** must attach console + network listeners (Section 5) and fail if any unexpected error occurs.
5. **Use realistic dairy-domain data** (Section 7) — real-sounding names, phone numbers, addresses, products, customers.
6. **Respect the rate limit** and the database reset procedure (Section 4).
7. **Produce a human-readable report** (Section 11) after each run.
8. **Do NOT call any API** for setup or assertion. All setup happens by a human-like actor in the browser (typing forms, clicking buttons). The ONLY exception: the pre-test database reset command (Section 4), which is a server-side CLI command, not an API call.

The system under test is already deployed on the local network test servers — you do NOT need to start or deploy anything. You only write tests, run them against the servers, and report results.

---

## 2. Environment Setup

The implementing AI works on the user's **Windows machine** with **VS Code**.

### 2.1 Install tools (one-time)

```powershell
# Node.js (v18+ or newer) — required
node -v

# Install Playwright in the test folder (choose ONE of these)
# Option A — into the existing repo folder:
cd e2e-tests
npm install
npx playwright install chromium

# Option B — brand-new folder on Windows (recommended if you want zero interference):
mkdir dairypro-ui-tests
cd dairypro-ui-tests
npm init -y
npm install -D @playwright/test
npx playwright install chromium
```

### 2.2 VS Code setup

- Install the **"Playwright Test for VS Code"** extension (Microsoft).
- Open the test folder in VS Code.
- Use the extension's "Testing" panel to run individual tests (headed by default in VS Code).

### 2.3 Run modes

| Mode | Command | When |
|---|---|---|
| **Headed** (visible browser) | `npx playwright test --headed` | Default for development/debugging |
| **Headless** | `npx playwright test` | Faster; for full runs |
| **Single suite** | `npx playwright test tests/ui-08-users-matrix.spec.ts` | When fixing one area |
| **UI mode** (interactive) | `npx playwright test --ui` | Manual inspection |

The user's machine is on the same LAN as the test servers, so **both headed and headless work** from anywhere on the LAN.

### 2.4 Playwright config (create `playwright.config.ts`)

```ts
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests',
  timeout: 60_000,               // generous per-action timeout
  fullyParallel: false,          // U-series is order-dependent — keep serial
  workers: 1,                    // NEVER more than 1 worker (data + rate limit)
  retries: 0,                    // do NOT auto-retry (data contamination; see §4)
  reporter: [
    ['list'],
    ['html', { outputFolder: 'playwright-report' }],
    ['json', { outputFile: 'test-results/results.json' }],
    ['junit', { outputFile: 'test-results/junit.xml' }],
  ],
  use: {
    baseURL: 'http://192.168.1.231',          // frontend (see §3)
    headless: false,                          // set true for headless full runs
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
    trace: 'on-first-retry',
    viewport: { width: 1280, height: 720 },
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],
});
```

> **Important:** `workers: 1` and `fullyParallel: false`. The U-series is strictly sequential because it builds shared state and the login endpoint is rate-limited (Section 4).

---

## 3. Servers, URLs, and Test Accounts

### 3.1 Servers (local test network — NOT production)

| Service | URL | Notes |
|---|---|---|
| Frontend (web UI) | `http://192.168.1.231/` | SPA. nginx proxies `/api/` → backend. Single origin — no CORS issues. |
| Backend (API) | `http://192.168.1.230:8010/` | Only referenced for the pre-test health check; **not used in tests**. |
| Health check (optional, pre-test only) | `http://192.168.1.230:8010/` → expect `{"success":true,...}` | |

> The frontend already points its `/api/` calls to the backend, so tests only ever visit `http://192.168.1.231`.

### 3.2 Seeded accounts (created by database seed — available after reset)

| Role | Phone | Password |
|---|---|---|
| Portal Owner (system admin) | `7507980750` | `Avinash@1003` |

> Business owners and all staff are **created by the tests themselves** through the UI (that is part of what we verify).

### 3.3 Accounts the tests will CREATE (and their login expectations)

These are the canonical test identities used across the whole suite (Section 7 has full realistic profiles).

| Business | Role | Phone | Password | Created by | In suite |
|---|---|---|---|---|---|
| **Anand Dairy** (B1) | Business Owner | `9000000001` | `Password@123` | portal owner, U03 | U05–U07 |
| **Gokul Dairy Farm** (B2) | Business Owner | `9000000002` | `Password@123` | portal owner, U04 | U05–U07 |
| Anand Dairy | Manager | `9100000001` | `Password@123` | B1 owner, U08 | U09–U14 |
| Anand Dairy | Accountant | `9100000002` | `Password@123` | B1 owner, U08 | U09–U14 |
| Anand Dairy | Counter Staff | `9100000003` | `Password@123` | B1 owner, U08 | U09–U14 |
| Anand Dairy | Delivery Staff | `9100000004` | `Password@123` | B1 owner, U08 | U09–U14 |
| Gokul Dairy Farm | Manager | `9200000001` | `Password@123` | B2 owner, U08 | U09–U14 |
| Gokul Dairy Farm | Accountant | `9200000002` | `Password@123` | B2 owner, U08 | U09–U14 |
| Gokul Dairy Farm | Counter Staff | `9200000003` | `Password@123` | B2 owner, U08 | U09–U14 |
| Gokul Dairy Farm | Delivery Staff | `9200000004` | `Password@123` | B2 owner, U08 | U09–U14 |

---

## 4. Critical: Rate Limiting & Database Reset

### 4.1 The problem

- `POST /api/v1/auth/login` is throttled to **5 logins per minute per IP**.
- ALL UI tests come from the SAME IP (the user's Windows machine). The 6th login in any 60-second window returns `429 Too Many Requests`.
- Test failures contaminate data: a partially-created business/customer/user may remain in the database, so re-running a single failed test can produce duplicate-phone or unique-constraint errors.

### 4.2 The reset command (the ONLY allowed pre-test server-side action)

> This is a **CLI command on the backend server**, executed via SSH by the human/implementer — it is NOT an API call from the browser. It wipes and reseeds the database so every run starts from a clean state.

```bash
# On the backend test server (192.168.1.230), as user 'avinash':
cd /var/www/dairypro-backend/backend
php artisan optimize:clear          # resets the rate-limit counters too
php artisan migrate:fresh --seed     # drops all tables, re-migrates, reseeds portal owner
```

**When to run it:**
- **Before EVERY full suite run.**
- **After ANY test failure**, before re-running anything (otherwise leftover data breaks the rerun).

### 4.3 Login pacing rules (must be encoded in the tests)

1. Keep a global login budget: **no more than 5 UI logins per 60 seconds**.
2. Spread logins: after each login step, `await page.waitForTimeout(12000)` (12s) to leave the 1-minute window quickly, OR batch suites so they log in at most 4 times per minute.
3. If a test hits a `429` (login response), the suite must **stop and tell the human to run the reset command** — do not retry blindly.
4. `optimize:clear` between test *files* also resets counters, but the reset command above is the safe default.

### 4.4 Idempotent data strategy (as a safety net)

Use **unique values per run** where the backend enforces uniqueness (phone numbers), so even without a reset a rerun does not collide:

```ts
const runTag = Date.now().toString().slice(-6);           // e.g. "839102"
const phone = (prefix: string) => `9${runTag}${prefix}`;  // e.g. "98391021001"
```

But the **primary** strategy remains: reset the DB before each run (§4.2).

---

## 5. Non-Negotiable Verification Rules (Console + Network)

> Every single test — from U01 to U14 — MUST install these listeners at the start of the test and assert at the end that nothing unexpected happened.

### 5.1 The mandatory helper (put in `tests/fixtures/monitor.ts`)

```ts
import { Page, TestInfo } from '@playwright/test';

export interface MonitorReport {
  consoleErrors: string[];
  pageErrors: string[];
  failedRequests: Array<{ url: string; status: number }>;
  unexpected4xx5xx: Array<{ url: string; status: number; method: string }>;
}

export function attachMonitor(page: Page): MonitorReport {
  const report: MonitorReport = { consoleErrors: [], pageErrors: [], failedRequests: [], unexpected4xx5xx: [] };

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      report.consoleErrors.push(msg.text());
    }
  });

  page.on('pageerror', (err) => {
    report.pageErrors.push(err.message);
  });

  page.on('requestfailed', (req) => {
    report.failedRequests.push({ url: req.url(), status: 0, method: req.method() });
  });

  page.on('response', (res) => {
    if (res.status() >= 400) {
      // Known-OK status codes: 401 when visiting /login redirect, 404 for favicon, etc.
      // Implementers: maintain an IGNORE list for genuinely harmless responses.
      report.unexpected4xx5xx.push({ url: res.url(), status: res.status(), method: res.request().method() });
    }
  });

  return report;
}

export async function assertCleanMonitor(report: MonitorReport, testInfo: TestInfo): Promise<void> {
  const problems: string[] = [];

  if (report.consoleErrors.length > 0) {
    problems.push(`Console errors:\n  ${report.consoleErrors.join('\n  ')}`);
  }
  if (report.pageErrors.length > 0) {
    problems.push(`Uncaught page errors:\n  ${report.pageErrors.join('\n  ')}`);
  }
  if (report.failedRequests.length > 0) {
    problems.push(`Failed network requests:\n  ${report.failedRequests.map(r => `  ${r.method} ${r.url}`).join('\n')}`);
  }
  if (report.unexpected4xx5xx.length > 0) {
    problems.push(`Unexpected HTTP ${report.unexpected4xx5xx.map(r => `${r.status} ${r.method} ${r.url}`).join(', ')}`);
  }

  if (problems.length > 0) {
    // Attach full detail to the report before failing.
    await testInfo.attach('monitor-issues', { body: problems.join('\n\n'), contentType: 'text/plain' });
    throw new Error(`UI monitor found problems:\n${problems.join('\n')}`);
  }
}
```

### 5.2 The ignore list (approve these, everything else fails)

These responses are expected and must NOT fail the test:

| URL pattern | Status | Why |
|---|---|---|
| `/api/v1/auth/login` | 401 | Wrong-password test (U01) deliberately triggers it |
| `/favicon.ico` or `/vite.svg` | 404 | Missing favicon — harmless |
| Any request during **deliberate** negative test (U14) | 403/422 | The negative tests EXPECT denials |

Implementers must maintain this list explicitly and document any new addition in the report.

### 5.3 What "clean" means

At the end of EVERY test, the monitor report must be empty (after the ignore list). If it is not, the test **fails** and the report lists:
- every console error with the page/action context,
- every uncaught exception,
- every failed/4xx/5xx network request with method + URL.

---

## 6. Role × Mode × Permission Matrices (Source-Verified)

These matrices were extracted from the running codebase (`frontend/src/store/authStore.ts`, `frontend/src/components/ModeIndicator.tsx`, `frontend/src/components/BusinessSwitcher.tsx`, `frontend/src/components/BranchSwitcher.tsx`, `backend/config/permissions.php`, `backend/app/Policies/UserPolicy.php`). The tests MUST assert exactly this behaviour.

### 6.1 Mode behaviour per role

| Role | Portal Mode | Business Mode | Branch Mode | BusinessSwitcher | BranchSwitcher | ModeIndicator badge |
|---|---|---|---|---|---|---|
| `portal_owner` | ✅ default | ✅ after selecting business | ✅ after selecting business + branch | ✅ shows | ✅ (only after business selected) | ✅ "Portal Mode" / "Business Mode" / "Branch Mode" |
| `business_owner` | ❌ (business fixed) | ✅ default | ✅ after selecting branch | ❌ hidden | ✅ shows ("All Branches") | ✅ "Business Mode" / "Branch Mode" |
| `manager` | ❌ | ❌ | ✅ own branch only | ❌ | ❌ | ❌ hidden |
| `accountant` | ❌ | ❌ | ✅ own branch only | ❌ | ❌ | ❌ hidden |
| `counter_staff` | ❌ | ❌ | ✅ own branch only | ❌ | ❌ | ❌ hidden |
| `delivery_staff` | ❌ | ❌ | ✅ own branch only | ❌ | ❌ | ❌ hidden |

### 6.2 Resource permissions per role (backend `config/permissions.php`)

| Resource | portal_owner | business_owner | manager | accountant | counter_staff | delivery_staff |
|---|---|---|---|---|---|---|
| `customer` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `delivery` | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ |
| `product` | ✅ | ✅ | ✅ | ❌ | ✅ | ✅ |
| `inventory` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `subscription` | ✅ | ✅ | ✅ | ❌ | ✅ | ✅ |
| `counter_sale` (POS) | ✅ | ✅ | ✅ | ❌ | ✅ | ❌ |
| `invoice` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `payment` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `report` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `user` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `branch` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `supplier` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `purchase_order` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `goods_receipt` | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `taxonomy` | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `business_profile` | ✅ | ✅ | ❌ | ❌ | ❌ | ❌ |

### 6.3 User-management policy nuances (must be asserted)

| Capability | portal_owner | business_owner | manager |
|---|---|---|---|
| View users list | ✅ all | ✅ own business | ✅ own branch |
| Create user | ✅ any branch | ✅ own business branches | ✅ own branch only |
| **Assign roles** (role checkboxes enabled) | ✅ | ✅ | ❌ (disabled — `canAssignRoles=false`) |
| Delete user | ✅ (except self) | ✅ own business (except portal owners) | ❌ |
| Update user | ✅ any | ✅ own business | ✅ same branch, non-owner targets only |

Additional rule: `business_owner` and `portal_owner` roles are **exclusive** — a user cannot have either role combined with any other role.

---

## 7. Realistic Test Data (Dairy Domain)

Use these realistic names and values so tests reflect real-world usage. All data is created through the UI by the tests themselves.

### 7.1 Businesses

| Field | Business 1 | Business 2 |
|---|---|---|
| Name | Anand Dairy | Gokul Dairy Farm |
| Code | AND | GOK |
| Contact person | Ramesh Patil | Suresh Deshmukh |
| Phone | 9000000001 | 9000000002 |
| Email | ramesh.patil@ananddairy.in | suresh.deshmukh@gokuldairy.in |
| Address | 12, Mahatma Gandhi Road, Shivaji Nagar, Pune, Maharashtra 411001 | 45, Station Road, Nashik, Maharashtra 422001 |

### 7.2 Branches (created in U05/U06 via UI)

| Branch | Business | Code | Address |
|---|---|---|---|
| Main Branch | both | MAIN | auto-created at business setup |
| Branch 2 | both | BR2 | e.g. "Survey 25, Wagholi, Pune 412207" |

### 7.3 Products (created per branch in U12)

| Product | SKU | Category | Retail ₹ | Wholesale ₹ |
|---|---|---|---|---|
| Full Cream Milk 1L | MILK-FC-1L | Milk | 62.00 | 58.00 |
| Toned Milk 500ml | MILK-TN-500 | Milk | 30.00 | 28.00 |
| Greek Yogurt 150g | YOG-GR-150 | Curd | 55.00 | 50.00 |
| Paneer 200g | PAN-200 | Paneer | 80.00 | 74.00 |
| White Butter 100g | BUT-WH-100 | Butter | 55.00 | 50.00 |
| Fresh Lassi 300ml | LAS-300 | Lassi | 45.00 | 40.00 |

### 7.4 Customers (created per branch in U12)

| Name | Phone | Type | Address |
|---|---|---|---|
| Sunita Deshpande | 9822011223 | Retail | 3, Laxmi Road, Pune |
| Mahesh Jadhav | 9922334455 | Wholesale | 88, MIDC Industrial Area, Pune |
| Kavita Joshi | 9730445566 | Retail | 21, FC Road, Pune |
| Prakash Kulkarni | 9545112233 | Wholesale | 7, Market Yard, Pune |
| Anita Shinde | 9655223344 | Retail | 54, Baner Road, Pune |
| Dinesh Wagh | 9766334455 | Wholesale | 12, Kothrud Depot, Pune |

### 7.5 Subscriptions (created per customer in U12)

| Product | Type | Delivery days | Start |
|---|---|---|---|
| Full Cream Milk 1L | morning + evening | Mon–Sun | today |
| Toned Milk 500ml | morning | Mon–Sat | today |

### 7.6 Users (the role matrix from §3.3) — realistic full names

| Phone | Name | Role | Business | Branch |
|---|---|---|---|---|
| 9100000001 | Ajay Pawar | manager | Anand Dairy | Main |
| 9100000002 | Neha Kale | accountant | Anand Dairy | Main |
| 9100000003 | Sandeep More | counter_staff | Anand Dairy | Main |
| 9100000004 | Ravi Chavan | delivery_staff | Anand Dairy | Main |
| 9200000001 | Vikas Salunkhe | manager | Gokul Dairy Farm | Main |
| 9200000002 | Meena Kulkarni | accountant | Gokul Dairy Farm | Main |
| 9200000003 | Yogesh Desai | counter_staff | Gokul Dairy Farm | Main |
| 9200000004 | Kiran Bhosale | delivery_staff | Gokul Dairy Farm | Main |

---

## 8. Execution Order — The Complete Flow (U01–U14)

Run the suites in EXACTLY this order, one file at a time, `workers: 1`.

```
BEFORE EVERYTHING:  Database reset (§4.2) — run the two artisan commands on 192.168.1.230.

U01  health-login-page.spec.ts        (unauthenticated)      ~1 min
U02  portal-login-mode.spec.ts        (portal owner)          ~2 min
U03  create-business-1.spec.ts        (portal owner)          ~4 min
U04  create-business-2.spec.ts        (portal owner)          ~4 min
U05  owner1-branch-mode.spec.ts       (business owner 1)      ~4 min
U06  owner2-branch-mode.spec.ts       (business owner 2)      ~4 min
U07  branch-2-creation.spec.ts        (owners)                ~3 min
U08  user-matrix.spec.ts              (owners create staff)   ~8 min   ← THE GAP FILLER
U09  role-mode-authorization.spec.ts  (all 8 staff users)     ~6 min
U10  role-permission-verification.spec.ts (all 8 staff)       ~8 min
U11  branch-context-gating.spec.ts    (owners + staff)        ~6 min
U12  deep-operations.spec.ts          (manager/accountant/etc)~15 min
U13  portal-lifecycle.spec.ts         (portal owner)          ~5 min
U14  isolation-negative.spec.ts       (cross-role attempts)   ~6 min
```

Dependency logic (why this order):
- U01–U02: no data needed.
- U03–U04: businesses + owners must exist before anything else.
- U05–U06: owner login/mode assertions (business auto-selected).
- U07: branch 2 created so later suites can test branch switching.
- **U08: users MUST be created before any role-based suite** — you cannot verify "manager can do X" until a manager exists.
- U09: mode assertions first (mode determines what controls are rendered).
- U10: permission assertions (which controls exist per role).
- U11: branch-context gating (owners need a selected branch for actions; staff always can).
- U12: deep operations per role (requires everything above).
- U13: portal lifecycle (independent, last-ish).
- U14: negative/isolation (best at the end so it cannot disturb earlier data).

---

## 9. Detailed Test Cases U01–U14

> Each suite is a single spec file. Every test inside installs the monitor (§5) and asserts clean at the end. Logins are paced per §4.3.

### U01 — `health-login-page.spec.ts`

**Purpose:** Verify the frontend loads and the login page is functional.

| Step | Action | Assert |
|---|---|---|
| 1 | `page.goto('/login')` | URL contains `/login`; no monitor issues |
| 2 | Check fields | Phone input visible, password input visible, "Sign in" button visible |
| 3 | Wrong password | Fill phone `7507980750`, password `wrongpass123`, click Sign in → error toast appears |
| 4 | Correct login | Fill `7507980750` / `Avinash@1003`, click Sign in → lands on `/dashboard` |
| 5 | Monitor | assertCleanMonitor (401 from step 3 is in the ignore list) |

### U02 — `portal-login-mode.spec.ts`

**Purpose:** Portal owner's default mode + nav items.

| Step | Action | Assert |
|---|---|---|
| 1 | Login as portal owner (UI) | lands on `/dashboard` |
| 2 | Check mode badge | Text **"Portal Mode"** visible in header |
| 3 | Check BusinessSwitcher | Button labelled **"All Businesses"** visible |
| 4 | Check BranchSwitcher | **Absent** until a business is selected (locator count = 0) |
| 5 | Nav menu | Portal admin links visible (Dashboard, Businesses under Portal); also Users, Branches visible |
| 6 | Monitor | clean |

### U03 — `create-business-1.spec.ts`

**Purpose:** Create Anand Dairy + its owner via UI.

| Step | Action | Assert |
|---|---|---|
| 1 | Login as portal owner | `/dashboard` |
| 2 | Navigate `/portal` | business list renders (empty initially) |
| 3 | Click "Create Business" | create form opens |
| 4 | Fill business form (§7.1 + REQUIRED dropdowns) | **Business Name**, **Business Code**, **Contact Person**, **Email**, **Phone**, **Business Type = `Dairy`** (shadcn combobox — click trigger then click the "Dairy" option), **Subscription Plan = `Standard`** (same pattern), **Address** → Save |
| 5 | Success | success toast; business row appears in list |
| 6 | Click the business → "Create Owner" | owner form opens (name/phone/email/password/branch). **Branch is auto-selected** when the business has exactly one branch (verified in `BusinessOwnerCreatePage.tsx` — auto-select when `branches.length === 1`); if not auto-selected, choose "Main Branch" from the "Select primary branch" dropdown |
| 7 | Fill owner form | Ramesh Patil, 9000000001, Password@123 → Save |
| 8 | Success | toast; owner listed on business detail page |
| 9 | Logout | back to `/login` |
| 10 | Monitor | clean |

> **IMPORTANT (U03/U04):** The business-create form has two REQUIRED shadcn dropdowns — **Business Type** (`Dairy | Milk Delivery | Food & Beverage | Other`) and **Subscription Plan** (`Basic | Standard | Premium | Enterprise`). They are `<Select>` comboboxes: click the trigger (placeholder "Select business type"/"Select subscription plan"), then click the option in the dropdown. Failing to select these blocks submission.

### U04 — `create-business-2.spec.ts`

Same as U03 with Gokul Dairy Farm / Suresh Deshmukh / 9000000002 (§7.1).

### U05 — `owner1-branch-mode.spec.ts`

**Purpose:** Business owner 1 login shows Business Mode, no BusinessSwitcher, BranchSwitcher present.

| Step | Action | Assert |
|---|---|---|
| 1 | Login as `9000000001` | `/dashboard` |
| 2 | Mode badge | **"Business Mode"** visible |
| 3 | BusinessSwitcher | **Absent** (locator count = 0) |
| 4 | BranchSwitcher | Visible, label **"All Branches"** |
| 5 | Nav menu | Shows Operations/Customer/Inventory/Users/Branches; **no** Portal admin links |
| 6 | Monitor | clean |

### U06 — `owner2-branch-mode.spec.ts`

Same as U05 for `9000000002`.

### U07 — `branch-2-creation.spec.ts`

**Purpose:** Create Branch 2 for BOTH businesses via UI.

| Step | Action | Assert |
|---|---|---|
| 1 | Login as owner 1 | `/dashboard` |
| 2 | Navigate `/branches` | branch list shows Main Branch |
| 3 | Click "Add Branch" / "Create Branch" | form opens |
| 4 | Fill: name "Branch 2", code "BR2", address | Save |
| 5 | Success | "Branch 2" appears in the list |
| 6 | Open BranchSwitcher | **"Branch 2"** option present |
| 7 | Switch to Branch 2 | mode badge → **"Branch Mode"**; page data refreshes |
| 8 | Switch back to "All Branches" | badge → **"Business Mode"** |
| 9 | Logout, repeat 1–8 for owner 2 | same for Gokul |
| 10 | Monitor | clean |

### U08 — `user-matrix.spec.ts` ★ THE GAP FILLER

**Purpose:** After portal setup, create the FULL set of users for each business through the UI. This is the step the old suite never did.

| Step | Action | Assert |
|---|---|---|
| 1 | Login as owner 1 | `/dashboard` |
| 2 | Navigate `/users` | users list shows at least the owner |
| 3 | Click "Add User" | create form opens |
| 4 | Check role checkboxes enabled | all role checkboxes clickable (`canAssignRoles=true` for owner) |
| 5 | Create Manager | Name "Ajay Pawar", phone `9100000001`, password `Password@123`, branch "Main Branch", check role **manager** only → Save |
| 6 | Create Accountant | Neha Kale, `9100000002`, role **accountant** |
| 7 | Create Counter Staff | Sandeep More, `9100000003`, role **counter_staff** |
| 8 | Create Delivery Staff | Ravi Chavan, `9100000004`, role **delivery_staff** |
| 9 | List assertions | all 4 rows appear in the users table with correct role badges |
| 10 | Logout; login as `9100000001` (manager) | login succeeds → manager exists |
| 11 | Manager navigates `/users` | list visible; click "Add User" → **role checkboxes are DISABLED** (`canAssignRoles=false`) with the red note `Permission Denied: Only Portal Owners and Business Owners can assign roles to users.` (exact text verified in `UsersPage.tsx`) |
| 12 | Logout; repeat 1–11 for owner 2 (phones `920000000x`, names from §7.6) | |
| 13 | Monitor | clean |

### U09 — `role-mode-authorization.spec.ts`

**Purpose:** Every staff role sees NO switchers and NO mode badge; only their own branch data.

Run for ALL 8 staff users (loop in one file, logging in one at a time with pacing).

| Step | Action | Assert |
|---|---|---|
| 1 | Login as staff user (e.g. manager B1) | `/dashboard` |
| 2 | ModeIndicator | **Absent** (locator count = 0) |
| 3 | BusinessSwitcher | **Absent** |
| 4 | BranchSwitcher | **Absent** |
| 5 | Header | shows user's name/role badge (e.g. "Manager") |
| 6 | Nav menu | contains ONLY resources allowed by §6.2 for that role |
| 7 | `/customers` | loads; shows ONLY own branch customers (0 or a few) |
| 8 | Monitor | clean |

### U10 — `role-permission-verification.spec.ts`

**Purpose:** Per-role allowed/denied assertions using the nav menu, page loads, and action buttons.

> Denied resources = nav item absent AND direct URL redirects to `/dashboard` (ProtectedRoute). Assert BOTH.

| Role | Must see & use | Must NOT see / access |
|---|---|---|
| manager (B1) | Customers, Products, Taxonomy, Inventory, Subscriptions, Deliveries, Billing, Users (Add User + disabled roles), Purchase, Reports | Portal admin pages; role checkboxes disabled |
| accountant (B1) | Customers, Inventory (Add/Adjust), Billing/Payments, Reports, Purchase/Suppliers | Users, Branches, POS, Deliveries |
| counter_staff (B1) | POS, Customers, Products (view), Inventory (Add), Subscriptions, Billing | Users, Reports, Purchase, Deliveries, Taxonomy |
| delivery_staff (B1) | Deliveries (view/update own), Products (view), Subscriptions (view) | Billing/Payments, Users, Purchase, Reports, Customers create button hidden |

For EACH role:
| Step | Action | Assert |
|---|---|---|
| 1 | Login | `/dashboard` |
| 2 | Allowed nav items | present in menu |
| 3 | Denied nav items | absent in menu |
| 4 | Try a denied URL directly | e.g. `page.goto('/users')` for accountant → redirected to `/dashboard` (or shows "Access Denied") |
| 5 | Allowed page | action buttons visible (per role row above) |
| 6 | Monitor | clean (expected 403/redirects are in the ignore list §5.2) |

### U11 — `branch-context-gating.spec.ts`

**Purpose:** Branch-scoped action buttons are enabled/disabled exactly per mode.

| Scenario | Action | Assert |
|---|---|---|
| portal_owner in **Portal Mode** | go to `/inventory` | "Adjust Stock" button **disabled** (clicking does nothing / `disabled` attribute present); "Add Stock" gated same way |
| portal_owner in **Portal Mode** | go to `/customers` | "Add Customer" **disabled/inert** |
| portal_owner select business (Business Mode) | `/inventory` | still no branch actions enabled |
| portal_owner select branch (Branch Mode) | `/inventory` | "Adjust Stock" **enabled**; clicking opens the form |
| business_owner in **Business Mode** | `/customers` | "Add Customer" disabled |
| business_owner select branch (**Branch Mode**) | `/customers` → click Add Customer → fill → save | customer created via UI; appears in table (validates interceptor headers too) |
| any staff user | `/customers` | "Add Customer" **always enabled** (own branch) |

Monitor clean for every scenario.

### U12 — `deep-operations.spec.ts`

**Purpose:** Full CRUD flows through the UI for the roles that are allowed. Use data from §7.3–§7.5.

Run per business (as manager), one branch context at a time.

| Module | Actions (all via UI) | Assert |
|---|---|---|
| Taxonomy | Add Brand "Amul"; Add Category "Milk"; Add Subcategory "Toned" | rows appear; toast |
| Products | Add each product from §7.3; set retail + wholesale prices | product list shows prices; price history page renders |
| Customers | Add each customer from §7.4; search by phone; open ledger | ledger table renders; totals show ₹ and no NaN |
| Inventory | Add Stock 100 for a product; Adjust Stock +10 / -5 | movement list updates; stock level changes |
| Subscriptions | Create morning + evening for a customer; pause; resume | subscription list shows; analytics page renders |
| Deliveries | Generate deliveries from subscriptions; open a delivery; mark Delivered | status changes; stock reduced; ledger entry visible; PDF button present |
| POS (counter_staff) | Create a counter sale; select product; complete payment | receipt renders; daily summary updates |
| Billing | Record a payment (cash ₹500); view invoice | payment row appears; invoice total = sum, no NaN |
| Reports | Dashboard stats; sales trend; stock report | numbers render (no "undefined" / "NaN" text) |
| Purchase | Create Supplier; Create Purchase Order; Add Goods Receipt | each list renders the new row |

After each module: `assertCleanMonitor`. If ANY of these UI flows has a console error or failed network request, the test fails and the report captures it.

### U13 — `portal-lifecycle.spec.ts`

**Purpose:** Portal owner's admin lifecycle.

| Step | Action | Assert |
|---|---|---|
| 1 | Login portal owner | `/dashboard` |
| 2 | `/portal` business list | both businesses listed with stats |
| 3 | Edit Anand Dairy | change contact phone to a valid value → save → toast |
| 4 | Business stats page | statistics render (businesses, branches, users counts) |
| 5 | System settings page (`/portal/integrations/ola-maps`) | form renders; empty key tolerated (config has defaults) |
| 6 | Business Profile (`/business-profile` with business selected) | loads; editable |
| 7 | Monitor | clean |

### U14 — `isolation-negative.spec.ts`

**Purpose:** Cross-tenant and role isolation through the UI.

| Scenario | Action | Assert |
|---|---|---|
| Unauthenticated | `page.goto('/dashboard')` | redirected to `/login` |
| manager B1 → portal route | `page.goto('/portal')` | redirected to `/dashboard` |
| accountant B1 → users route | `page.goto('/users')` | redirected to `/dashboard` |
| delivery_staff B1 → billing route | `page.goto('/billing')` | redirected to `/dashboard` |
| delivery_staff B1 → customers | "Add Customer" hidden; direct create blocked | no create button; API denial appears only if form forced (monitor sees 403 → in ignore list for this test) |
| business owner 1 → Portal Mode attempt | look for BusinessSwitcher | absent (cannot switch business) |
| portal owner → switch to Business 1, then Branch 2 | verify Branch Mode data | only Branch 2 data shown (e.g. customers belong to that branch) |

All monitor issues beyond the ignore list = failure.

---

## 10. Playwright Selectors & Locator Cheat-Sheet

Verified against the current frontend. Prefer these; they are stable.

### Login page
```ts
await page.getByRole('textbox', { name: /Enter your phone number/i }).fill(phone);
await page.getByRole('textbox', { name: /Enter your password/i }).fill(password);
await page.getByRole('button', { name: /Sign in/i }).click();
await page.waitForURL(/dashboard/, { timeout: 30_000 });
```

### Header / mode
```ts
await page.getByText('Portal Mode').first();                 // mode badge
await page.getByText('Business Mode').first();
await page.getByText('Branch Mode').first();
await page.getByRole('button', { name: /All Businesses/ });  // BusinessSwitcher trigger
await page.getByRole('button', { name: /All Branches/ });    // BranchSwitcher trigger (no branch)
await page.getByRole('button', { name: /Main Branch/ });     // BranchSwitcher trigger (branch active)
// Absence check:
await expect(page.getByRole('button', { name: /All Businesses/ })).toHaveCount(0);
```

### Action buttons (per page)
```ts
await page.getByRole('button', { name: /Add Customer/i }).first();
await page.getByRole('button', { name: /Add Product/i }).first();
await page.getByRole('button', { name: /Adjust Stock/i }).first();
await page.getByRole('button', { name: /Add Stock/i }).first();
await page.getByRole('button', { name: /Add User/i }).first();
await page.getByRole('button', { name: /Add Branch/i }).first();
await page.getByRole('button', { name: /Create Business/i }).first();
await page.getByRole('button', { name: /Create Products/i }).first();
```

### Form fields (common patterns)
```ts
// Customer
await page.getByPlaceholder(/Enter customer name/i).fill('Sunita Deshpande');
await page.getByPlaceholder(/10-digit phone number/i).fill('9822011223');
await page.getByPlaceholder(/Enter complete address/i).fill('3, Laxmi Road, Pune');
await page.getByRole('button', { name: /Create Customer/i }).click();

// Business (BusinessCreatePage — shadcn form)
await page.getByRole('textbox', { name: /Business Name/ }).fill('Anand Dairy');
await page.getByRole('textbox', { name: /Business Code/ }).fill('AND');
await page.getByRole('textbox', { name: /Contact Person/ }).fill('Ramesh Patil');
await page.getByRole('textbox', { name: /Email/ }).fill('ramesh.patil@ananddairy.in');
await page.getByRole('textbox', { name: /Phone/ }).fill('9000000001');

// Business Type dropdown (REQUIRED) — shadcn Select combobox
await page.getByRole('combobox', { name: /Business Type/ }).click();
await page.getByRole('option', { name: 'Dairy' }).click();          // radix option
// Subscription Plan dropdown (REQUIRED)
await page.getByRole('combobox', { name: /Subscription Plan/ }).click();
await page.getByRole('option', { name: 'Standard' }).click();

await page.getByRole('textbox', { name: /Address/ }).fill('12, Mahatma Gandhi Road, Shivaji Nagar, Pune, Maharashtra 411001');
await page.getByRole('button', { name: /Create|Save|Submit/ }).last().click();

// User (UsersPage — plain <label> elements → accessible names work)
await page.getByRole('textbox', { name: /Name/ }).fill('Ajay Pawar');
await page.getByRole('textbox', { name: /Phone/ }).fill('9100000001');
await page.getByRole('textbox', { name: /Password/ }).fill('Password@123');
await page.getByRole('combobox', { name: /Branch/ }).click();       // branch <select> rendered as dropdown
await page.getByRole('option', { name: /Main Branch/ }).click();
await page.getByRole('checkbox', { name: /manager/i }).check();
await page.getByRole('button', { name: /Save|Create/ }).last().click();
```

> **Branch `<select>` in UsersPage:** it is a native `<select>` (not shadcn). If `getByRole('combobox')` fails, use `page.locator('select').filter({ hasText: 'Select Branch' }).selectOption({ label: 'Main Branch' })` — check which renders first in headed mode and document it.

### Disabled-button assertion
```ts
const adjustStock = page.getByRole('button', { name: /Adjust Stock/i }).first();
await expect(adjustStock).toBeDisabled();       // Portal Mode
// or, if rendered but inert:
await adjustStock.click({ force: true });
await expect(page.getByText(/Adjust Stock Quantity/i)).toHaveCount(0);  // modal did NOT open
```

### Navigation
```ts
await page.goto('/customers');
await page.waitForLoadState('networkidle');
```

> **Fallback rule:** if a locator fails, take a screenshot (`page.screenshot({path: 'debug.png'})`) and dump the visible text (`page.locator('body').innerText()`) into the report. NEVER guess at a different selector silently — note it in the report.

---

## 11. Report Template

After each full run, produce a `TEST_REPORT.md` with this structure:

```markdown
# DairyPro UI Test Report — <date/time>

## Run info
- Suite order: U01→U14
- Database reset performed: Yes / No (must be Yes before every run)
- Base URL: http://192.168.1.231
- Mode: headed / headless
- Result: PASS (14 suites, N tests) / FAIL (X failed)

## Per-suite results
| Suite | Result | Tests | Duration | Console errors | Page errors | Failed requests |
|---|---|---|---|---|---|---|
| U01 | ✅ | 1/1 | 45s | 0 | 0 | 0 |
| ... | | | | | | |

## Failures (detailed)
### U08 — step 5 (create manager)
- What failed: <assertion>
- Console errors: <list>
- Page errors: <list>
- Network issues: <list>
- Screenshot: <path>
- Suspected cause: <analysis>

## Console & network summary (entire run)
- Total console errors: N
- Total page errors: N
- Total failed requests: N
- Unexpected 4xx/5xx (beyond ignore list): N
- Ignored (justified): <list with reasons>

## Data state at end
- Businesses: Anand Dairy, Gokul Dairy Farm
- Branches: MAIN, BR2 ×2
- Users: 8 staff + 2 owners
- Customers/products created: <counts>

## Notes for human
- Anything needing manual inspection
```

---

## 12. Common Pitfalls & Solutions

| Pitfall | Solution |
|---|---|
| `429 Too Many Requests` on login | Reset counters with `php artisan optimize:clear` (§4.2) and pace logins (§4.3). |
| Re-run fails on duplicate phone | Reset DB before re-run (§4.2); or use unique run-tag phones (§4.4). |
| Test fails on a *pre-existing* console error from an old page | Ignore list (§5.2) with justification; report it separately as a pre-existing issue. |
| Selector not found (UI changed) | Screenshot + body text dump; do NOT silently switch selectors; document in report. |
| Button disabled unexpectedly | Assert `toBeDisabled()` matches the mode (U11); if wrong, that is a REAL bug — report it, don't patch the test. |
| Branch context header missing on create | This was the historical bug (`9e85cf9` fixed it). U11 asserts the fix: staff can create in their branch. If create fails with "Branch context required", it is a regression → report. |
| Parallel workers | NEVER enable workers > 1 for U-series (§2.4). |
| Retries | Disable retries — rerunning a failed test without reset reuses contaminated data (§4). |

---

## Execution Checklist (paste this into the AI's first prompt)

> If you want to delegate this whole task to another AI with one message, paste everything below. It is self-contained.

```
You are implementing UI-only Playwright tests for the DairyPro web app (a multi-tenant dairy management system) deployed on the LAN test network. Read the full document FRONTEND_TEST_AUDIT.md in this repository FIRST — it contains every detail you need (URLs, accounts, data, selectors, matrices, ordering, monitor rules, report template). Do not ask the user for anything; everything is in that file.

Constraints:
1. NO API calls for setup or assertion — every action is a real browser interaction (login via form, click buttons, fill forms). The ONLY exception is the pre-test database reset, done by a human via SSH on 192.168.1.230: `cd /var/www/dairypro-backend/backend && php artisan optimize:clear && php artisan migrate:fresh --seed`.
2. Attach console + pageerror + requestfailed + response(>=400) listeners to EVERY test; fail the test if anything unexpected appears (see the monitor helper in section 5 of the doc).
3. The system under test: frontend at http://192.168.1.231. Test from your Windows machine on the same LAN. Use workers=1, serial, no retries.
4. Respect the login rate limit (5/min): pace logins (12s gaps or ≤4 logins per minute) and re-run the reset command before any rerun.
5. Create and run the suites in EXACTLY this order: U01, U02, U03, U04, U05, U06, U07, U08, U09, U10, U11, U12, U13, U14 (filenames in section 8 of the doc). U08 is the crucial "create all users per business" suite that was previously missing.
6. Use the realistic dairy-domain data from section 7 (Anand Dairy / Gokul Dairy Farm, real Indian names/addresses/products).
7. After the full run, write TEST_REPORT.md using the template in section 11: per-suite pass/fail, every console error / page error / failed request with URL + status, screenshots for failures, and your diagnosis. Flag ANY deviation from expected behaviour as a potential product bug — do not silently adjust the test.

Deliverable: the test code + TEST_REPORT.md, both saved in this repository, with a summary of any product bugs found.
```

---

## Appendix — Source verification pointers (for implementer confidence)

- Mode/badge logic: `frontend/src/components/ModeIndicator.tsx`
- Switcher visibility: `frontend/src/components/BusinessSwitcher.tsx`, `frontend/src/components/BranchSwitcher.tsx`
- Auth/context store: `frontend/src/store/authStore.ts` (`canActInBranch`, `selectedBusinessId`, `selectedBranchId`)
- Route guards: `frontend/src/components/ProtectedRoute.tsx`, `frontend/src/App.tsx`
- Nav menu filtering: `frontend/src/components/Layout.tsx`
- Users role assignment UI: `frontend/src/pages/users/UsersPage.tsx` (`canAssignRoles`)
- Backend permission catalog: `backend/config/permissions.php`
- User policy: `backend/app/Policies/UserPolicy.php`
- User creation rules: `backend/app/Http/Controllers/Api/UserController.php` (`store`)
- Interceptor (context headers): `frontend/src/services/api.ts`

---

*Specification compiled from direct source inspection of the DairyPro codebase at commit `9e85cf9` (2026-10-20). Ready for execution by an AI in VS Code + Playwright on a Windows machine against the LAN test servers.*
