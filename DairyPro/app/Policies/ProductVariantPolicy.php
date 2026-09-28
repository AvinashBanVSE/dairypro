<?php

namespace App\Policies;

use App\Models\User;
use App\Models\ProductVariant;
use App\Policies\Traits\ChecksDynamicPermissions;

/**
 * ProductVariantPolicy - Authorization policy for product variant management
 * 
 * Product variants represent the ACTUAL products sold in dairy operations:
 * - Different sizes: 500ml, 1L, 5L bottles
 * - Different types: Full cream, toned, double toned
 * - Different packaging: Bottles, pouches, cans
 * - Different brands: Own brand vs third-party
 * 
 * Product Hierarchy:
 * - Product: Base product (e.g., "Milk")
 * - Product Variant: Specific SKU (e.g., "Full Cream Milk 1L")
 * - Each variant has its own pricing, inventory, and attributes
 * 
 * Authorization Principles:
 * - All staff can view products (for sales/delivery)
 * - Creation/modification restricted to managers
 * - Pricing changes require manager approval
 * - Deactivation affects inventory and sales
 * - Dynamic permissions override default roles
 * 
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch-level scoping (each branch can have different products)
 * - Price variations by branch allowed
 * - Inventory tracked per branch per variant
 * 
 * Dynamic Permissions:
 * - Uses ChecksDynamicPermissions trait
 * - Allows business-specific permission overrides
 * - Can grant extra permissions to specific roles
 * - Can deny default permissions
 * 
 * Product Attributes:
 * - Name, size, unit
 * - Base price (can vary by branch)
 * - Tax category (taxable/non-taxable)
 * - Active status
 * - Inventory tracking enabled/disabled
 * - Reorder point and max stock
 * 
 * Business Logic:
 * - Cannot delete product with existing inventory
 * - Cannot delete product with pending orders
 * - Price changes affect future sales only
 * - Historical prices preserved for reporting
 * - Product deactivation hides from sales but preserves data
 * 
 * @package App\Policies
 * @see App\Models\ProductVariant
 * @see App\Models\Product
 * @see App\Http\Controllers\Api\ProductController
 * @see App\Policies\Traits\ChecksDynamicPermissions
 */
class ProductVariantPolicy
{
    use ChecksDynamicPermissions;

    /**
     * Determine if the user can view the product variants list
     * 
     * Product visibility is PERMISSIVE - all authenticated staff need access for:
     * - Counter sales (selecting products)
     * - Delivery operations (fulfillment)
     * - Inventory management
     * - Financial reporting
     * 
     * Default Authorized Roles:
     * - Portal Owner: All products system-wide
     * - Business Owner: Products in their business
     * - Manager: Products in their branch
     * - Accountant: View for pricing and costing
     * - Delivery Staff: View for delivery fulfillment
     * - Counter Staff: View for counter sales
     * 
     * Dynamic Permissions:
     * - Can be overridden via ChecksDynamicPermissions trait
     * - Allows business-specific customization
     * - Supports permission grants/denials
     * 
     * Use Cases:
     * - Product selection during sales
     * - Delivery item selection
     * - Inventory viewing
     * - Price checking
     * - Product catalog browsing
     * 
     * @param User $user The authenticated user
     * @return bool True if user can view products list
     */
    public function viewAny(User $user): bool
    {
        return $this->checkPermission(
            $user,
            'product',
            'viewAny',
            ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff', 'counter_staff']
        );
    }

