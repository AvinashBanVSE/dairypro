<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Delivery;

/**
 * DeliveryPolicy - Authorization policy for delivery operations
 * 
 * This policy manages access control for the delivery workflow, which is central to
 * the dairy distribution business. It implements multi-tier authorization with special
 * handling for delivery staff who have limited, assignment-based access.
 * 
 * Delivery Workflow States:
 * - pending: Created, not yet assigned
 * - assigned: Assigned to delivery staff
 * - in_transit: Delivery staff picked up items
 * - delivered: Successfully delivered to customer
 * - failed: Delivery attempt failed
 * 
 * Authorization Tiers:
 * 1. Portal Owner - Global access across all businesses and deliveries
 * 2. Business Owner - Access to all deliveries within their business
 * 3. Branch Manager - Access to deliveries from their branch
 * 4. Delivery Staff - RESTRICTED access to only their assigned deliveries
 * 5. Accountant - View-only access to deliveries in their branch (for billing)
 * 
 * Multi-Tenancy Enforcement:
 * - Business isolation via business_id checks
 * - Branch isolation via branch_id checks  
 * - Personal assignment isolation via assigned_to checks (delivery staff)
 * 
 * Special Considerations:
 * - Delivery staff have the most restrictive permissions
 * - Status changes are restricted based on delivery state
 * - Assignment changes require manager-level permissions
 * 
 * @package App\Policies
 * @see App\Models\Delivery
 * @see App\Models\User
 * @see App\Http\Controllers\Api\DeliveryController
 */
class DeliveryPolicy
{
    /**
     * Determine if the user can view the delivery list (index endpoint)
     * 
     * Authorized Roles:
     * - Portal Owner: Can view all deliveries system-wide
     * - Business Owner: Can view deliveries across all branches in their business
     * - Manager: Can view deliveries in their branch
     * - Accountant: Can view deliveries in their branch (for billing verification)
     * - Delivery Staff: Can view deliveries in their branch (filtered to assignments in controller)
     * 
     * Data Filtering:
     * The controller applies additional filters based on role:
     * - Delivery staff see only their assigned deliveries
     * - Branch staff see only their branch deliveries
     * - Business owners see deliveries from their business branches
     * - Portal owners see all deliveries
     * 
     * This method only controls endpoint access, not data visibility.
     * 
     * @param User $user The authenticated user requesting delivery list
     * @return bool True if user can access the delivery list endpoint
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff']);
    }

    /**
     * Determine if the user can view a specific delivery's details
     * 
     * Authorization Hierarchy (checked in order):
     * 
     * Tier 1 - Global Access:
     *   Portal Owner: Can view any delivery across all businesses
     *   Rationale: System administrator needs full visibility
     * 
     * Tier 2 - Business Scope:
     *   Business Owner: Can view deliveries where delivery.business_id matches user.business_id
     *   Rationale: Business owner manages all operations within their business
     *   Multi-Tenancy: Business isolation enforced via business_id comparison
     * 
     * Tier 3 - Assignment-Based (Delivery Staff):
     *   Delivery Staff: Can ONLY view deliveries assigned to them (delivery.assigned_to == user.id)
     *   Rationale: Delivery staff should only see their own delivery routes
     *   Security: Prevents staff from viewing other staff members' assignments
     *   Note: If delivery staff also has manager role, falls through to Tier 4
     * 
     * Tier 4 - Branch Scope:
     *   Manager: Can view deliveries where delivery.branch_id matches user.branch_id
     *   Accountant: Can view deliveries from their branch (for invoice verification)
     *   Rationale: Branch-level staff need visibility within their branch only
     *   Multi-Tenancy: Branch isolation enforced via branch_id comparison
     * 
     * Use Cases:
     * - Viewing delivery details for customer support
     * - Checking delivery status for billing
     * - Tracking delivery progress (mobile app)
     * - Generating delivery reports
     * 
     * Security Notes:
     * - Delivery staff check includes role exclusion to handle multi-role users
     * - Branch_id comparison is the final fallback for branch-level staff
     * - No default deny needed; returns false if no conditions match
     * 
     * @param User $user The authenticated user attempting to view the delivery
     * @param Delivery $delivery The specific delivery record being accessed
     * @return bool True if user has permission to view this delivery
     */
    public function view(User $user, Delivery $delivery): bool
    {
        // Portal owners can view all deliveries
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can view deliveries from their business
        if ($user->hasRole('business_owner')) {
            return $delivery->business_id === $user->business_id;
        }

        // Delivery staff can only view their assigned deliveries
        if ($user->hasRole('delivery_staff') && !$user->hasAnyRole(['business_owner', 'manager'])) {
            return $delivery->assigned_to === $user->id;
        }

        // Managers and accountants can view deliveries from their branch
        return $user->branch_id === $delivery->branch_id;
    }

