# DairyPro — Mode & Role Matrix Reference

> **Purpose:** A single reference describing the three view modes (**Portal / Business / Branch**),
> which user roles can use each mode, and which modes are available on each page.
> Everything below was derived from the codebase (frontend `authStore`, `ModeIndicator`,
> `BusinessSwitcher`, `BranchSwitcher`, `ProtectedRoute`, page components; backend
> `config/permissions.php`, `PortalOwnerContextScope`, `HandlePortalOwnerContext`,
> `ChecksDynamicPermissions`).
>
> **Source of truth for role → resource access:** backend `config/permissions.php`.

---

## 1. The three modes at a glance

A mode is a **data-viewing context**, not a separate application. It is driven by two
context values in the auth store (sent to the backend as request headers):

| Mode | Context (frontend state) | Backend headers | Data scope | Header indicator |
|---|---|---|---|---|
| **Portal Mode** | `selectedBusinessId = null`, `selectedBranchId = null` | none sent | All businesses / all branches (aggregated, read-mostly) | Purple globe, *"Viewing all businesses"* |
| **Business Mode** | `selectedBusinessId = <id>`, `selectedBranchId = null` | `X-Business-Context: <id>` | Single business, **all** its branches | Blue building, *"Business-wide view"* |
| **Branch Mode** | `selectedBusinessId = <id>`, `selectedBranchId = <id>` | `X-Business-Context` + `X-Branch-Context` | Single branch of the selected business | Green store, *"Branch operations"* |

Notes:
- The **indicator badge is only rendered for portal/business owners** (`ModeIndicator` returns
  `null` for other roles). Other staff are implicitly always in "their own branch".
- Switching business clears branch context (`setBusinessContext` also clears `selectedBranchId`),
  so a business change lands you back in Business Mode until you pick a branch again.
- **Business owners cannot enter Portal Mode**: their business is fixed by `business_id` on the
  user record; login auto-sets `selectedBusinessId` and leaves `selectedBranchId = null`
  (start in Business Mode). Backend also never honours a context pointing to another business.
- **Portal owners can use all three modes** (Portal → select a business → Business; then
  select a branch → Branch).
- Branch/Manager/Accountant/Counter/Delivery staff do **not** see the switchers and operate
  only on their own branch (data is branch-scoped server-side).

---

## 2. Which roles can use which mode

| Role | Portal Mode | Business Mode | Branch Mode | Can switch business? | Can switch branch? |
|---|:---:|:---:|:---:|:---:|:---:|
| `portal_owner` | ✅ default | ✅ | ✅ | ✅ (BusinessSwitcher) | ✅ (BranchSwitcher) |
| `business_owner` | ❌ (business fixed) | ✅ default | ✅ | ❌ (own business only) | ✅ (BranchSwitcher) |
| `manager` | ❌ | ❌ (no switcher) | ✅ (own branch) | ❌ | ❌ |
| `accountant` | ❌ | ❌ | ✅ (own branch) | ❌ | ❌ |
| `counter_staff` | ❌ | ❌ | ✅ (own branch) | ❌ | ❌ |
| `delivery_staff` | ❌ | ❌ | ✅ (own branch) | ❌ | ❌ |

Implementation notes:
- Switchers visible only for `portal_owner` (BusinessSwitcher) and
  `portal_owner`/`business_owner` (BranchSwitcher); `BranchSwitcher` additionally hides when a
  portal owner has no business selected (`canShowBranchSwitcher`).
- For non-owner roles the backend `PortalOwnerContextScope` returns early (no filtering needed —
  their queries are already branch-bound through `branch_id`), and `checkModelPermission`
  enforces `user.branch_id === model.branch_id`.

---

## 3. Role → resources (backend `config/permissions.php`)

Roles in **bold** are the *default* roles allowed for a resource. Explicit per-user grants can
add access; explicit denials can remove it (denial always wins).