    /**
     * Determine if the user can view specific product variant details
     * 
     * Authorization with Branch-Scoping:
     * - Portal Owner: Can view any product
     * - Business Owner: Products in their business
     * - Branch Staff: Products where product.branch_id === user.branch_id
     * 
     * Default Authorized Roles:
     * - Portal Owner, Business Owner, Manager, Accountant, Delivery Staff, Counter Staff
     * 
     * Product Details Include:
     * - Name, size, unit
     * - Current price
     * - Tax information
     * - Inventory levels
     * - Active status
     * - Product attributes
     * - Related product family
     * 
     * Branch-Level Scoping:
     * - Third parameter (true) enables branch check
     * - Staff can only view products in their branch
     * - Prevents cross-branch product visibility
     * 
     * Dynamic Permissions:
     * - Customizable per business via dynamic permissions
     * - Can restrict/grant access beyond defaults
     * 
     * Use Cases:
     * - Viewing product details before sale
     * - Checking current price
     * - Verifying inventory availability
     * - Reviewing product specifications
     * 
     * @param User $user The authenticated user
     * @param ProductVariant $product The product variant being viewed
     * @return bool True if user can view this product
     */
    public function view(User $user, ProductVariant $product): bool
    {
        return $this->checkModelPermission(
            $user,
            $product,
            'product',
            'view',
            ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff', 'counter_staff'],
            true // Check branch-level scoping
        );
    }

    /**
     * Determine if the user can create new product variants
     * 
     * Product creation is RESTRICTED to management roles as it affects:
     * - Inventory management
     * - Pricing strategy
     * - Sales operations
     * - Tax calculations
     * 
     * Default Authorized Roles:
     * - Portal Owner: Can create products for any branch
     * - Business Owner: Can create products in their business
     * - Manager: Can create products in their branch
     * 
     * Denied Roles:
     * - Accountant: Cannot create (operational decision)
     * - Counter Staff: Cannot create
     * - Delivery Staff: Cannot create
     * 
     * Creation Requirements:
     * - Product name (descriptive)
     * - Size and unit (e.g., 1L, 500ml)
     * - Base price
     * - Tax category
     * - Branch assignment
     * - Business_id (auto-assigned)
     * 
     * Post-Creation:
     * - Inventory record created (if tracking enabled)
     * - Product available for sales immediately
     * - Price history initialized
     * - Active status set to true
     * 
     * Dynamic Permissions:
     * - Can be customized per business
     * - Allows granting create access to additional roles
     * 
     * Use Cases:
     * - Launching new product variant
     * - Adding different size options
     * - Introducing new product line
     * - Branch-specific product offerings
     * 
     * @param User $user The authenticated user
     * @return bool True if user can create products
     */
    public function create(User $user): bool
    {
        return $this->checkPermission(
            $user,
            'product',
            'create',
            ['portal_owner', 'business_owner', 'manager']
        );
    }

    /**
     * Determine if the user can update product variant details
     * 
     * Updates affect product information but NOT pricing (see setPrice).
     * 
     * Authorization with Branch-Scoping:
     * - Portal Owner: Can update any product
     * - Business Owner: Can update products in their business
     * - Manager: Can update products in their branch (branch_id match)
     * 
     * Default Authorized Roles:
     * - Portal Owner, Business Owner, Manager
     * 
     * Updateable Fields:
     * - Product name
     * - Size and unit
     * - Description
     * - Tax category
     * - Product attributes
     * - Active status (prefer toggleActive method)
     * 
     * Non-Updateable Fields:
     * - Price (use setPrice method)
     * - business_id (immutable)
     * - branch_id (immutable)
     * - SKU (if set, immutable)
     * 
     * Branch-Level Scoping:
     * - Managers restricted to their branch
     * - Prevents cross-branch product modifications
     * 
     * Impact of Updates:
     * - Name changes reflect in all sales going forward
     * - Tax changes affect new transactions only
     * - Historical data preserved
     * 
     * Dynamic Permissions:
     * - Can customize access per business
     * 
     * Use Cases:
     * - Correcting product information
     * - Updating product descriptions
     * - Changing tax category
     * - Modifying product attributes
     * 
     * @param User $user The authenticated user
     * @param ProductVariant $product The product being updated
     * @return bool True if user can update this product
     */
    public function update(User $user, ProductVariant $product): bool
    {
        return $this->checkModelPermission(
            $user,
            $product,
            'product',
            'update',
            ['portal_owner', 'business_owner', 'manager'],
            true // Check branch-level scoping
        );
    }