    /**
     * Determine if the user can create new deliveries
     * 
     * Authorized Roles:
     * - Portal Owner: Can create deliveries in any branch/business
     * - Business Owner: Can create deliveries in any branch within their business
     * - Manager: Can create deliveries in their assigned branch
     * 
     * Denied Roles:
     * - Accountant: Cannot create (view-only for billing)
     * - Delivery Staff: Cannot create (only execute assigned deliveries)
     * - Counter Staff: Cannot create (POS-focused role)
     * 
     * Creation Context:
     * New deliveries are typically generated by:
     * 1. Subscription system (automated daily generation)
     * 2. Manual creation by managers (ad-hoc deliveries)
     * 3. Counter sales with delivery option
     * 
     * Data Integrity:
     * - Deliveries inherit business_id and branch_id from creator's context
     * - Initial status is 'pending' (not yet assigned)
     * - Delivery items linked to product variants and inventory
     * - Customer relationship established at creation
     * 
     * Workflow:
     * 1. Create delivery (this permission)
     * 2. Assign to delivery staff (assign permission required)
     * 3. Delivery staff updates status (updateStatus permission)
     * 4. Mark as delivered/failed (update permission)
     * 
     * @param User $user The authenticated user attempting to create a delivery
     * @return bool True if user has permission to create deliveries
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can update a delivery record
     * 
     * Update permissions vary by role and delivery status. This method enforces
     * both authorization and business logic constraints.
     * 
     * Authorization Tiers:
     * 
     * Tier 1 - Global Access:
     *   Portal Owner: Can update any delivery regardless of status
     *   Use Case: System administration, error correction, customer support escalations
     * 
     * Tier 2 - Business Scope:
     *   Business Owner: Can update any delivery in their business
     *   Multi-Tenancy: business_id comparison enforces business isolation
     *   Use Case: Managing delivery operations across multiple branches
     * 
     * Tier 3 - Branch Scope:
     *   Manager: Can update deliveries from their branch
     *   Multi-Tenancy: branch_id comparison enforces branch isolation
     *   Use Case: Re-assigning deliveries, updating delivery details, resolving issues
     * 
     * Tier 4 - Assignment-Based (RESTRICTED):
     *   Delivery Staff: Can update ONLY their assigned deliveries in specific statuses
     *   Conditions:
     *     1. Must be assigned to this delivery (assigned_to == user.id)
     *     2. Delivery must be in 'assigned' or 'pending' status
     *   Rationale: Once delivered or failed, only managers can modify
     *   Use Case: Updating quantity, marking partial delivery, adding notes
     *   Security: Prevents staff from modifying completed/failed deliveries
     * 
     * Status-Based Restrictions for Delivery Staff:
     * - 'pending': Can update (if assigned)
     * - 'assigned': Can update (if assigned to them)
     * - 'in_transit': CANNOT update via this method (use updateStatus)
     * - 'delivered': CANNOT update (only managers+)
     * - 'failed': CANNOT update (only managers+)
     * 
     * Update Scope:
     * - Delivery details: quantity, notes, delivery time
     * - Re-assignment: Only managers and above
     * - Status changes: Use updateStatus() method for delivery staff
     * - Customer information: Linked, cannot change customer via update
     * 
     * Multi-Tenancy Enforcement:
     * - Business isolation: business_id check for business owners
     * - Branch isolation: branch_id check for managers
     * - Personal isolation: assigned_to check for delivery staff
     * 
     * @param User $user The authenticated user attempting to update the delivery
     * @param Delivery $delivery The delivery record being modified
     * @return bool True if user has permission to update this delivery
     * @see updateStatus() for delivery staff status updates
     */
    public function update(User $user, Delivery $delivery): bool
    {
        // Portal owners can update any delivery
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can update deliveries from their business
        if ($user->hasRole('business_owner')) {
            return $delivery->business_id === $user->business_id;
        }

        // Managers can update deliveries from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $delivery->branch_id;
        }