| Resource | Roles (default) |
|---|---|
| `customer` | **portal_owner, business_owner, manager, accountant, counter_staff** |
| `delivery` | **portal_owner, business_owner, manager, delivery_staff** |
| `product` | **portal_owner, business_owner, manager, delivery_staff, counter_staff** |
| `inventory` | **portal_owner, business_owner, manager, accountant, counter_staff** |
| `subscription` | **portal_owner, business_owner, manager, counter_staff, delivery_staff** |
| `counter_sale` (POS) | **portal_owner, business_owner, manager, counter_staff** |
| `invoice` | **portal_owner, business_owner, manager, accountant, counter_staff** |
| `payment` | **portal_owner, business_owner, manager, accountant, counter_staff** |
| `report` | **portal_owner, business_owner, manager, accountant** |
| `user` | **portal_owner, business_owner, manager** |
| `branch` | **portal_owner, business_owner** |
| `supplier` | **portal_owner, business_owner, manager, accountant** |
| `purchase_order` | **portal_owner, business_owner, manager, accountant** |
| `goods_receipt` | **portal_owner, business_owner, manager, accountant** |
| `taxonomy` | **portal_owner, business_owner, manager** |
| `business_profile` | **portal_owner, business_owner** |

---

## 4. Pages → available modes

Legend for the mode column:
- **P** = Portal Mode available; **B** = Business Mode available; **Br** = Branch Mode available.
- A dash (—) means the page is not exposed for that mode (guarded by role/resource and/or by the
  page’s own logic; the page may still be reachable by other roles in their own branch context).
- "Actions require Branch Mode" means the gate is `canActInBranch()`: for **owners** that means
  `selectedBranchId` is set; for **branch-bound staff** it is always true (their own
  `user.branch_id` is used server-side), so their action buttons are always enabled.

### 4.1 System / general

| Page (route) | P | B | Br | Notes |
|---|---|:--:|:--:|:--:|---|
| Login `/login` | — | — | — | Unauthenticated. |
| Dashboard `/dashboard` | ✅ | ✅ | ✅ | Role-agnostic landing page (standalone). |
| Profile `/profile` (in user menu) | ✅ | ✅ | ✅ | Self-service. |

### 4.2 Portal administration (owner-only)

| Page (route) | P | B | Br | Notes |
|---|---|:--:|:--:|:--:|---|
| Portal Dashboard `/portal` | ✅ | — | — | Portal-owner landing. |
| Businesses list / details `/portal/businesses(/:id)` | ✅ | — | — | Portal owner only (Portal Mode). |
| Business create `/portal/businesses/create` | ✅ | — | — | Portal owner only. |
| Business edit `/portal/businesses/:id/edit` | ✅ | — | — | Portal owner only. |
| Business owner create `/portal/businesses/:id/owners/create` | ✅ | — | — | Portal owner only. |
| Ola Maps settings `/portal/integrations/ola-maps` | ✅ | — | — | Nav item `ownerOnlyPortal`; portal owner only. |
| Business Profile `/business-profile` | — | ✅ | — | Resource `business_profile` (portal/business owner); business-scoped. |

### 4.3 Business/Branch operations

