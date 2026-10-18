# Portal Context Strategy

**Version:** 1.0  
**Date:** 2025-11-21  
**Status:** APPROVED

## Purpose

This document defines the standardized behavior for portal owners and business owners when interacting with multi-tenant resources across different contexts (Portal Mode, Business Mode, Branch Mode).

## Context Headers

Portal owners and business owners use HTTP headers to specify their working context:

- `X-Business-Context`: UUID of the business being managed
- `X-Branch-Context`: UUID of the branch being managed

## Operating Modes

### 1. Portal Mode (Platform-Wide)
**Trigger:** Portal owner with NO context headers  
**Scope:** All businesses, all branches  
**Use Case:** Platform administration, global statistics

### 2. Business Mode
**Trigger:** Portal owner OR business owner with `X-Business-Context` only  
**Scope:** All branches within the specified business  
**Use Case:** Business-wide management, cross-branch reporting

### 3. Branch Mode
**Trigger:** Any user with `X-Branch-Context` OR regular users with their assigned branch  
**Scope:** Single branch only  
**Use Case:** Day-to-day operations, branch-specific management

## Resource-Specific Behavior

### Dashboard Statistics

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | Platform-wide aggregation | No |
| Business | Business-wide aggregation | X-Business-Context |
| Branch | Branch-specific statistics | X-Branch-Context or user.branch_id |

**Implementation:** `DashboardController@statistics`

### Products

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | Summary stats only | No |
| Business | All products in business | X-Business-Context |
| Branch | Products in branch | X-Branch-Context or user.branch_id |

**Decision:** Business owners should see all products across their business branches, not just their assigned branch.

**Implementation:** `ProductController@index`
- Portal Mode: Return summary stats (total products per business)
- Business Mode: Filter by `business_id`, show all branches
- Branch Mode: Filter by `branch_id`

### Subscriptions

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | All subscriptions | No |
| Business | Business subscriptions | X-Business-Context |
| Branch | Branch subscriptions | X-Branch-Context or user.branch_id |

**Implementation:** `SubscriptionController@index` (already correct)

### Inventory & Alerts

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | Not applicable | N/A |
| Business | Aggregated alerts across branches | X-Business-Context |
| Branch | Branch-specific inventory | **REQUIRED** X-Branch-Context or user.branch_id |

**Decision:** Inventory is inherently branch-specific. Always require branch context.

**Implementation:** `DashboardController`, `InventoryController`
- Portal Mode: Show aggregated alert counts across all branches
- Business Mode: Show aggregated alert counts for business branches
- Branch Mode: Show detailed inventory with alerts

### Users

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | All users | No |
| Business | Users in business | X-Business-Context |
| Branch | Users in branch | X-Branch-Context or user.branch_id |

**Implementation:** `UserController@index` (already correct)

### Deliveries

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | All deliveries | No |
| Business | Business deliveries | X-Business-Context |
| Branch | Branch deliveries | **REQUIRED** X-Branch-Context or user.branch_id |

**Decision:** Deliveries are branch-operational. Require branch context for creation/modification.

### Purchase Orders

| Mode | Behavior | Context Required |
|------|----------|------------------|
| Portal | Not applicable | N/A |
| Business | All POs in business | X-Business-Context |
| Branch | Branch POs | **REQUIRED** X-Branch-Context or user.branch_id |

**Decision:** Purchase orders are branch-specific. Always require branch context for operations.

**Implementation:** `PurchaseOrderController` (already enforces branch context)

## Context Resolution Strategy

### Priority Order

1. **Explicit Headers** (for portal/business owners)
   - `X-Branch-Context` takes precedence if provided
   - Falls back to `X-Business-Context` if only business provided
   - Falls back to no context (Portal Mode) if neither provided

2. **User Assignment** (for regular users)
   - Use `user.branch_id` as the branch context
   - Use `user.business_id` as the business context
   - No Portal Mode access for regular users

### Error Handling

#### When Context is Missing

