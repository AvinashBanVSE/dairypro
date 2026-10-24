# DairyPro UI Test Suite — Coverage Gap Audit (U01–U14)

**Audit date:** 21 October 2026
**Scope:** Every suite in `E:\e2e test\dairypro-ui-tests\tests\` (ui-01 … ui-14), fixtures, runner, config — compared against `FRONTEND_TEST_AUDIT.md` (the authoritative spec) and against evidence captured on disk.
**Constraint honored:** No test file, fixture, config, or runner was modified during this audit. This is a read-only report.
**Method:** Each spec step was checked against the implementing `.spec.ts`. Every claim below cites the exact source of evidence (file, test name, quoted locator/code, or artifact path). Items that need a live-browser re-verification are explicitly marked **[verify in live UI]** — they are not asserted as facts.

---

## 1. Executive summary — biggest confirmed gaps

| # | Gap | Severity | Evidence |
|---|---|---|---|
| G1 | **U07: Branch 2 is never created for owner 2 / Gokul Dairy Farm** | **Critical** — spec step 9 explicitly requires repeating steps 1–8 for owner 2; the file contains exactly one test, for `9000000001` only. Gokul Farm's Branch 2 never exists downstream (U11/U14 switch tests use only Anand's branch). | `ui-07-branch-2-creation.spec.ts:56` — sole test `'owner 1 creates Branch 2 and switches'` calling `createBranch2(page, '9000000001')` (`:58`). Spec §9 U07 step 9. |
| G2 | **U09: "Nav menu contains ONLY resources allowed by §6.2" is completely untested** | **High** — the audit's U09 step 6 exists; the test file asserts only mode badges/switchers, never any sidebar link. By design, U09's per-role "only allowed resources" check is not performed anywhere in that suite. | `ui-09-role-mode-authorization.spec.ts:37-47` — only `getByText('Portal Mode'/'Business Mode'/'Branch Mode')`, switcher buttons, role text, `goto('/customers')`. Spec §9 U09 step 6. |
| G3 | **U09: `/customers` branch-scoping assertion missing** | **High** — spec step 7: "shows ONLY own branch customers (0 or a few)". The test navigates to `/customers` and waits for networkidle, then asserts nothing about the customer table. | `ui-09-role-mode-authorization.spec.ts:47-48`. Spec §9 U09 step 7. |
| G4 | **U10: Spec step 5 "Allowed page — action buttons visible" is implemented only for manager** | **High** — accountant (Inventory Add/Adjust, Billing/Payments, Reports, Purchase/Suppliers), counter_staff (POS, Inventory Add), and delivery_staff (Deliveries view/update, Products view) have **no allowed-page action-button checks at all** in U10. | `ui-10-role-permission-verification.spec.ts:171-190` — manager block tests `/users` + Add User + disabled checkboxes; accountant/counter/delivery branches only run `checkNavItems` + `testDeniedRoute` (2 routes each). Spec §9 U10 step 5 + role table. |
| G5 | **U10: "Assert BOTH" (nav absent AND direct URL redirect) is incomplete** — only 2 denied routes per role are URL-tested; manager's `/portal` denial has no URL test in U10 | **Medium-High** | `ui-10-role-permission-verification.spec.ts:174-183` — `/users`,`/branches` (accountant); `/users`,`/reports` (counter); `/billing`,`/users` (delivery). Manager has no `testDeniedRoute`. Spec §9 U10 header: "Denied resources = nav item absent AND direct URL redirects to /dashboard. Assert BOTH." |
| G6 | **U12: Only 3 of 6 products and 3 of 6 customers from §7.3/§7.4 are created; search-by-phone, ledger, price history are missing** | **Medium-High** | `ui-12-deep-operations.spec.ts:95-124` (products: Full Cream Milk 1L, Toned Milk 500ml, Paneer 200g only) and `:130-150` (customers: Sunita, Mahesh, Kavita only). §7.3 lists 6 products; §7.4 lists 6 customers. No ledger/search/price-history assertions anywhere in the file (grep evidence: no `search`/`ledger`/`history` steps). |
| G7 | **U12: POS is executed as manager, not counter_staff; payment recording and invoice verification in Billing are not executed** | **Medium-High** — spec explicitly tags the POS module "(counter_staff)"; the test logs in as `MANAGER = '9100000001'`. Billing asserts only that the Record-Payment form *opens*; no `₹500` payment is submitted, no invoice is viewed, no total is checked. A backend 500 (payments API) is documented via annotation + monitor ignore, and the remaining 60 % of the billing scenario is simply not executed. | `ui-12-deep-operations.spec.ts:41` (`const MANAGER = '9100000001'`), `:305` (POS test), `:320-333` (billing test, annotation + ignore `/api/v1/payments` 500). Spec §9 U12 modules table. |
| G8 | **U14: delivery_staff → `/customers` scenario diverges from spec** | **Medium** — spec: "Add Customer hidden; direct create blocked; API denial appears only if form forced (monitor sees 403 → in ignore list for this test)". Test instead asserts full URL redirect to `/dashboard` and never checks a hidden button, a forced form, or a monitored 403. | `ui-14-isolation-negative.spec.ts` — `'delivery staff cannot reach billing or customer routes'`: `navLink(page,'Customers')` count 0, `goto('/customers')`, `toHaveURL(/.*dashboard/)`. Spec §9 U14 scenario row. |
| G9 | **Batch runner `run-dairypro-ui-tests.bat` covers only U01–U08** — U09–U14 never run via the provided automation | **High** — no DB reset occurs before U09–U14 either (they are absent from the script), so the documented reset-before-every-run rule (§4.2) does not protect the second half of the suite. | `run-dairypro-ui-tests.bat` — 13 steps, last is `[13/13] UI test 08`; no U09–U14 entries. Spec §8 ("Run the suites in EXACTLY this order, U01–U14"). |
| G10 | **`tests/fixtures/helpers.ts` is dead code** — none of the 14 suites import it | **Medium** — it contains the only `loginAs` that waits for the `/users/accessible-resources` 200 response (a documented race fix, per its own doc-block). No suite uses it, so the race fix it documents is not applied anywhere; each file re-implements a different login (5 variants exist). | Grep: `fixtures/helpers` across `tests\` → 0 imports. `helpers.ts` doc-block: "loginAs … WAITS for the accessible-resources call … without this wait … ProtectedRoute bounces the user". |
| G11 | **Login pacing is implemented 3 different ways and missing in several files** | **Medium** — §4.3 prescribes a global budget; instead: ui-09 uses a batch cooldown (4 logins → 60s), ui-10/11/12/14 use `paceLogin` (4/66s window), ui-08 uses a fixed 12s settle delay, and ui-01–ui-07 have no pacing at all (they rely on the runner's `optimize:clear` between files). | ui-09 `LOGIN_BATCH_SIZE`/`LOGIN_RATE_LIMIT_COOLDOWN_MS`; ui-10/11/12/14 `MAX_LOGINS_PER_WINDOW=4`/`LOGIN_WINDOW_MS=66_000`; ui-08 `LOGIN_SETTLE_DELAY_MS=12_000`; ui-01..07 — no pacing code. Spec §4.3. |
| G12 | **Monitor ignore list does not contain the §5.2 negative-test entries (403/422)** | **Medium** — §5.2: "Any request during deliberate negative test (U14) 403/422" must be in the ignore list. The fixture's default list has only login 401, login 422, favicon 404, vite.svg 404, spinner.svg 404. To date the U10/U14 denied-route tests pass because the SPA redirects client-side (no API 403 occurs), so this is latent, not observed. | `tests/fixtures/monitor.ts` — `ignoredUrls` array (5 entries, no 403, no generic 422 for negative tests). Spec §5.2 table. |

---

## 2. Evidence sources

| Artifact | What was read |
|---|---|
| `FRONTEND_TEST_AUDIT.md` (spec) | Sections §1–§12 incl. §5 monitor rules, §6.1/6.2/6.3 matrices, §7 data, §8 order, §9 all U01–U14 step tables, §10 selector cheat-sheet, §12 pitfalls |
| `tests/ui-01 … ui-14 .spec.ts` (14 files) | Full source of each |
| `tests/fixtures/monitor.ts`, `tests/fixtures/helpers.ts` | Full source |
| `playwright.config.ts`, `package.json`, `run-dairypro-ui-tests.bat` | Full source |
| `TEST_REPORT.md`, `test-results/.last-run.json`, `test-results/*/error-context.md` (8 dirs) | Prior run artifacts |
| Live-DOM probe (during session, stages) | Sidebar structure for manager `9100000001`: top-level sections are `<button>` accordions; `Operations` expanded by default containing `Deliveries`/`POS`/`Subscriptions`; collapsed sections contain **no children in the DOM** (conditional rendering) |

---

## 3. Cross-cutting infrastructure findings

### 3.1 Nothing shared, five login implementations
No suite imports `fixtures/helpers.ts` (G10). Consequently the navigation helpers, the switcher helpers, and the permission-load race fix it documents are duplicated piecemeal across ui-09–ui-14 with behavioral drift (see G11). §4's "keep a global login budget" is not realized by any single shared mechanism.

### 3.2 Monitor ignore policy vs §5.2 (G12)
`assertCleanMonitor` accepts per-test `extraIgnoredUrls` (used by ui-12 for the two documented 500 responses). The **default** list still lacks the §5.2-mandated negative-test entries (403, and 422 outside login). U14's monitor expectations therefore rest on the app's client-side redirect behavior; if any denied route ever returns an API 403, the assertion will fail by design of the fixture, not catch an escalation. **[verify in live UI]**: confirm protected routes never emit API 403 under U10/U14 flows so this remains latent.

### 3.3 Runner covers U01–U08 only (G9)
`run-dairypro-ui-tests.bat` executes exactly 13 steps ending at `UI test 08`; suites U09–U14 and the §4.2 reset before them are absent. TEST_REPORT.md's "batch run" consequently documents only U01–U08.

### 3.4 Timeout overrides are inconsistent
`playwright.config.ts` sets a global `timeout: 60_000`. Per-file overrides:
- ui-08: `8 * 60_000` ✔ (matches §9 "~8 min")
- ui-09: `120_000` ✔, ui-10: `150_000` ✔, ui-12: `180_000` (serial) ✔, ui-14: `150_000` ✔
- **ui-11 and ui-13 have no override** — spec estimates U11 ~6 min and U13 ~5 min across login + several navigations; the audit leaves these at the 60 s default. **[verify in live UI]**: measure whether any ui-11/ui-13 test exceeds 60 s on the LAN; if so, add `test.describe.configure({ timeout })`.

### 3.5 Audited artifacts are stale relative to the current sources
`test-results/.last-run.json` records `status: "failed"` with 8 failed tests, and the 8 `test-results/ui-10-…/error-context.md` artifacts are from an earlier ui-10 variant (the run that failed on `getByRole('link', { name: /Products/i })`). The current ui-10 has since been rewritten (SECTION_CHILDREN map + `paceLogin`). These artifacts no longer reflect the current code and should be regenerated before the next full run.

### 3.6 Runner uses `ssh api-backend`, spec prescribes `api-backend`
The audit (§4.2 and the Execution Checklist) says the old `ssh avinash@192.168.1.230` method is deprecated and to use the `api-backend` command. The `.bat` contains `ssh api-backend "cd /var/www/dairypro-backend/backend && php artisan …"` on every reset/cache line. TEST_REPORT.md indicates these `ssh api-backend` lines ran successfully, so it likely behaves as an alias on this machine, but it is a spec-vs-runner discrepancy worth confirming. **[verify in live UI/SSH config]**.

---

## 4. Per-suite findings

### U01 — `health-login-page.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1. `goto('/login')` URL contains `/login` | `expect(page).toHaveURL(/.*login/)` | ✔ |
| 2. Fields visible | phone, password, Sign-in asserted | ✔ |
| 3. Wrong password → error toast appears | fills `wrongpass123`, asserts `/The provided credentials are incorrect/i` | ✔ (exact backend message is hard-coded; if server wording changes, test breaks — acceptable) |
| 4. Correct login → `/dashboard` | `waitForURL(/.*dashboard/, 30s)` | ✔ |
| 5. Monitor clean | `assertCleanMonitor` | ✔ |

**No gaps found.**

### U02 — `portal-login-mode.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1. Login → dashboard | ✔ | ✔ |
| 2. "Portal Mode" badge | `getByText('Portal Mode').first()` visible | ✔ |
| 3. "All Businesses" BusinessSwitcher | button visible | ✔ |
| 4. BranchSwitcher absent (count 0) | `getByRole('button', { name: /All Branches/ })` count 0 | ✔ |
| 5. Nav: "Dashboard, Businesses under Portal; Users, Branches visible" | asserts `Dashboard`, `Portal`, `Manage Users`, `Manage Branches`, `Portal Dashboard` | ⚠️ **[verify in live UI]** — spec wording says "Users, Branches", test locators say "Manage Users"/"Manage Branches"/"Portal Dashboard". If portal sidebar labels differ from the test locators this step would silently pass/fail on wrong objects. |
| 6. Monitor clean | ✔ | ✔ |

### U03 / U04 — `create-business-1/2.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1. Login → dashboard | ✔ | ✔ |
| 2. Navigate `/portal`, business list renders (empty initially) | **Not performed** — test goes directly to `/portal/businesses/create` | ❌ **Missing** |
| 3. Click "Create Business" → form opens | **Not performed** — form opened via direct URL, the create button flow is never exercised | ❌ **Missing** |
| 4. Business Type / Subscription Plan (spec: shadcn combobox — click trigger, click option) | `page.locator('main select')` `.selectOption({ label: 'Dairy' })` / `'Standard'` | ⚠️ native-select interaction instead of combobox; works if the deployed app renders native `<select>`; **[verify in live UI]** which control is actually rendered — if shadcn, `main select` may match a hidden proxy |
| 5. Success: toast + row appears | `waitForURL(/\/portal$/)` + `getByText('Anand Dairy'/'Gokul Dairy Farm')` | ✔ (row; **toast not explicitly asserted**) |
| 6. Owner create: "Branch is auto-selected when the business has exactly one branch; if not, choose 'Main Branch'" | `branchSelect … selectOption({ index: 0 })` only **if visible**; no assertion of which branch was selected | ❌ **Missing/weak** — selecting `index: 0` may pick a placeholder ("Select primary branch") rather than Main Branch; nothing verifies the chosen branch value. **[verify in live UI]** — if owner was created with an empty branch, downstream branch-scoped tests would be affected |
| 7. Fill owner form | name/phone/email/password | ✔ |
| 8. Success toast; **owner listed on business detail page** | asserts only `/created successfully/i` toast | ❌ **Missing** — "owner listed" assertion |
| 9. Logout → `/login` | ✔ | ✔ |
| 10. Monitor clean | ✔ | ✔ |

### U05 / U06 — `owner{1,2}-branch-mode.spec.ts`
All spec steps (Business Mode badge, BusinessSwitcher absent, BranchSwitcher "All Branches" visible, nav shows Operations/Customer/Inventory/Users/Branches, no Portal links) are asserted including the accordion-button fix (System Administration expanded before Users/Branches). **No gaps found.**

### U07 — `branch-2-creation.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1–8 owner 1 creates Branch 2, list shows it, switcher shows it, Branch Mode + back | implemented | ✔ |
| 2. "branch list shows Main Branch" pre-creation | **Not asserted** — test opens Branches page and immediately clicks Add Branch; no assertion that Main Branch is present in the list | ❌ **Missing** (minor) |
| 9. **"Logout, repeat 1–8 for owner 2 — same for Gokul"** | **Not implemented** — file has a single test for `9000000001` | ❌ **Critical (G1)** |
| 10. Monitor clean | only owner-1 path | ✔ (partial) |

Impact of G1: Gokul Dairy Farm (`920000000x` users) has no Branch 2. U11's portal-owner branch test uses Branch 2 of Anand (works), but nothing downstream ever exercises Gokul Branch 2, and the audit's data-state requirement (§11, "Branches: MAIN, BR2 ×2") is not met.

### U08 — `user-matrix.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1. login owner 1 | ✔ | ✔ |
| 2. `/users` — "list shows at least the owner" | **Not asserted** — test navigates to Users page then immediately clicks Add User | ❌ **Missing** (minor) |
| 3–8. Add User; 4 role checkboxes enabled; create manager/accountant/counter/delivery with exact phones + Main Branch + only-target role | implemented incl. `input[name="roles"]` value-selection and branch `<select name="branch_id">` Main Branch | ✔ |
| 9. List assertions (4 rows, correct role badges) | card-scoped `getByRole('heading', { name: user.name, exact: true })` + role text | ✔ |
| 10–11. manager login; Add User → role checkboxes **disabled** + red note | `getByRole('checkbox', …)` toBeDisabled ×4 + split `'Permission Denied:'` + reason text (documented split-text fix) | ✔ |
| 12. Repeat all for owner 2 | ✔ (test `owner 2 creates 4 staff users` + manager-2 check) | ✔ |
| 13. Monitor clean | ✔ | ✔ |

### U09 — `role-mode-authorization.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1. login (paced) | ✔ (4-login batch + 60 s cooldown before 5th) | ✔ |
| 2–4. ModeIndicator / BusinessSwitcher / BranchSwitcher absent | `toHaveCount(0)` on mode texts and switcher buttons | ✔ |
| 5. header shows **name/role badge** | asserts only role text (`getByText(user.role)`); user **name** not asserted | ⚠️ name missing (minor) |
| 6. **Nav contains ONLY resources allowed by §6.2** | **Entirely absent** — zero sidebar assertions | ❌ **High (G2)** |
| 7. `/customers` loads; **shows ONLY own branch customers (0 or a few)** | `goto('/customers')` + `networkidle` only; no table/count assertion | ❌ **High (G3)** |
| 8. Monitor clean | ✔ | ✔ |

### U10 — `role-permission-verification.spec.ts` (current rewritten version)
| Spec step | Implementation | Status |
|---|---|---|
| 1. Login (paced) | ✔ `paceLogin` (4/66 s) | ✔ |
| 2–3. Allowed present / denied absent via nav | `checkNavItems` over `SECTION_CHILDREN` map | ✔ for listed items (map's unverified edges — see note) |
| 4. Denied URL → `/dashboard` for **each** denied resource ("Assert BOTH") | only 2 routes per role: `/users`,`/branches` (accountant), `/users`,`/reports` (counter), `/billing`,`/users` (delivery); **manager has none** (Portal `denied` checked only in nav, not URL) | ❌ **Partial (G5)** |
| 5. Allowed page action buttons per role row | manager `/users` Add User + disabled checkboxes ✔; **accountant/counter/delivery: none** | ❌ **High (G4)** |
| 6. Monitor clean | ✔ | ✔ |

Notes (evidence-based, not assertions):
- `SECTION_CHILDREN` assigns `Billing` under `Customer Management` and `Reports` under `Analytics & Reports`. The live-DOM probe session verified only the default-open `Operations` group (`Deliveries`/`POS`/`Subscriptions` are direct children) and that collapsed groups contain **no children in the DOM**. The contents of the other collapsed groups (hence `Billing`, `Purchase Orders`, `Goods Receipts`, `Analytics`, etc.) could not be independently verified from captured evidence and should be **[verify in live UI]**.
- Denied items mapped to a section the role does not have are **skipped, not asserted** (`openSection` returns false → no count check). E.g. accountant's denied `Users`/`Branches` (System Administration absent for accountant) pass because the section doesn't exist, not because an assertion proved absence. Functionally equivalent, but the suite does not *prove* denial for those items.
- Audit-internal inconsistency: §6.2 grants manager `counter_sale` (POS ✅), but the U10 role row for manager omits POS and the test's `manager.allowed` also omits it; the test matches the row, not §6.2. Note, not a test bug.

### U11 — `branch-context-gating.spec.ts`
| Spec scenario | Implementation | Status |
|---|---|---|
| portal_owner Portal Mode `/inventory`: Adjust Stock **disabled**; Add Stock gated same way | Adjust Stock disabled ✔; **Add Stock asserted ENABLED with a `bug` annotation** ("expected it to be gated like Adjust Stock") | ⚠️ Spec-vs-app deviation is *documented in the test* (TEST_REPORT philosophy: annotate, don't silently accept) — the spec step is not met by the app |
| portal_owner Portal Mode `/customers`: Add Customer disabled | ✔ | ✔ |
| portal_owner Business Mode: `/inventory` still gated | ✔ | ✔ |
| portal_owner Branch Mode: Adjust Stock **enabled; clicking opens the form** | enabled ✔; **form-open on click not asserted** | ⚠️ half of spec step missing (minor) |
| business_owner Business Mode `/customers`: **Add Customer disabled** | asserts `buttonState(...) === 'absent'` — **absent, not disabled** | ⚠️ **[verify in live UI]** — spec expects a disabled button; test expects the button to be absent. Either the app hides it (spec wording stale) or the assertion is wrong. Must be resolved against the live DOM |
| business_owner Branch Mode: Add Customer enabled; create via UI → appears in table | ✔ (creates customer with run-tagged phone) | ✔ |
| any staff `/customers`: Add Customer always enabled | ✔ (manager `9100000001`; also asserts no mode badge) | ✔ |
| Monitor clean | ✔ all 4 tests | ✔ |

Timeout: **no `test.describe.configure`** in ui-11 (see 3.4).

### U12 — `deep-operations.spec.ts` — "Run per business (as manager), one branch context at a time"
| Module | Spec | Implementation | Status |
|---|---|---|---|
| Taxonomy | Brand Amul, Category Milk, Subcategory Toned | ✔ all 3 | ✔ |
| Products | **each product from §7.3** (6 items) + price-history renders | only 3 created (Full Cream Milk 1L, Toned Milk 500ml, Paneer 200g); **no price-history check** | ❌ **Partial (G6)** |
| Customers | **each customer from §7.4** (6 items); search by phone; open ledger; totals ₹, no NaN | only 3 created (Sunita, Mahesh, Kavita); **no search, no ledger, no totals check** | ❌ **Partial (G6)** |
| Inventory | Add Stock 100; Adjust +10 / **−5**; movement list updates; stock level changes | Add 100 ✔; Adjust +10 ✔; **no −5 case**; movement list not asserted (poll asserts only Total Products > 0) | ⚠️ partial |
| Subscriptions | morning + evening; **pause; resume**; list shows; analytics renders | morning+evening ✔; **pause/resume not tested** (annotation: "pause/resume controls are not exposed on the list view"); analytics not visited | ❌ **Partial (spec step documented as not implemented)** |
| Deliveries | generate; open; mark Delivered; **status changes; stock reduced; ledger entry; PDF button** | generate ✔, open ✔, mark Delivered ✔; **stock-reduced / ledger / PDF not asserted** | ❌ Partial |
| POS | **(counter_staff)** create counter sale; receipt renders; daily summary updates | executed as **MANAGER** (`9100000001`); receipt text ✔; **daily summary not asserted** | ❌ **Role mismatch + partial (G7)** |
| Billing | record payment (cash ₹500); view invoice; row appears; total sums, no NaN | Record-Payment **form opens only**; **payment never submitted, invoice never viewed, total never checked**; backend payments 500 documented (annotation + ignore) | ❌ **Partial (G7)** |
| Reports | dashboard stats; sales trend; **stock report**; no undefined/NaN | heading + Total Sales + `no 'undefined'`; **stock report not rendered**; NaN% and sales-trend 500 documented as bugs (annotation + ignore) | ❌ Partial |
| Purchase | Supplier; Purchase Order; Goods Receipt | ✔ all 3 (supplier via `input[name=…]`; PO under owner `9000000001` with branch switch; GR) | ✔ |
| **Per business** | "Run per business (as manager)" | only **Anand Dairy (B1)**; **no Gokul (B2) deep operations** (all `loginAs(page, MANAGER)` / owner 9000000001) | ❌ **Gokul Farm missing entirely** |

### U13 — `portal-lifecycle.spec.ts`
| Spec step | Implementation | Status |
|---|---|---|
| 1. login portal owner | ✔ | ✔ |
| 2. `/portal` both businesses + stats | both names + Total Businesses/Total Users/`Branches:` text | ✔ |
| 3. Edit Anand Dairy → change contact phone → save → toast | ✔ (phone `9000000009` via Business Profile, `Save Changes`, toast) | ✔ |
| 4. Business stats page (businesses/branches/users counts) | ✔ (on `/portal` itself, text presence) | ✔ |
| 5. System settings `/portal/integrations/ola-maps` renders; empty key tolerated | placeholder + Save button asserted | ✔ |
| 6. Business Profile loads, editable | ✔ | ✔ |
| 7. Monitor clean | ✔ | ✔ |

Timeout: **no `test.describe.configure`** — single test performs login + 4 navigations + form save at the 60 s default (see 3.4). **[verify in live UI]**.

### U14 — `isolation-negative.spec.ts`
| Spec scenario | Implementation | Status |
|---|---|---|
| Unauthenticated `/dashboard` → `/login` | ✔ | ✔ |
| manager → `/portal` → **redirected to /dashboard** | asserts heading `Dashboard|Access Denied` + no portal text (test comment: app may render explicit Access Denied screen instead of redirect) | ⚠️ spec says "redirected to /dashboard"; test tolerates Access Denied screen — the *no-portal-data* outcome is what is actually asserted. **[verify in live UI]** which behavior the app exhibits |
| accountant → `/users` → /dashboard | nav absence + URL redirect | ✔ |
| delivery → `/billing` → /dashboard | ✔ | ✔ |
| delivery → customers: **Add Customer hidden; direct create blocked; API denial 403 → ignore list** | redirect-to-dashboard asserted instead; **no hidden-button check, no forced create, no monitored 403, and the fixture has no 403 ignore entry** | ❌ **Diverges (G8)** |
| business owner → BusinessSwitcher attempt | switcher trigger count 0; BranchSwitcher visible | ✔ |
| portal owner → Business 1 → Branch 2 → only Branch 2 data (customers) | probe customer created (by business owner, because **portal owner POST /customers returns 500 — documented `bug` annotation**), visible under Branch 2, absent under Main Branch | ✔ with documented app bug; the spec's assumption that the portal owner performs the create is worked around |
| Monitor clean | ✔ | ✔ |

---

## 5. Additional audit-internal inconsistencies (spec vs spec — no changes made)

These are discrepancies *inside* FRONTEND_TEST_AUDIT.md itself, flagged because a test can only satisfy one of the two statements:

1. **U10 manager row vs §6.2:** §6.2 grants manager `counter_sale` (POS ✅); U10 manager row and the test omit POS. The test follows the row.
2. **U11 business_owner Business Mode `Add Customer`:** row says "disabled"; test asserts `absent`. Which is correct depends on the live UI.
3. **U03/U04 dropdowns:** §9 describes shadcn comboboxes; the tests drive native `main select`. Depends on the live UI (the memory-documented U03–U08 walkthroughs used native selects successfully).
4. **§4.2 command form:** `api-backend` (spec) vs `ssh api-backend` (runner, verified working per TEST_REPORT.md).
5. **U12 scope:** "Run per business (as manager)" vs the single-business implementation (B1 only).

---

## 6. Priority-ranked remediation list (for the report reader's action)

1. **U07 G1** — add owner-2 Branch 2 creation (and Main-Branch-list assertion) so Gokul Farm reaches the §11 data state `BR2 ×2`.
2. **U09 G2/G3** — implement per-role "nav contains ONLY §6.2-allowed resources" (accordion-aware) and assert `/customers` branch scoping (0 or own-branch rows).
3. **U10 G4/G5** — add allowed-page action-button checks for accountant/counter/delivery; add a manager `/portal` denial test; extend denied-URL redirects to the remaining denied resources per "Assert BOTH".
4. **U12 G6/G7** — complete §7.3/§7.4 data (6+6), run POS as counter_staff, execute the billing payment/invoice steps once the 500 is fixed, add −5 adjustment, ledger/search/price-history, and decide whether Gokul Farm deep operations are in scope per "Run per business".
5. **U11/U13** — reconcile disabled-vs-absent for business-owner Add Customer against the live DOM; add `test.describe.configure({ timeout })` per audit time estimates after measuring.
6. **U14 G8** — align the delivery `/customers` case with the spec (hidden button / forced-create 403) or update the spec; add the §5.2 403/422 negative-test entries to `monitor.ts` default ignore list.
7. **Runner G9** — extend `run-dairypro-ui-tests.bat` to U09–U14 with the §4.2 reset between them; address 3.5 (stale artifacts) by regenerating `.last-run.json`/error-contexts.
8. **G10/G11** — adopt the shared, access-resources-aware `loginAs` from `helpers.ts` (or delete it), and centralize pacing so all suites honor §4.3 identically.
9. **U03/U04** — assert the empty `/portal` list, the "Create Business" button flow, the owner listing on the business detail page, and the actual branch value chosen (label "Main Branch", not `index: 0`).

---

## 7. Appendix — primary evidence lines (file:line → locator/code)

| File | Line(s) | Evidence |
|---|---|---|
| ui-09-role-mode-authorization.spec.ts | 37–43 | mode/switcher `toHaveCount(0)` only |
| ui-09-role-mode-authorization.spec.ts | 45–48 | role text, `goto('/customers')`, no nav/table assertions |
| ui-10-role-permission-verification.spec.ts | 89–120 | `checkNavItems` (section-mapped allowed/denied) |
| ui-10-role-permission-verification.spec.ts | 121–126 | `testDeniedRoute` definition |
| ui-10-role-permission-verification.spec.ts | 174–183 | denied-route calls (2 per role; none for manager) |
| ui-10-role-permission-verification.spec.ts | 186–190 | manager allowed-page block (Add User + disabled) |
| ui-12-deep-operations.spec.ts | 41 | `const MANAGER = '9100000001'` |
| ui-12-deep-operations.spec.ts | 95–124 | products array — 3 of 6 §7.3 items |
| ui-12-deep-operations.spec.ts | 130–150 | customers array — 3 of 6 §7.4 items |
| ui-12-deep-operations.spec.ts | 216, 333 | monitor extra ignores: sales-trend 500, payments 500 |
| ui-12-deep-operations.spec.ts | 271 | pause/resume annotation ("controls are not exposed") |
| ui-07-branch-2-creation.spec.ts | 56–58 | single test, owner 1 only |
| tests/fixtures/monitor.ts | ignoredUrls | 5 default entries; no 403 / no generic 422 |
| tests/fixtures/helpers.ts | doc-block | accessible-resources race fix; imported by none (grep 0) |
| run-dairypro-ui-tests.bat | steps 1–13 | stops at `UI test 08`; `ssh api-backend` forms |
| test-results/.last-run.json | status | `"failed"`, 8 failedTests (stale ui-10 artifacts) |

*— End of audit. No files were modified.*