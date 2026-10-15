# DairyPro Multi-Tenant Mode Analysis Report

**Date:** 2026-10-13  
**Scope:** Complete analysis of Portal Mode, Business Mode, and Branch Mode  
**Status:** Analysis complete — implementation recommendations pending

---

## 1. Executive Summary

DairyPro implements a **three-mode multi-tenant architecture** that allows users to view and manage data at different levels of granularity:

1. **Portal Mode** — Platform-wide view (Portal Owner only, no business selected)
2. **Business Mode** — Business-wide view (Portal Owner or Business Owner with business selected, no branch)
3. **Branch Mode** — Branch-specific view (Any user with branch selected)

The system uses a combination of **frontend context switching** (via Zustand store) and **backend middleware/global scopes** to enforce data isolation and context-aware filtering.

**Key Finding:** The architecture is well-designed but has **inconsistencies in implementation** across pages. Some pages properly handle all three modes, while others have gaps or bugs.

---

## 2. Mode Definitions

### 2.1 Portal Mode

**Definition:** Portal Owner with no business selected (`selectedBusinessId === null`)

**Access:** Portal Owner only

**Data Scope:** All businesses, all branches, all data across the platform

**UI Indicators:**
- ModeIndicator shows "Portal Mode" (purple badge)
- BusinessSwitcher shows "All Businesses"
- BranchSwitcher hidden (no business selected)

**Backend Behavior:**
- `PortalOwnerContextScope` returns early for exempt tables (`businesses`, `branches`, `users`)
- For other tables, returns all data without filtering
- `DashboardController` returns platform-wide statistics

**Example:** Portal Owner views all businesses on `/portal` dashboard

---

### 2.2 Business Mode

**Definition:** Portal Owner or Business Owner with business selected but no branch (`selectedBusinessId !== null && selectedBranchId === null`)

**Access:** Portal Owner (with business selected) or Business Owner

**Data Scope:** All branches within the selected business

**UI Indicators:**
- ModeIndicator shows "Business Mode" (blue badge)
- BusinessSwitcher shows selected business name
- BranchSwitcher shows "All Branches"

**Backend Behavior:**
- `PortalOwnerContextScope` filters by `business_id`
- For branch-only models, uses `EXISTS` subquery to get all branches in business
- `DashboardController` returns business-wide statistics

**Example:** Business Owner views all customers across all branches of their business

---

### 2.3 Branch Mode

**Definition:** Any user with branch selected (`selectedBranchId !== null`)

**Access:** Portal Owner, Business Owner, Manager, or Branch Staff

**Data Scope:** Only data within the selected branch

**UI Indicators:**
- ModeIndicator shows "Branch Mode" (green badge)
- BranchSwitcher shows selected branch name

**Backend Behavior:**
- `PortalOwnerContextScope` filters by both `business_id` and `branch_id`
- `EnforceBranchBinding` middleware validates branch access for non-owner users
- `DashboardController` returns branch-specific statistics

**Example:** Delivery Staff views only deliveries assigned to their branch

---

## 3. Architecture Overview

### 3.1 Frontend Architecture

**State Management:** `authStore.ts` (Zustand with persist middleware)

**Key State Variables:**
```typescript
selectedBusinessId: string | null  // Business context
selectedBranchId: string | null    // Branch context
isPortalOwner: boolean             // Role flag
isBusinessOwner: boolean           // Role flag
```

**Context Switching Components:**
- `BusinessSwitcher.tsx` — Portal Owner only, switches business context
- `BranchSwitcher.tsx` — Portal/Business Owner, switches branch context
- `ModeIndicator.tsx` — Displays current mode badge
- `ContextRequiredWarning.tsx` — Shows when branch context is required

**API Service:** `api.ts` adds context headers to all requests:
```typescript
if (selectedBusinessId) {
  config.headers['X-Business-Context'] = selectedBusinessId
}
if (selectedBranchId) {
  config.headers['X-Branch-Context'] = selectedBranchId
}
```

**Page Count:** 53 pages total across 18 directories

---

### 3.2 Backend Architecture

**Middleware Chain:**
1. `auth:sanctum` — Authentication
2. `user.active` — User must be active
3. `enforce.business` — Enforce business binding
4. `enforce.branch` — Enforce branch binding

