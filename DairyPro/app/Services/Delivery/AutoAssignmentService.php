<?php

namespace App\Services\Delivery;

use App\Models\Delivery;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * AutoAssignmentService - Intelligent delivery staff assignment
 * 
 * Automates delivery assignment to staff with preference tracking and load balancing.
 * Ensures consistent customer-staff relationships and equitable workload distribution.
 * 
 * Assignment Algorithm:
 * 1. Check customer history - assign to same staff if possible
 * 2. If new customer, find staff with lowest delivery count for the day
 * 3. Group deliveries by delivery_group_id
 * 4. Assign all items in group to same staff member
 * 5. Update delivery status from 'pending' to 'assigned'
 * 
 * Customer Preference:
 * - Prioritizes assigning same staff member to returning customers
 * - Builds customer-staff relationship
 * - Validates staff is still active and in same branch
 * 
 * Load Balancing:
 * - Counts deliveries per staff per day
 * - Assigns to staff with fewest deliveries
 * - Ensures fair workload distribution
 * 
 * Group Consistency:
 * - All deliveries with same delivery_group_id assigned to same person
 * - Prevents multiple staff visiting same customer on same day
 * - Critical for operational efficiency
 * 
 * Multi-Tenancy:
 * - Staff must be in same business and branch as delivery
 * - Filters by branch/business context
 * - Prevents cross-branch assignments
 * 
 * Reassignment:
 * - Allowed for pending/assigned status only
 * - Reassigns entire delivery group together
 * - Validates new staff is delivery_staff role in same branch
 * 
 * @package App\Services\Delivery
 * @see App\Models\Delivery
 * @see App\Models\User
 */
class AutoAssignmentService
{
    /**
     * Suggest staff member for a delivery
     */
    public function suggestAssignment(Delivery $delivery): ?string
    {
        // Check if customer has delivery history (within same branch)
        $lastDelivery = Delivery::query()
            ->where('customer_id', $delivery->customer_id)
            ->where('branch_id', $delivery->branch_id)
            ->where('status', 'delivered')
            ->whereNotNull('assigned_to')
            ->latest('delivery_date')
            ->first();

        if ($lastDelivery && $lastDelivery->assigned_to) {
            // Assign to same staff member if they're still active and in same branch
            $staff = User::find($lastDelivery->assigned_to);
            if ($staff && $staff->is_active && $staff->hasRole('delivery_staff') && $staff->branch_id === $delivery->branch_id) {
                return $lastDelivery->assigned_to;
            }
        }

        // New customer - find staff with fewest deliveries TODAY
        $today = $delivery->delivery_date;

        $staffMember = User::query()
            ->whereHas('roles', function ($query) {
                $query->where('role', 'delivery_staff');
            })
            ->where('is_active', true)
            ->where('branch_id', $delivery->branch_id)
            ->withCount(['deliveries' => function ($query) use ($today) {
                $query->where('delivery_date', $today);
            }])
            ->orderBy('deliveries_count', 'asc')
            ->first();

        return $staffMember?->id;
    }

    /**
     * Auto-assign all pending deliveries for a date and branch
     * 
     * @param Carbon $date The date to assign deliveries for
     * @param string|null $slot Optional slot filter ('morning' or 'evening'). If null, assigns for both slots.
     * @param string|null $branchId Optional branch filter. If null, processes all branches.
     * @param string|null $businessId Optional business filter. If null, processes all businesses.
     * @return int Number of deliveries assigned
     */
    public function assignPendingDeliveries(Carbon $date, ?string $slot = null, ?string $branchId = null, ?string $businessId = null): int
    {
        $query = Delivery::query()
            ->where('delivery_date', $date->toDateString())
            ->where('status', 'pending')
            ->whereNull('assigned_to');

        // Filter by slot if specified
        if ($slot !== null) {
            $query->where('delivery_slot', $slot);
        }

        // Filter by branch if specified (CRITICAL for multitenancy)
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        // Filter by business if specified (CRITICAL for multitenancy)
        if ($businessId !== null) {
            $query->where('business_id', $businessId);
        }

        $deliveries = $query->get();

        $assigned = 0;

        // Group deliveries by delivery_group_id to ensure same person gets all deliveries in a group
        $deliveryGroups = $deliveries->groupBy('delivery_group_id');

        foreach ($deliveryGroups as $groupId => $groupDeliveries) {
            // Skip if group ID is empty/null (ungrouped deliveries)
            if (empty($groupId)) {
                // For ungrouped deliveries, assign each individually
                foreach ($groupDeliveries as $delivery) {
                    $staffToAssign = $this->suggestAssignment($delivery);
                    if ($staffToAssign) {
                        $delivery->update(['assigned_to' => $staffToAssign]);
                        $assigned++;
                    }
                }
                continue;
            }
            
            // Check if any delivery in this group is already assigned to someone
            $existingAssignment = Delivery::query()
                ->where('delivery_group_id', $groupId)
                ->whereNotNull('assigned_to')
                ->first();

            $staffToAssign = null;

            if ($existingAssignment) {
                // If any delivery in the group is already assigned, assign all to the same person
                $staffToAssign = $existingAssignment->assigned_to;
            } else {
                // No existing assignment, suggest a staff member for the first delivery
                $staffToAssign = $this->suggestAssignment($groupDeliveries->first());
            }

            if ($staffToAssign) {
                // Assign all deliveries in this group to the same person
                foreach ($groupDeliveries as $delivery) {
                    $delivery->update([
                        'assigned_to' => $staffToAssign,
                        'assigned_at' => now(),
                        'status' => 'assigned',
                    ]);
                    $assigned++;
                }
            }
        }

        return $assigned;
    }