    /**
     * Determine if the user can delete product variant
     * 
     * Product deletion is HIGHLY RESTRICTED due to:
     * - Inventory dependencies
     * - Sales history preservation
     * - Financial reporting integrity
     * - Transaction references
     * 
     * Authorization with Branch-Scoping:
     * - Portal Owner: Can delete any product
     * - Business Owner: Can delete products in their business
     * - Manager: Can delete products in their branch
     * 
     * Default Authorized Roles:
     * - Portal Owner, Business Owner, Manager
     * 
     * Pre-Deletion Validations (enforced in controller):
     * - No inventory on hand (quantity must be zero)
     * - No pending orders
     * - No active subscriptions
     * - No recent sales (e.g., last 30 days)
     * - Manager confirmation required
     * 
     * Deletion Type:
     * - SOFT DELETE (deleted_at timestamp)
     * - Product hidden from selection lists
     * - Historical data preserved
     * - Can be restored if needed
     * - Transaction history intact
     * 
     * Branch-Level Scoping:
     * - Managers can only delete in their branch
     * - Prevents accidental cross-branch deletions
     * 
     * Alternative to Deletion:
     * - Use toggleActive() to deactivate instead
     * - Preserves product but removes from active lists
     * - Recommended for products with history
     * 
     * Impact of Deletion:
     * - Product hidden from sales screens
     * - Cannot create new sales/orders
     * - Inventory record archived
     * - Historical reports still show product
     * 
     * Dynamic Permissions:
     * - Can customize deletion rules per business
     * 
     * Use Cases:
     * - Removing duplicate product entry
     * - Deleting test/demo products
     * - Cleaning up erroneous entries
     * - Removing never-used products
     * 
     * @param User $user The authenticated user
     * @param ProductVariant $product The product being deleted
     * @return bool True if user can delete this product
     */
    public function delete(User $user, ProductVariant $product): bool
    {
        return $this->checkModelPermission(
            $user,
            $product,
            'product',
            'delete',
            ['portal_owner', 'business_owner', 'manager'],
            true // Check branch-level scoping
        );
    }

    /**
     * Determine if the user can set/change price for product variant
     * 
     * Price changes are CRITICAL operations affecting:
     * - Revenue and profitability
     * - Customer billing
     * - Financial reporting
     * - Competitive positioning
     * 
     * Authorization with Branch-Scoping:
     * - Portal Owner: Can set prices for any product
     * - Business Owner: Can set prices in their business
     * - Manager: Can set prices in their branch
     * 
     * Default Authorized Roles:
     * - Portal Owner, Business Owner, Manager
     * 
     * Denied Roles:
     * - Accountant: Cannot set prices (operational decision)
     * - Counter Staff: Cannot set prices
     * - Delivery Staff: Cannot set prices
     * 
     * Price Change Rules:
     * - New price applies to future sales only
     * - Historical prices preserved in price_history
     * - Effective date can be specified
     * - Price changes logged for audit
     * 
     * Branch-Level Pricing:
     * - Each branch can have different prices
     * - Branch-scoping prevents unauthorized price changes
     * - Managers control their branch pricing
     * 
     * Business Logic:
     * - Price cannot be negative
     * - Zero price allowed for free items
     * - Price changes affect subscriptions
     * - Customer notifications may be sent
     * 
     * Audit Trail:
     * - All price changes logged
     * - Previous price preserved
     * - User who changed price recorded
     * - Timestamp of change
     * - Reason for change (optional)
     * 
     * Dynamic Permissions:
     * - Can customize pricing control per business
     * 
     * Use Cases:
     * - Regular price updates
     * - Promotional pricing
     * - Cost-based price adjustments
     * - Competitive price matching
     * - Seasonal price changes
     * 
     * @param User $user The authenticated user
     * @param ProductVariant $product The product whose price is being set
     * @return bool True if user can set price for this product
     */
    public function setPrice(User $user, ProductVariant $product): bool
    {
        return $this->checkModelPermission(
            $user,
            $product,
            'product',
            'setPrice',
            ['portal_owner', 'business_owner', 'manager'],
            true // Check branch-level scoping
        );
    }