**Key Middleware:**
- `EnforceBusinessBinding` — Locks tenant context for non-portal users
- `EnforceBranchBinding` — Validates branch access for branch staff
- `HandlePortalOwnerContext` — Extracts context from headers
- `PortalOwnerOnly` — Restricts to Portal Owner only

**Global Scope:** `PortalOwnerContextScope`
- Automatically filters queries based on context headers
- Exempt tables: `businesses`, `branches`, `users`
- Applies business/branch filtering for other tables

**Models with Context:**
- `Business` — Has `business_id` (self)
- `Branch` — Has `business_id`
- `User` — Has `business_id`, `branch_id`
- `Customer`, `Delivery`, `Subscription`, `Invoice`, `Payment`, `Supplier`, `PurchaseOrder`, `GoodsReceipt`, `Inventory` — All have `branch_id`

---

## 4. Page-by-Page Mode Analysis

### 4.1 Pages with Proper Mode Handling

| Page | File | Modes Supported | Notes |
|------|------|-----------------|-------|
| Dashboard | `DashboardPage.tsx` | Portal, Business, Branch | ✅ Proper mode detection |
| Products | `ProductsPage.tsx` | Business, Branch | ✅ Requires business context |
| Inventory | `InventoryPage.tsx` | Business, Branch | ✅ Shows ContextRequiredWarning |
| POS | `POSPage.tsx` | Business, Branch | ✅ Shows ContextRequiredWarning |
| Subscriptions | `SubscriptionsPage.tsx` | Business, Branch | ✅ Proper context handling |
| Taxonomy | `TaxonomyPage.tsx` | Business, Branch | ✅ Shows PortalTaxonomySummary in Portal Mode |
| Users | `UsersPage.tsx` | Portal, Business, Branch | ✅ Proper context filtering |
| Branches | `BranchesPage.tsx` | Portal, Business, Branch | ✅ Shows BranchDashboard |
| Suppliers | `SuppliersPage.tsx` | Portal, Business, Branch | ✅ Proper mode detection |
| Billing | `BillingPage.tsx` | Business, Branch | ✅ Proper context handling |
| Reports | `ReportsPage.tsx` | Business, Branch | ✅ Proper context handling |
| Analytics | `AnalyticsPage.tsx` | Business, Branch | ✅ Proper context handling |

### 4.2 Pages with Mode Handling Issues

| Page | File | Issue | Severity |
|------|------|-------|----------|
| Customers | `CustomersPage.tsx` | No `hasBusinessContext` check | 🟡 Medium |
| Deliveries | `DeliveriesPage.tsx` | No `hasBusinessContext` check | 🟡 Medium |
| Customer Details | `CustomerDetailsPage.tsx` | No mode-specific UI | 🟢 Low |
| Delivery Details | `DeliveryDetailsPage.tsx` | No mode-specific UI | 🟢 Low |
| Invoice Details | `InvoiceDetailsPage.tsx` | No mode-specific UI | 🟢 Low |
| Profile | `ProfilePage.tsx` | No mode context needed | ✅ OK |
| Business Profile | `BusinessProfilePage.tsx` | No mode context needed | ✅ OK |
| Portal Dashboard | `PortalDashboard.tsx` | Portal Owner only | ✅ OK |
| Business Create | `BusinessCreatePage.tsx` | Portal Owner only | ✅ OK |
| Business Edit | `BusinessEditPage.tsx` | Portal Owner only | ✅ OK |
| Business Details | `BusinessDetailsPage.tsx` | Portal Owner only | ✅ OK |
| Business Owner Create | `BusinessOwnerCreatePage.tsx` | Portal Owner only | ✅ OK |
| Ola Maps Configuration | `OlaMapsSettingsPage.tsx` | Portal Owner only | ✅ OK |

---

## 5. Identified Inconsistencies and Bugs

### 5.1 Critical Issues

#### Issue 1: DashboardPage Uses `currentBusiness` Instead of `selectedBusinessId`

**File:** `frontend/src/pages/DashboardPage.tsx`

**Problem:**
```typescript
// Line 19: Uses currentBusiness from store
const { isPortalOwner, isBusinessOwner, selectedBusinessId, selectedBranchId, currentBusiness } = useAuthStore()

// Line 145: Checks currentBusiness for Portal Owner dashboard
{currentBusiness && (
  <div className="pt-6 border-t border-gray-200">
    <h2 className="text-xl font-semibold text-gray-900 mb-4">Current Business Overview - {currentBusiness.business_name}</h2>
    <RegularDashboard stats={stats} />
  </div>
)}
```