| Page (route) | P | B | Br | Notes |
|---|---|:--:|:--:|:--:|---|
| Deliveries `/deliveries` | ✅ | ✅ | ✅ | Read all in P/B; **actions only in Branch Mode** (`canManageDeliveries = … && !!selectedBranchId`). |
| Delivery create `/deliveries/new` | — | — | ✅ | Action requires branch context (create action; guarded). |
| Delivery details `/deliveries/:id` | ✅ | ✅ | ✅ | `view` action. |
| Customers `/customers` | ✅ | ✅ | ✅ | Read all in P/B; create/edit needs branch context. |
| Customer details `/customers/:id` | ✅ | ✅ | ✅ | `view` action. |
| Customer ledger `/customers/:id/ledger` | ✅ | ✅ | ✅ | `viewLedger` action. |
| Subscriptions `/subscriptions` | ✅ | ✅ | ✅ | Portal/business summary in P/B; branch actions need Br. |
| Subscription analytics `/subscriptions/analytics` | ✅ | ✅ | ✅ | `report` resource. |
| Analytics `/analytics/*` | ✅ | ✅ | ✅ | `report` resource. |
| Reports `/reports/*` | ✅ | ✅ | ✅ | `report` resource. |
| POS `/pos/*` | — | — | ✅ | `counter_sale`; effectively branch operations (counter). |
| Products `/products/*` | ✅ | ✅ | ✅ | Read all in P/B; actions (create/edit) need Branch Mode. |
| Taxonomy `/taxonomy/*` | ✅ | ✅ | ✅ | Read in P/B; **create/edit/delete actions require Branch Mode** (`hasBranchContext`). |
| Inventory `/inventory/*` | ✅ | ✅ | ✅ | Read in P/B; stock actions (addStock/adjustStock) need Branch Mode. |
| Billing `/billing/*` (Invoices, Payments, Outstanding, Invoice details) | ✅ | ✅ | ✅ | Payments: **actions require Branch Mode** — read-only in P/B. |
| Users `/users` | ✅ | ✅ | ✅ | Portal owners: group by business; B filters by business; Br filters by branch. |
| Branches `/branches` | ✅ | ✅ | — | `branch` resource (portal/business owner); branch-level management page. |
| Purchase Dashboard `/purchase` | ✅ | ✅ | ✅ | `supplier` resource. |
| Suppliers `/purchase/suppliers` | ✅ | ✅ | ✅ | P = all suppliers; B = business; Br = branch. |
| Supplier form `/purchase/suppliers/new`, `/:id/edit` | — | — | ✅ | `create`/`update` actions; branch context. |
| Supplier details `/purchase/suppliers/:id` | ✅ | ✅ | ✅ | `view` action. |
| Supplier ledger `/purchase/suppliers/:id/ledger` | ✅ | ✅ | ✅ | `viewLedger` action. |
| Purchase orders `/purchase/orders` | ✅ | ✅ | ✅ | `purchase_order`. |
| PO form `/purchase/orders/new|:id|:id/edit` | — | — | ✅ | `create`/`view`/`update`; branch context for create/update. |
| Goods receipts `/purchase/receipts` | ✅ | ✅ | ✅ | `goods_receipt`. |
| GR form `/purchase/receipts/new|:id|:id/edit` | — | — | ✅ | `create`/`view`/`update`. |
| Raw material processing `/purchase/processing` | ✅ | ✅ | ✅ | `goods_receipt`. |
| Processing form `/purchase/processing/new|:id|:id/edit` | — | — | ✅ | `create`/`view`/`update`. |
| Supplier monthly statements `/purchase/suppliers/monthly-statements` | ✅ | ✅ | ✅ | `supplier`. |
| Statement details `/purchase/suppliers/monthly-statements/:id` | ✅ | ✅ | ✅ | `supplier` + `view`/`viewLedger`. |

---

## 5. Mode → what the backend does

| Mode | Backend behaviour |
|---|---|
| Portal Mode | `PortalOwnerContextScope`: no `business_id` → for portal owners **no filtering** (all businesses/branches); exempt tables (`businesses`, `branches`, `users`) always unfiltered for selection UI. Non-owners with no business context → exception. |
| Business Mode | Scope filters by `business_id`; for branch-only models uses `WHERE EXISTS (branches … business_id = ?)` → all branches of that business. |
| Branch Mode | Scope filters by `business_id` **and** `branch_id`. |

Context is carried by `HandlePortalOwnerContext` middleware reading `X-Business-Context` /
`X-Branch-Context` headers. The frontend api interceptor (`src/services/api.ts`) adds them as follows:
- **portal_owner / business_owner**: `X-Business-Context` from `selectedBusinessId`, `X-Branch-Context`
  from `selectedBranchId` (explicit selection required — no implicit fallback).
- **Branch-bound staff (manager, accountant, counter_staff, delivery_staff)**: always sends
  `X-Branch-Context` from `user.branch_id`; the backend `EnforceBusinessBinding` rejects any
  branch header that does not belong to the caller's own business, so this cannot cross tenants.
  (Without this header, `ValidateBranchContext` rejects create/update operations even though
  `getBranchId()` would fall back to `user.branch_id`.)

---

## 6. Permission precedence (backend)

1. **Explicit denial** (`user_permissions.permission = 'denied'`) — always wins.
2. **Explicit grant** (user-specific grant) — overrides role restrictions, still subject to
   branch-scoping for non-owner roles and to the business-boundary rule for business owners.
3. **Role-based default** (from `config/permissions.php`).

Branch scoping rule (non-owner roles): `user.branch_id === model.branch_id`.
Business boundary rule (business_owner): `model.business_id === user.business_id`, enforced
even in the scope (audit C3).