    /**
     * Reassign delivery to different staff member
     * Also reassigns all other deliveries in the same group
     */
    public function reassignDelivery(string $deliveryId, string $newStaffId): bool
    {
        $delivery = Delivery::find($deliveryId);
        
        if (!$delivery) {
            throw new \Exception('Delivery not found');
        }

        // Can only reassign if status is pending or assigned
        if (!in_array($delivery->status, ['pending', 'assigned'])) {
            throw new \Exception('Cannot reassign delivery with status: ' . $delivery->status);
        }

        // Verify staff member exists and has delivery_staff role
        $staff = User::find($newStaffId);
        if (!$staff || !$staff->is_active || !$staff->hasRole('delivery_staff')) {
            throw new \Exception('Invalid staff member for assignment');
        }

        // Verify staff member is in the same business and branch as delivery
        if ($staff->business_id !== $delivery->business_id || $staff->branch_id !== $delivery->branch_id) {
            throw new \Exception('Staff member must be in the same business and branch as delivery');
        }

        // Reassign ALL deliveries in the same group to the same person
        $groupDeliveries = Delivery::query()
            ->where('delivery_group_id', $delivery->delivery_group_id)
            ->whereIn('status', ['pending', 'assigned'])
            ->get();

        foreach ($groupDeliveries as $groupDelivery) {
            $groupDelivery->update([
                'assigned_to' => $newStaffId,
                'assigned_at' => now(),
                'status' => 'assigned',
            ]);
        }

        return true;
    }

    /**
     * Get delivery load for all staff members on a specific date
     */
    public function getStaffDeliveryLoad(Carbon $date, ?string $branchId = null, ?string $businessId = null): array
    {
        $dateString = $date->toDateString();

        $query = User::query()
            ->whereHas('roles', function ($query) {
                $query->where('role', 'delivery_staff');
            })
            ->where('is_active', true);

        // Filter by branch if specified
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        // Filter by business if specified
        if ($businessId !== null) {
            $query->where('business_id', $businessId);
        }

        $staffLoad = $query
            ->withCount([
                'deliveries as total_deliveries' => function ($query) use ($dateString) {
                    $query->where('delivery_date', $dateString);
                },
                'deliveries as pending_deliveries' => function ($query) use ($dateString) {
                    $query->where('delivery_date', $dateString)
                          ->where('status', 'pending');
                },
                'deliveries as assigned_deliveries' => function ($query) use ($dateString) {
                    $query->where('delivery_date', $dateString)
                          ->where('status', 'assigned');
                },
                'deliveries as completed_deliveries' => function ($query) use ($dateString) {
                    $query->where('delivery_date', $dateString)
                          ->whereIn('status', ['delivered', 'failed', 'cancelled']);
                }
            ])
            ->get()
            ->map(function ($staff) {
                return [
                    'staff_id' => $staff->id,
                    'staff_name' => $staff->name,
                    'total_deliveries' => $staff->total_deliveries,
                    'pending_deliveries' => $staff->pending_deliveries,
                    'assigned_deliveries' => $staff->assigned_deliveries,
                    'completed_deliveries' => $staff->completed_deliveries,
                    'completion_rate' => $staff->total_deliveries > 0 
                        ? round(($staff->completed_deliveries / $staff->total_deliveries) * 100, 2)
                        : 0
                ];
            })
            ->toArray();

        return $staffLoad;
    }

    /**
     * Get unassigned deliveries for a date
     */
    public function getUnassignedDeliveries(Carbon $date): array
    {
        return Delivery::query()
            ->where('delivery_date', $date->toDateString())
            ->where('status', 'pending')
            ->whereNull('assigned_to')
            ->with(['customer', 'productVariant'])
            ->get()
            ->toArray();
    }
}