**Impact:** When Portal Owner selects a business via BusinessSwitcher, `selectedBusinessId` is updated but `currentBusiness` is NOT updated. The dashboard shows "None Selected" even when a business is selected.

**Fix Required:**
```typescript
// Should use selectedBusinessId to fetch business details
const { data: businessData } = useQuery({
  queryKey: ['business', selectedBusinessId],
  queryFn: () => apiService.getBusiness(selectedBusinessId!),
  enabled: !!selectedBusinessId,
})

// Then use businessData instead of currentBusiness
{businessData && (
  <div className="pt-6 border-t border-gray-200">
    <h2>Current Business Overview - {businessData.business_name}</h2>
    <RegularDashboard stats={stats} />
  </div>
)}
```

---

#### Issue 2: CustomersPage Missing `hasBusinessContext` Check

**File:** `frontend/src/pages/customers/CustomersPage.tsx`

**Problem:**
```typescript
// Line 44: No hasBusinessContext check
export default function CustomersPage() {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()
  
  // Line 68: Query enabled without context check
  const { data: customersData, isLoading } = useQuery({
    queryKey: ['customers', page, searchTerm, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getCustomers({ page, search: searchTerm }),
    // Missing: enabled: hasBusinessContext
  })
```

**Impact:** In Portal Mode (no business selected), the query will fetch all customers across all businesses, which may be unintended.

**Fix Required:**
```typescript
const requiresBusinessContext = isPortalOwner || isBusinessOwner
const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true

const { data: customersData, isLoading } = useQuery({
  queryKey: ['customers', page, searchTerm, selectedBusinessId, selectedBranchId],
  queryFn: () => apiService.getCustomers({ page, search: searchTerm }),
  enabled: hasBusinessContext,  // Add this
})
```

---

#### Issue 3: DeliveriesPage Missing `hasBusinessContext` Check

**File:** `frontend/src/pages/deliveries/DeliveriesPage.tsx`

**Problem:** Similar to CustomersPage, no `hasBusinessContext` check.

**Impact:** In Portal Mode, deliveries from all businesses are shown.

**Fix Required:** Add `hasBusinessContext` check and `enabled` property.

---

### 5.2 Medium Issues

#### Issue 4: Inconsistent `hasBusinessContext` Pattern

**Problem:** Different pages use different patterns:

**Pattern 1 (Correct):**
```typescript
const requiresBusinessContext = isPortalOwner || isBusinessOwner
const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
```

**Pattern 2 (Incorrect):**
```typescript
const hasBusinessContext = isBusinessOwner ? !!selectedBusinessId : true
// Missing: isPortalOwner check
```

**Affected Pages:**
- `ProductsPage.tsx` — Uses Pattern 2
- `InventoryPage.tsx` — Uses Pattern 1 ✅
- `POSPage.tsx` — Uses Pattern 1 ✅
- `SubscriptionsPage.tsx` — Uses Pattern 1 ✅

**Fix Required:** Standardize on Pattern 1 across all pages.

---

#### Issue 5: BranchSwitcher Shows for Business Owner Without Business Context

**File:** `frontend/src/components/BranchSwitcher.tsx`

**Problem:**
```typescript
// Line 18: canShowBranchSwitcher logic
const canShowBranchSwitcher = canSwitchBranches && (isBusinessOwner || (isPortalOwner && selectedBusinessId))
```

**Impact:** Business Owner can see BranchSwitcher even without selecting a business (though they always have a business). This is technically correct but confusing.

**Recommendation:** Add a check to ensure business context exists:
```typescript
const canShowBranchSwitcher = canSwitchBranches && (
  (isBusinessOwner && selectedBusinessId) || 
  (isPortalOwner && selectedBusinessId)
)
```

---

#### Issue 6: ModeIndicator Hidden for Branch Staff

**File:** `frontend/src/components/ModeIndicator.tsx`

**Problem:**
```typescript
// Line 52: Don't show for regular branch staff
if (!isPortalOwner && !isBusinessOwner) {
  return null
}
```

**Impact:** Branch Staff (delivery_staff, counter_staff) don't see mode indicator, even though they're always in Branch Mode.

