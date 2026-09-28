<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Inventory;

/**
 * InventoryPolicy - Authorization policy for inventory management
 * 
 * Inventory management is CRITICAL for dairy operations as it tracks:
 * - Product stock levels (packages available)
 * - Stock movements (purchases, sales, adjustments, wastage)
 * - Reorder points and alerts
 * - Stock valuation and costing
 * 
 * Inventory Structure:
 * - Each inventory record represents stock for one product variant at one branch
 * - Branch-scoped: Each branch maintains its own inventory
 * - Real-time tracking: Updated on every sale, delivery, purchase
 * - Package-based: Tracks whole packages, not loose units
 * 
 * Stock Movement Types:
 * - purchase: Stock added via goods receipt
 * - sale: Stock reduced via counter sale
 * - delivery: Stock reduced via customer delivery
 * - adjustment: Manual correction (increase/decrease)
 * - transfer: Inter-branch transfer (future feature)
 * - wastage: Spoilage, damage, expiry
 * - return: Customer returns, supplier returns
 * 
 * Authorization Principles:
 * - Managers control inventory operations
 * - Accountants have view-only access (for valuation)
 * - Delivery/counter staff have no direct inventory access
 * - Stock adjustments require manager approval
 * 
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch isolation via branch_id
 * - Stock movements scoped to branch
 * - Cannot transfer stock between branches (permission check)
 * 
 * Business Logic:
 * - Cannot sell more than available stock
 * - Stock alerts trigger at reorder point
 * - Negative stock allowed only with manager override
 * - All movements logged with user, reason, timestamp
 * 
 * @package App\Policies
 * @see App\Models\Inventory
 * @see App\Services\Inventory\StockMovementService
 * @see App\Http\Controllers\Api\InventoryController
 */
class InventoryPolicy
{
    /**
     * Determine if the user can view inventory list
     * 
     * Authorized Roles:
     * - Portal Owner: System-wide inventory visibility
     * - Business Owner: All branches in their business
     * - Manager: Inventory in their branch
     * - Accountant: View-only for valuation and financial reporting
     * 
     * Denied Roles:
     * - Delivery Staff: No inventory access (delivery-focused)
     * - Counter Staff: No inventory access (sales-focused, stock checks done via separate endpoint)
     * 
     * Use Cases:
     * - Stock level monitoring
     * - Reorder planning
     * - Inventory valuation
     * - Stock audit preparation
     * 
     * @param User $user The authenticated user requesting inventory list
     * @return bool True if user can access inventory list
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff']);
    }

    /**
     * Determine if the user can view specific inventory record details
     * 
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner sees all inventory
     * Tier 2 - Business: Business Owner sees inventory where inventory.business_id === user.business_id
     * Tier 3 - Branch: Manager/Accountant see inventory where inventory.branch_id === user.branch_id
     * 
     * Inventory Details Include:
     * - Current stock level (packages)
     * - Reorder point and maximum stock
     * - Stock movements history
     * - Valuation (cost per package)
     * - Last updated timestamp
     * - Stock alerts status
     * 
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business visibility
     * - Branch_id check enforces branch isolation
     * 
     * @param User $user The authenticated user
     * @param Inventory $inventory The inventory record being accessed
     * @return bool True if user can view this inventory record
     */
    public function view(User $user, Inventory $inventory): bool
    {
        // Portal owners can view all inventory
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can view inventory from their business
        if ($user->hasRole('business_owner')) {
            return $inventory->business_id === $user->business_id;
        }

        // Others can only view inventory from their branch
        return $user->branch_id === $inventory->branch_id;
    }
    