**Option A: Require Context (Strict)**
- Return HTTP 400 with error code `CONTEXT_REQUIRED`
- Use for: Inventory operations, Delivery operations, Purchase orders
- Message: "Branch context required for this operation"

**Option B: Fall Back to Aggregation (Permissive)**
- Default to Portal/Business Mode aggregation
- Use for: Dashboard, Reports, Listings
- No error, return aggregated data

#### When Context is Invalid

- Return HTTP 403 with error code `INVALID_CONTEXT`
- Message: "You do not have access to this business/branch"
- Validate that the context belongs to user's accessible scope

## Implementation Guidelines

### 1. Use PortalContextResolver Helper

```php
use App\Helpers\PortalContextResolver;

$resolver = new PortalContextResolver($request);
$businessId = $resolver->resolveBusinessId();
$branchId = $resolver->resolveBranchId();
$mode = $resolver->getMode(); // 'portal', 'business', or 'branch'
```

### 2. Consistent Error Codes

```php
// Context required
if ($resolver->requiresContext('inventory') && !$branchId) {
    return response()->json([
        'success' => false,
        'error_code' => 'CONTEXT_REQUIRED',
        'message' => 'Branch context required for inventory operations',
    ], 400);
}

// Invalid context
if ($branchId && !$resolver->canAccessBranch($branchId)) {
    return response()->json([
        'success' => false,
        'error_code' => 'INVALID_CONTEXT',
        'message' => 'You do not have access to this branch',
    ], 403);
}
```

### 3. Controller Patterns

```php
public function index(Request $request): JsonResponse
{
    $resolver = new PortalContextResolver($request);
    $user = $request->user();

    if ($user->hasRole('portal_owner') && !$resolver->hasAnyContext()) {
        // Portal Mode
        return $this->getPortalModeData($request);
    }

    if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) 
        && $resolver->hasBusinessContext() && !$resolver->hasBranchContext()) {
        // Business Mode
        return $this->getBusinessModeData($request, $resolver->resolveBusinessId());
    }

    // Branch Mode (default for all users)
    $branchId = $resolver->resolveBranchId() ?? $user->branch_id;
    return $this->getBranchModeData($request, $branchId);
}
```

## Resources Requiring Strict Branch Context

These resources MUST have branch context before any operation:

1. **Inventory** - Stock is tracked per branch
2. **Deliveries** - Assigned to branch delivery staff
3. **Purchase Orders** - Ordered by specific branch
4. **Counter Sales** - Occur at specific branch
5. **Goods Receipts** - Received at specific branch

Return HTTP 400 if branch context is missing for these resources.

## Resources Supporting All Modes

These resources can operate in Portal/Business/Branch modes:

1. **Dashboard** - Aggregates appropriately
2. **Products** - Can list across scopes
3. **Subscriptions** - Can list across scopes
4. **Users** - Can list across scopes
5. **Customers** - Can list across scopes
6. **Invoices** - Can list across scopes
7. **Payments** - Can list across scopes

## Migration Notes

### Controllers to Update

1. **ProductController** - Add Business Mode support for business owners
2. **DashboardController** - Already supports all modes ✓
3. **InventoryController** - Enforce strict branch context
4. **PurchaseOrderController** - Already enforces branch context ✓

### Frontend Implications

- Context switcher in UI for portal/business owners
- Persist selected context in auth store
- Include context headers in all API requests
- Handle `CONTEXT_REQUIRED` errors gracefully

## Testing Strategy

For each controller supporting multiple modes:

1. Test Portal Mode (portal owner, no headers)
2. Test Business Mode (portal/business owner, business header only)
3. Test Branch Mode (any user, branch header or assigned branch)
4. Test context validation (invalid business/branch IDs)
5. Test permission enforcement (regular user trying Portal Mode)

## Approval

This strategy is approved for implementation. All new controllers and existing controller modifications must follow this pattern.

**Next Steps:**
1. Implement PortalContextResolver helper
2. Update ProductController for Business Mode
3. Update documentation for frontend team
4. Add integration tests for context switching