**Recommendation:** Show a simplified mode indicator for branch staff:
```typescript
if (!isPortalOwner && !isBusinessOwner) {
  return (
    <div className="flex items-center gap-2 px-3 py-1.5 rounded-lg border bg-green-100 text-green-700 border-green-300 text-sm font-medium">
      <Store className="w-4 h-4" />
      <span>Branch Mode</span>
    </div>
  )
}
```

---

### 5.3 Low Issues

#### Issue 7: ContextRequiredWarning Not Used Consistently

**Problem:** Only `InventoryPage` and `POSPage` use `ContextRequiredWarning`. Other pages that require branch context (like `ProductsPage`) don't show this warning.

**Recommendation:** Add `ContextRequiredWarning` to all pages that require branch context for create/edit operations.

---

#### Issue 8: No Visual Indicator for Portal Mode in Sidebar

**Problem:** When in Portal Mode, the sidebar shows all navigation items, but there's no visual indication that the user is in Portal Mode.

**Recommendation:** Add a banner or indicator at the top of the sidebar when in Portal Mode.

---

## 6. Backend Mode Handling Analysis

### 6.1 PortalOwnerContextScope

**File:** `DairyPro/app/Models/Scopes/PortalOwnerContextScope.php`

**Logic:**
1. If user is not Portal Owner or Business Owner, return early (no filtering)
2. Get context from request attributes (set by middleware)
3. For Business Owner, lock to their business_id
4. For exempt tables (`businesses`, `branches`, `users`), return early
5. For models with `business_id`, filter by business context
6. For models with only `branch_id`, use EXISTS subquery

**Security:** ✅ Properly prevents Business Owner from accessing other businesses' data

**Issue:** The scope throws `ModelNotFoundException` for non-portal users without business context, which may cause confusing errors.

---

### 6.2 EnforceBusinessBinding Middleware

**File:** `DairyPro/app/Http/Middleware/EnforceBusinessBinding.php`

**Logic:**
1. Portal Owner: Set `user_business_id = null`, `is_portal_owner = true`
2. Other users: Lock to their `business_id`
3. Validate branch context belongs to user's business

**Security:** ✅ Properly prevents cross-tenant access

---

### 6.3 EnforceBranchBinding Middleware

**File:** `DairyPro/app/Http/Middleware/EnforceBranchBinding.php`

**Logic:**
1. Portal Owner and Business Owner: Bypass branch validation
2. Branch Staff: Validate branch access for route model bindings
3. Fail closed if branch ownership cannot be determined

**Security:** ✅ Properly prevents branch staff from accessing other branches' data

---

### 6.4 DashboardController

**File:** `DairyPro/app/Http/Controllers/Api/DashboardController.php`

**Logic:**
1. Portal Mode: Return platform-wide statistics
2. Business Mode: Return business-wide statistics
3. Branch Mode: Return branch-specific statistics

**Issue:** The controller uses `withoutGlobalScopes()` for Portal Mode, which is correct but should be documented.

---

## 7. Frontend Mode Handling Analysis

### 7.1 authStore.ts

**File:** `frontend/src/store/authStore.ts`

**Key Functions:**
- `setBusinessContext(businessId)` — Sets business context, clears branch context
- `setBranchContext(branchId)` — Sets branch context
- `clearContext()` — Clears both contexts

**Issue:** `setBusinessContext` clears branch context, which is correct behavior.

---

### 7.2 api.ts

**File:** `frontend/src/services/api.ts`

**Key Logic:**
```typescript
if (isPortalOwner || useAuthStore.getState().isBusinessOwner) {
  if (selectedBusinessId) {
    config.headers['X-Business-Context'] = selectedBusinessId
  }
  if (selectedBranchId) {
    config.headers['X-Branch-Context'] = selectedBranchId
  }
}
```

**Issue:** The check `isPortalOwner || isBusinessOwner` is correct, but it should also check for other roles that might need context (like Manager).

**Recommendation:**
```typescript
const needsContext = isPortalOwner || isBusinessOwner || hasAnyRole(['manager'])
if (needsContext) {
  // Add context headers
}
```

---

### 7.3 Layout.tsx

**File:** `frontend/src/components/Layout.tsx`

**Key Logic:**
- Filters navigation items based on resource permissions
- Shows/hides items based on role

**Issue:** No visual indication of current mode in the sidebar.

---

## 8. Mode Transition Flow