    /**
     * Determine if the user can view price history
     * 
     * Price history provides audit trail of all price changes:
     * - Previous prices
     * - Effective dates
     * - User who changed price
     * - Reason for change
     * 
     * Default Authorized Roles:
     * - Portal Owner: All price history system-wide
     * - Business Owner: Price history in their business
     * - Manager: Price history in their branch
     * - Accountant: View for cost analysis and reporting
     * 
     * Denied Roles:
     * - Counter Staff: No price history access
     * - Delivery Staff: No price history access
     * 
     * Price History Information:
     * - Historical prices with dates
     * - Price change percentage
     * - User who made change
     * - Timestamp of change
     * - Reason/notes
     * 
     * Use Cases:
     * - Analyzing pricing trends
     * - Cost analysis
     * - Customer dispute resolution
     * - Financial reporting
     * - Compliance audits
     * 
     * Dynamic Permissions:
     * - Can customize access per business
     * 
     * @param User $user The authenticated user
     * @return bool True if user can view price history
     */
    public function viewPriceHistory(User $user): bool
    {
        return $this->checkPermission(
            $user,
            'product',
            'viewPriceHistory',
            ['portal_owner', 'business_owner', 'manager', 'accountant']
        );
    }

    /**
     * Determine if the user can view complete product history
     * 
     * Complete product history includes SENSITIVE information:
     * - All product modifications
     * - Pricing history
     * - Inventory changes
     * - Sales analytics
     * - Profitability data
     * 
     * Default Authorized Roles:
     * - Portal Owner: Complete history system-wide
     * - Business Owner: Complete history in their business
     * 
     * Denied Roles:
     * - Manager: Use viewPriceHistory instead (limited access)
     * - Accountant: Use viewPriceHistory instead
     * - All other roles: No access to complete history
     * 
     * History Information:
     * - Product creation and modifications
     * - All price changes with reasons
     * - Inventory movements
     * - Sales volume and trends
     * - Profitability metrics
     * - User activity logs
     * 
     * Use Cases:
     * - Strategic business analysis
     * - Product performance review
     * - Long-term trend analysis
     * - Business intelligence
     * - Executive reporting
     * 
     * Dynamic Permissions:
     * - Can grant access to additional roles if needed
     * 
     * @param User $user The authenticated user
     * @return bool True if user can view complete product history
     */
    public function viewHistory(User $user): bool
    {
        return $this->checkPermission(
            $user,
            'product',
            'viewHistory',
            ['portal_owner', 'business_owner']
        );
    }

    /**
     * Determine if the user can activate/deactivate product
     * 
     * Product activation toggle is RECOMMENDED over deletion as it:
     * - Preserves all product data
     * - Maintains transaction history
     * - Can be easily reversed
     * - Hides from active selection lists
     * 
     * Authorization with Branch-Scoping:
     * - Portal Owner: Can toggle any product
     * - Business Owner: Can toggle products in their business
     * - Manager: Can toggle products in their branch
     * 
     * Default Authorized Roles:
     * - Portal Owner, Business Owner, Manager
     * 
     * Deactivation Effects:
     * - Product hidden from sales screens
     * - Cannot be added to new orders
     * - Cannot be added to new subscriptions
     * - Existing subscriptions continue
     * - Inventory preserved
     * - Historical data intact
     * 
     * Activation Effects:
     * - Product visible in sales screens
     * - Available for new orders
     * - Can be added to subscriptions
     * - Inventory becomes active
     * 
     * Branch-Level Scoping:
     * - Managers control only their branch products
     * - Prevents accidental cross-branch status changes
     * 
     * Use Cases:
     * - Temporarily discontinuing product
     * - Seasonal product management
     * - Phasing out old products
     * - Reintroducing products
     * - Managing product availability
     * 
     * Dynamic Permissions:
     * - Can customize toggle control per business
     * 
     * @param User $user The authenticated user
     * @param ProductVariant $product The product being toggled
     * @return bool True if user can toggle product active status
     */
    public function toggleActive(User $user, ProductVariant $product): bool
    {
        return $this->checkModelPermission(
            $user,
            $product,
            'product',
            'toggleActive',
            ['portal_owner', 'business_owner', 'manager'],
            true // Check branch-level scoping
        );
    }
}