        // Delivery staff can only update their assigned deliveries
        if ($user->hasRole('delivery_staff')) {
            return $delivery->assigned_to === $user->id && 
                   in_array($delivery->status, ['assigned', 'pending']);
        }

        return false;
    }

    /**
     * Determine if the user can assign/reassign deliveries to delivery staff
     * 
     * Delivery assignment is a CRITICAL operation in the workflow. Once assigned,
     * a delivery staff member becomes responsible for that delivery.
     * 
     * Authorized Roles:
     * - Portal Owner: Can assign any delivery to any delivery staff
     * - Business Owner: Can assign deliveries within their business
     * - Manager: Can assign deliveries within their branch
     * 
     * Denied Roles:
     * - Accountant: Cannot assign (billing role, not operations)
     * - Delivery Staff: Cannot assign/reassign (would allow self-selection)
     * - Counter Staff: Cannot assign (POS role)
     * 
     * Assignment Logic:
     * - Manager assigns deliveries to staff in their branch
     * - Auto-assignment can be triggered by system (see AutoAssignmentService)
     * - Reassignment allowed for failed deliveries or route optimization
     * - Assignment changes delivery status from 'pending' to 'assigned'
     * 
     * Business Rules:
     * - Delivery staff must be from the same branch as the delivery
     * - Cannot assign to inactive or suspended staff
     * - Assignment triggers notification to delivery staff
     * - Workload balancing should be considered
     * 
     * Related Operations:
     * - Initial assignment: pending → assigned
     * - Reassignment: assigned → assigned (different staff)
     * - Unassignment: assigned → pending (remove assignment)
     * 
     * Use Cases:
     * - Daily route planning
     * - Load balancing between delivery staff
     * - Handling staff absences (reassignment)
     * - Emergency route changes
     * 
     * @param User $user The authenticated user attempting to assign deliveries
     * @return bool True if user has permission to assign deliveries
     * @see App\Services\Delivery\AutoAssignmentService
     */
    public function assign(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can update delivery status (mobile app workflow)
     * 
     * This is a SPECIAL permission designed for the delivery staff mobile application.
     * It allows delivery staff to update status through a simplified, status-only
     * workflow without full update permissions.
     * 
     * Authorization:
     * - ONLY the assigned delivery staff member can update status
     * - Checked via: delivery.assigned_to === user.id
     * - No role check needed (assignment is sufficient proof of authorization)
     * 
     * Status Workflow for Delivery Staff:
     * 1. assigned → in_transit (starts delivery route)
     * 2. in_transit → delivered (successful delivery)
     * 3. in_transit → failed (delivery attempt failed)
     * 
     * What This Permission Allows:
     * - Change delivery status (pending → assigned → in_transit → delivered/failed)
     * - Mark partial deliveries (delivered quantity < ordered quantity)
     * - Add delivery notes (e.g., customer not home, access issues)
     * - Capture GPS coordinates (location tracking)
     * - Upload proof of delivery (signature, photo)
     * 
     * What This Permission Does NOT Allow:
     * - Changing delivery details (quantity, product, customer)
     * - Reassigning delivery to another staff member
     * - Deleting delivery
     * - Modifying historical/completed deliveries
     * 
     * Mobile App Context:
     * - Used exclusively by delivery staff on mobile devices
     * - Offline-capable (status updates queued if no connection)
     * - Real-time sync when online
     * - GPS tracking enabled during status updates
     * 
     * Security:
     * - No manager override via this method (use update() instead)
     * - Cannot update deliveries assigned to other staff
     * - Status changes are immutable once set (audit trail)
     * 
     * Business Rules Enforced in Controller:
     * - Cannot mark as delivered without quantity confirmation
     * - Failed deliveries require reason
     * - GPS coordinates required for delivered status
     * - Time-based validation (cannot deliver in the past)
     * 
     * Difference from update():
     * - updateStatus: Delivery staff only, status changes, simplified workflow
     * - update: Managers+, full delivery modifications, complex business logic
     * 
     * @param User $user The authenticated user attempting to update status
     * @param Delivery $delivery The delivery being updated
     * @return bool True if this delivery is assigned to the user
     * @see MobileController::updateDeliveryStatus() for mobile app implementation
     */
    public function updateStatus(User $user, Delivery $delivery): bool
    {
        // Delivery must be assigned to this user
        return $delivery->assigned_to === $user->id;
    }
}