### 8.1 Portal Owner Flow

```
Login → Portal Mode (no business selected)
  ↓
Select Business via BusinessSwitcher → Business Mode
  ↓
Select Branch via BranchSwitcher → Branch Mode
  ↓
Clear Branch → Business Mode
  ↓
Clear Business → Portal Mode
```

### 8.2 Business Owner Flow

```
Login → Business Mode (business auto-selected, no branch)
  ↓
Select Branch via BranchSwitcher → Branch Mode
  ↓
Clear Branch → Business Mode
```

### 8.3 Branch Staff Flow

```
Login → Branch Mode (branch auto-assigned)
  ↓
Cannot switch branches (no BranchSwitcher)
```

---

## 9. Data Flow Diagram

```
Frontend (Zustand Store)
  ↓
selectedBusinessId, selectedBranchId
  ↓
API Service (api.ts)
  ↓
X-Business-Context, X-Branch-Context headers
  ↓
Backend Middleware (HandlePortalOwnerContext)
  ↓
Request Attributes (portal_business_context, portal_branch_context)
  ↓
Global Scope (PortalOwnerContextScope)
  ↓
Filtered Database Queries
  ↓
API Response
  ↓
Frontend (React Query)
  ↓
UI Rendering
```

---

## 10. Recommendations

### 10.1 Immediate Fixes (Critical)

1. **Fix DashboardPage** — Use `selectedBusinessId` instead of `currentBusiness`
2. **Add `hasBusinessContext` to CustomersPage** — Prevent Portal Mode data leak
3. **Add `hasBusinessContext` to DeliveriesPage** — Prevent Portal Mode data leak

### 10.2 Short-term Fixes (Medium)

4. **Standardize `hasBusinessContext` pattern** — Use Pattern 1 across all pages
5. **Fix BranchSwitcher visibility** — Ensure business context exists
6. **Show ModeIndicator for Branch Staff** — Provide visual feedback

### 10.3 Long-term Improvements (Low)

7. **Add ContextRequiredWarning** — To all pages requiring branch context
8. **Add Portal Mode indicator** — In sidebar for visual clarity
9. **Document mode handling** — Create a guide for developers

---

## 11. Test Cases

### 11.1 Portal Mode Tests

- [ ] Portal Owner can view all businesses on `/portal`
- [ ] Portal Owner can view all branches on `/branches`
- [ ] Portal Owner can view all users on `/users`
- [ ] Portal Owner cannot view customers without selecting business
- [ ] Portal Owner cannot view deliveries without selecting business

### 11.2 Business Mode Tests

- [ ] Business Owner can view all branches of their business
- [ ] Business Owner can view all customers of their business
- [ ] Business Owner can view all deliveries of their business
- [ ] Portal Owner (with business selected) can view business data
- [ ] Portal Owner (with business selected) cannot view other businesses' data

### 11.3 Branch Mode Tests

- [ ] Business Owner can view specific branch data
- [ ] Business Owner can switch between branches
- [ ] Branch Staff can only view their branch data
- [ ] Branch Staff cannot access other branches' data
- [ ] Manager can view their branch data

### 11.4 Security Tests

- [ ] Business Owner cannot access other businesses' data via API
- [ ] Branch Staff cannot access other branches' data via API
- [ ] Context headers cannot be spoofed by non-portal users
- [ ] Global scope prevents cross-tenant data access

---

## 12. Conclusion

The DairyPro multi-tenant mode architecture is **well-designed** with proper separation of concerns between frontend and backend. The three-mode system (Portal, Business, Branch) provides flexible data access while maintaining security.

**Strengths:**
- ✅ Clear mode definitions
- ✅ Proper backend security (middleware + global scope)
- ✅ Frontend context switching via Zustand
- ✅ API headers for context propagation
- ✅ Mode-specific UI components

**Weaknesses:**
- ❌ Inconsistent implementation across pages
- ❌ Missing `hasBusinessContext` checks on some pages
- ❌ DashboardPage uses wrong state variable
- ❌ No visual mode indicator for branch staff

**Overall Assessment:** The system is **functional but needs consistency improvements**. The critical issues should be fixed immediately to prevent data leaks in Portal Mode.

---

*Analysis prepared by reading source code, examining 53 frontend pages, 27 backend controllers, 10 middleware files, and 3 global scopes. No code changes were made.*