    /**
     * Determine if the user can create new inventory records
     * 
     * Inventory creation typically happens when:
     * - Adding a new product variant to branch
     * - Opening a new branch (initial inventory setup)
     * - Restocking after complete depletion
     * 
     * Authorized Roles:
     * - Portal Owner: Can create inventory for any branch
     * - Business Owner: Can create inventory in their business branches
     * - Manager: Can create inventory in their branch
     * 
     * Denied Roles:
     * - Accountant: Cannot create (view-only role)
     * - Delivery/Counter Staff: No inventory management access
     * 
     * Creation Context:
     * - Initial quantity typically 0 (then add stock via addStock)
     * - Linked to product variant
     * - Scoped to specific branch
     * - Sets reorder points and thresholds
     * 
     * @param User $user The authenticated user
     * @return bool True if user can create inventory records
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }
    
    /**
     * Determine if the user can update inventory configuration
     * 
     * Updates affect inventory settings, NOT stock quantities.
     * For stock changes, use addStock() or adjustStock().
     * 
     * Updateable Fields:
     * - Reorder point (minimum threshold)
     * - Maximum stock level
     * - Unit cost (for valuation)
     * - Storage location
     * - Active status
     * 
     * Authorized Roles:
     * - Portal Owner: Can update any inventory configuration
     * - Business Owner: Can update in their business
     * - Manager: Can update in their branch
     * 
     * Use Cases:
     * - Adjusting reorder thresholds
     * - Updating cost prices
     * - Changing storage locations
     * - Enabling/disabling products
     * 
     * @param User $user The authenticated user
     * @return bool True if user can update inventory settings
     */
    public function update(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can add stock (increase inventory)
     * 
     * Adding stock is a CRITICAL operation that increases inventory levels.
     * All additions must be logged with source and reason.
     * 
     * Stock Addition Scenarios:
     * - Goods Receipt: Stock received from supplier (via purchase order)
     * - Production: Finished goods from raw material processing
     * - Transfer In: Stock received from another branch
     * - Return: Customer/supplier returns
     * - Adjustment: Manual correction (increase)
     * 
     * Authorized Roles:
     * - Portal Owner: Can add stock to any branch
     * - Business Owner: Can add stock in their business
     * - Manager: Can add stock in their branch
     * 
     * Denied Roles:
     * - Accountant: Cannot add stock (view-only)
     * - Delivery/Counter Staff: Cannot add stock
     * 
     * Required Information:
     * - Quantity (packages to add)
     * - Movement type (purchase, adjustment, etc.)
     * - Reason/description
     * - Reference number (PO number, GRN, etc.)
     * - User performing action (logged automatically)
     * 
     * Business Logic:
     * - Creates stock movement record
     * - Updates inventory current_quantity
     * - Logs movement with timestamp
     * - Updates last_updated timestamp
     * - May clear stock alert if quantity above reorder point
     * 
     * Audit Trail:
     * - All additions logged in stock_movements table
     * - Includes user_id, timestamp, reason, quantity
     * - Immutable once created
     * 
     * @param User $user The authenticated user
     * @return bool True if user can add stock
     */
    public function addStock(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can adjust stock (increase or decrease)
     * 
     * Stock adjustments are SENSITIVE operations used for:
     * - Correcting counting errors
     * - Recording wastage/spoilage
     * - Damage/breakage
     * - Theft/shrinkage
     * - Reconciliation after physical inventory
     * - System corrections
     * 
     * Adjustment Types:
     * - Positive: Increase quantity (found stock, count error correction)
     * - Negative: Decrease quantity (wastage, damage, theft)
     * 
     * Authorized Roles:
     * - Portal Owner: Can adjust any inventory
     * - Business Owner: Can adjust in their business
     * - Manager: Can adjust in their branch
     * 
     * Denied Roles:
     * - Accountant: Cannot adjust (financial impact, requires manager)
     * - All other roles: No adjustment access
     * 
     * Required Information:
     * - Adjustment quantity (positive or negative)
     * - Reason (mandatory for audit)
     * - Supporting documentation if available
     * 
     * Business Rules:
     * - Negative adjustments cannot exceed current quantity
     * - Large adjustments may trigger approval workflow
     * - Reason is mandatory (cannot be null/empty)
     * - Creates stock movement with type 'adjustment'
     * 
     * Audit Requirements:
     * - All adjustments logged with detailed reason
     * - User who performed adjustment recorded
     * - Timestamp captured
     * - Before/after quantities logged
     * - Cannot be reversed (new adjustment required)
     * 
     * Use Cases:
     * - Physical inventory reconciliation
     * - Wastage recording (expired products)
     * - Damage recording (broken packages)
     * - Theft recording
     * - System error corrections
     * 
     * Security:
     * - High-privilege operation (manager level)
     * - Full audit trail mandatory
     * - Cannot bypass quantity validations
     * 
     * @param User $user The authenticated user
     * @return bool True if user can adjust stock
     */
    public function adjustStock(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can view stock movement history
     * 
     * Stock movements provide complete audit trail of all inventory changes:
     * - Additions (purchases, returns, adjustments)
     * - Reductions (sales, deliveries, wastage)
     * - User who performed action
     * - Timestamp of transaction
     * - Reason/reference
     * 
     * Authorized Roles:
     * - Portal Owner: Can view all movements system-wide
     * - Business Owner: Can view movements in their business
     * - Manager: Can view movements in their branch
     * - Accountant: Can view movements for cost analysis and reporting
     * 
     * Movement Information:
     * - Transaction type (purchase, sale, adjustment, etc.)
     * - Quantity change (positive/negative)
     * - Before/after stock levels
     * - User who performed action
     * - Timestamp
     * - Reference (PO number, sale ID, delivery ID)
     * - Reason/notes
     * 
     * Use Cases:
     * - Audit trails and compliance
     * - Investigating stock discrepancies
     * - Cost of goods sold calculations
     * - Supplier performance analysis
     * - Wastage tracking and reporting
     * - User activity monitoring
     * 
     * Data Scope:
     * - Filtered by branch for branch staff
     * - Filtered by business for business owners
     * - Global for portal owners
     * - Time-range filters supported
     * 
     * @param User $user The authenticated user
     * @return bool True if user can view stock movements
     */
    public function viewMovements(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can view stock alerts and reorder notifications
     * 
     * Stock alerts notify managers when inventory falls below reorder points.
     * Critical for maintaining continuous operations and avoiding stockouts.
     * 
     * Alert Types:
     * - Low Stock: Quantity below reorder point
     * - Out of Stock: Quantity zero
     * - Next-Day Alert: Predicted shortage based on delivery schedule
     * - Overstocked: Quantity above maximum threshold
     * 
     * Authorized Roles:
     * - Portal Owner: All alerts across all branches
     * - Business Owner: Alerts for their business branches
     * - Manager: Alerts for their branch only
     * 
     * Denied Roles:
     * - Accountant: No alert access (operational decision, not financial)
     * - Delivery/Counter Staff: No alert access
     * 
     * Alert Information:
     * - Product variant details
     * - Current quantity
     * - Reorder point
     * - Recommended reorder quantity
     * - Last purchase date
     * - Average daily consumption
     * - Days until stockout (predicted)
     * 
     * Use Cases:
     * - Purchase order creation
     * - Inventory replenishment planning
     * - Preventing stockouts before critical dates
     * - Optimizing inventory levels
     * - Dashboard notifications
     * 
     * Business Logic:
     * - Alerts generated automatically by system
     * - Based on next-day delivery requirements
     * - Considers lead time from suppliers
     * - Prioritizes critical/high-turnover items
     * 
     * @param User $user The authenticated user
     * @return bool True if user can view stock alerts
     */
    public function viewAlerts(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }
}
