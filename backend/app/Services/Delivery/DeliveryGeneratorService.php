<?php

declare(strict_types=1);

namespace App\Services\Delivery;

use App\Models\Delivery;
use App\Models\Subscription;
use App\Services\Billing\PriceCalculatorService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * DeliveryGeneratorService - Automated daily delivery generation from subscriptions
 *
 * Core service generating daily deliveries based on subscription schedules.
 * Handles complex scheduling patterns with pause management and price locking.
 *
 * Generation Algorithm:
 * 1. Query active subscriptions for target date
 * 2. Filter by branch/business (multi-tenancy)
 * 3. Check pause status for each subscription
 * 4. Validate delivery schedule rules (daily, alternate, interval, weekly patterns)
 * 5. Exclude blacklisted dates
 * 6. Prevent duplicates (check existing deliveries)
 * 7. Lock current price for delivery
 * 8. Create delivery with group ID for multi-item orders
 *
 * Schedule Types:
 * - daily: Every day delivery
 * - alternate: Every other day (day-based pattern)
 * - interval: Every N days (3-7 days, date-based)
 * - weekly_once/twice/thrice: Specific weekdays
 * - custom: User-selected weekdays
 *
 * Multi-Tenancy:
 * - CRITICAL: Always filter by branchId/businessId
 * - Prevents cross-business/branch delivery generation
 * - Group IDs scoped per branch
 *
 * Price Locking:
 * - Delivery locks price at generation time
 * - Uses subscription.price_type (retail/wholesale)
 * - Immune to future price changes
 *
 * Delivery Grouping:
 * - Multiple products for same customer/date/slot share delivery_group_id
 * - Ensures single delivery trip per customer
 * - Used by AutoAssignmentService for staff assignment
 *
 * @see App\Models\Subscription
 * @see App\Models\Delivery
 * @see App\Services\Billing\PriceCalculatorService
 */
class DeliveryGeneratorService
{
    public function __construct(
        private PriceCalculatorService $priceCalculator
    ) {}

    /**
     * Generate deliveries for a specific date and branch
     *
     * @param  Carbon  $date  The date to generate deliveries for
     * @param  string|null  $slot  Optional slot filter ('morning' or 'evening'). If null, generates for both slots.
     * @param  string|null  $branchId  Optional branch filter. If null, generates for all branches (use with caution).
     * @param  string|null  $businessId  Optional business filter. If null, generates for all businesses (use with caution).
     */
    public function generateForDate(Carbon $date, ?string $slot = null, ?string $branchId = null, ?string $businessId = null): Collection
    {
        $dayOfWeek = strtolower($date->format('D')); // 'mon', 'tue', etc.
        $dateString = $date->toDateString();

        // Get all active subscriptions (including paused for duplicate checking)
        $subscriptionsQuery = Subscription::query()
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $dateString)
            ->where(function ($query) use ($dateString) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $dateString);
            })
            ->with(['customer', 'productVariant']);

        // Apply branch filter if specified (CRITICAL for multitenancy)
        if ($branchId) {
            $subscriptionsQuery->where('branch_id', $branchId);
        }

        // Apply business filter if specified (CRITICAL for multitenancy)
        if ($businessId) {
            $subscriptionsQuery->where('business_id', $businessId);
        }

        $subscriptions = $subscriptionsQuery->get();

        // Filter by slot if specified
        if ($slot !== null) {
            $subscriptions = $subscriptions->where('delivery_slot', $slot);
        }

        $deliveries = collect();

        foreach ($subscriptions as $subscription) {
            // Check if subscription is not paused for this date
            if ($subscription->is_paused) {
                $pauseStart = $subscription->pause_start_date;
                $pauseEnd = $subscription->pause_end_date;

                // Normalize to date strings so Carbon 'date' casts don't cause
                // the pause start day itself to compare as "before" the pause.
                $pauseStartStr = $pauseStart ? $pauseStart->toDateString() : null;
                $pauseEndStr = $pauseEnd ? $pauseEnd->toDateString() : null;

                // If paused indefinitely (no end date) or date falls within pause period
                if (! $pauseEnd || ($dateString >= $pauseStartStr && $dateString <= $pauseEndStr)) {
                    continue;
                }
            }

            // Check delivery schedule based on type
            if (! $this->shouldGenerateDeliveryForDate($subscription, $date)) {
                continue;
            }

            // Check if date is in excluded_dates
            $excludedDates = $subscription->excluded_dates ?? [];
            // Ensure excluded_dates is an array (handle JSON string case)
            if (is_string($excludedDates)) {
                $excludedDates = json_decode($excludedDates, true) ?? [];
            }
            if (in_array($dateString, $excludedDates)) {
                continue;
            }

            // Check if delivery already exists (prevent duplicates) - FIXED: use whereDate
            $exists = Delivery::query()
                ->where('subscription_id', $subscription->id)
                ->where('branch_id', $subscription->branch_id)
                ->whereDate('delivery_date', $dateString)
                ->where('delivery_slot', $subscription->delivery_slot)
                ->exists();

            if ($exists) {
                continue;
            }

            // Get applicable price for this date using subscription's price_type
            // Skip subscription if no price found (don't fail the entire generation)
            try {
                $unitPrice = $this->priceCalculator->getPriceForDate(
                    $subscription->product_variant_id,
                    $subscription->price_type,
                    $date
                );
            } catch (\Exception $e) {
                // Log the error and skip this subscription
                \Illuminate\Support\Facades\Log::warning("Skipping delivery generation for subscription {$subscription->id}: {$e->getMessage()}");

                continue;
            }

            // Build or reuse a delivery_group_id for this customer/date/slot
            $groupId = Delivery::query()
                ->where('customer_id', $subscription->customer_id)
                ->where('branch_id', $subscription->branch_id)
                ->where('delivery_date', $dateString)
                ->where('delivery_slot', $subscription->delivery_slot)
                ->value('delivery_group_id');

            if (! $groupId) {
                $groupId = (string) \Illuminate\Support\Str::uuid();
            }

            // Create delivery (package-based)
            $delivery = Delivery::create([
                'business_id' => $subscription->business_id,
                'branch_id' => $subscription->branch_id,
                'delivery_group_id' => $groupId,
                'subscription_id' => $subscription->id,
                'customer_id' => $subscription->customer_id,
                'product_variant_id' => $subscription->product_variant_id,
                'package_quantity' => $subscription->package_quantity,  // INTEGER package count
                'unit_price' => $unitPrice, // LOCKED price per package
                'total_amount' => $unitPrice * $subscription->package_quantity,
                'delivery_date' => $dateString,
                'delivery_slot' => $subscription->delivery_slot,
                'status' => 'pending',
            ]);

            $deliveries->push($delivery);
        }

        return $deliveries;
    }

    /**
     * Generate deliveries for multiple dates
     */
    public function generateForDateRange(Carbon $startDate, Carbon $endDate): Collection
    {
        $allDeliveries = collect();
        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $deliveries = $this->generateForDate($currentDate);
            $allDeliveries = $allDeliveries->merge($deliveries);
            $currentDate->addDay();
        }

        return $allDeliveries;
    }

    /**
     * Get delivery statistics for a date
     */
    public function getDeliveryStats(Carbon $date): array
    {
        $dateString = $date->toDateString();

        $stats = Delivery::query()
            ->where('delivery_date', $dateString)
            ->selectRaw('
                delivery_slot,
                status,
                COUNT(*) as count,
                SUM(total_amount) as total_amount
            ')
            ->groupBy(['delivery_slot', 'status'])
            ->get();

        $summary = [
            'total_deliveries' => 0,
            'total_amount' => 0,
            'morning' => ['count' => 0, 'amount' => 0],
            'evening' => ['count' => 0, 'amount' => 0],
            'by_status' => [
                'pending' => 0,
                'assigned' => 0,
                'delivered' => 0,
                'failed' => 0,
                'cancelled' => 0,
            ],
        ];

        foreach ($stats as $stat) {
            $summary['total_deliveries'] += $stat->count;
            $summary['total_amount'] += $stat->total_amount;
            $summary[$stat->delivery_slot]['count'] += $stat->count;
            $summary[$stat->delivery_slot]['amount'] += $stat->total_amount;
            $summary['by_status'][$stat->status] += $stat->count;
        }

        return $summary;
    }

    /**
     * Determine if a delivery should be generated for a specific date based on subscription schedule
     */
    private function shouldGenerateDeliveryForDate(Subscription $subscription, Carbon $date): bool
    {
        $dayOfWeekFull = strtolower($date->format('l')); // 'monday', 'tuesday', etc.
        $startDate = Carbon::parse($subscription->start_date);
        $deliveryDays = $subscription->delivery_days ?? [];

        // For day-based schedules, check if current day is enabled
        // For date-based schedules (daily, alternate, interval), skip this check
        $isDateBased = in_array($subscription->delivery_schedule_type, ['daily', 'alternate', 'interval']);
        if (! $isDateBased) {
            if (is_string($deliveryDays)) {
                $deliveryDays = json_decode($deliveryDays, true) ?? [];
            }

            // Normalize short keys (mon,tue,...) to full keys (monday,tuesday,...)
            if (is_array($deliveryDays) && ! empty($deliveryDays) && is_string(array_keys($deliveryDays)[0])) {
                $normalized = [];
                $map = [
                    'mon' => 'monday', 'tue' => 'tuesday', 'wed' => 'wednesday',
                    'thu' => 'thursday', 'fri' => 'friday', 'sat' => 'saturday', 'sun' => 'sunday',
                ];
                foreach ($deliveryDays as $k => $v) {
                    $key = strtolower($k);
                    $key = $map[$key] ?? $key; // pass-through full names
                    $normalized[$key] = (bool) $v;
                }
                $deliveryDays = $normalized;
            }

            // Check if current day is enabled
            if (is_array($deliveryDays) && ! empty($deliveryDays) && is_string(array_keys($deliveryDays)[0])) {
                if (! isset($deliveryDays[$dayOfWeekFull]) || ! $deliveryDays[$dayOfWeekFull]) {
                    return false;
                }
            } else {
                // Array of days ["monday", "wednesday"] possibly with short names
                $normalizedArray = array_map(function ($d) {
                    $d = strtolower($d);
                    $map = [
                        'mon' => 'monday', 'tue' => 'tuesday', 'wed' => 'wednesday',
                        'thu' => 'thursday', 'fri' => 'friday', 'sat' => 'saturday', 'sun' => 'sunday',
                    ];

                    return $map[$d] ?? $d;
                }, (array) $deliveryDays);
                if (! in_array($dayOfWeekFull, $normalizedArray)) {
                    return false;
                }
            }
        }

        switch ($subscription->delivery_schedule_type) {
            case 'daily':
                return true;
            case 'alternate':
                $daysDiff = $startDate->diffInDays($date);

                return $daysDiff % 2 === 0;
            case 'interval':
                $intervalDays = $subscription->interval_days ?? 3;
                $daysDiff = $startDate->diffInDays($date);

                return $daysDiff % $intervalDays === 0;
            case 'weekly_once':
                return $this->isValidWeeklyMultipleDelivery($subscription, $date, 1);
            case 'weekly_twice':
                return $this->isValidWeeklyMultipleDelivery($subscription, $date, 2);
            case 'weekly_thrice':
                return $this->isValidWeeklyMultipleDelivery($subscription, $date, 3);
            case 'custom':
                return true;
            default:
                return true;
        }
    }

    /**
     * Helper method for weekly multiple deliveries (once, twice, thrice, etc.)
     */
    private function isValidWeeklyMultipleDelivery(Subscription $subscription, Carbon $date, int $deliveriesPerWeek): bool
    {
        $deliveryDays = $subscription->delivery_days ?? [];

        // Handle both JSON array format ["monday", "wednesday"] and associative array format {"monday": true, "wednesday": true}
        if (is_string($deliveryDays)) {
            $deliveryDays = json_decode($deliveryDays, true) ?? [];
        }

        // If it's a JSON array format, convert to associative array
        if (is_array($deliveryDays) && ! empty($deliveryDays) && is_string(array_keys($deliveryDays)[0])) {
            // It's already an associative array like {"monday": true, "wednesday": true}
            // Normalize keys
            $map = [
                'mon' => 'monday', 'tue' => 'tuesday', 'wed' => 'wednesday',
                'thu' => 'thursday', 'fri' => 'friday', 'sat' => 'saturday', 'sun' => 'sunday',
            ];
            $normalized = [];
            foreach ($deliveryDays as $k => $v) {
                $key = strtolower($k);
                $key = $map[$key] ?? $key;
                if ($v) {
                    $normalized[$key] = true;
                }
            }
            $enabledDays = array_keys($normalized);
        } else {
            // It's a JSON array format like ["monday", "wednesday"]
            $enabledDays = array_map(function ($d) {
                $d = strtolower($d);
                $map = [
                    'mon' => 'monday', 'tue' => 'tuesday', 'wed' => 'wednesday',
                    'thu' => 'thursday', 'fri' => 'friday', 'sat' => 'saturday', 'sun' => 'sunday',
                ];

                return $map[$d] ?? $d;
            }, $deliveryDays);
        }

        // For weekly schedules, we need exactly the specified number of enabled days
        if (count($enabledDays) !== $deliveriesPerWeek) {
            return false; // Must have exactly N days enabled for weekly N delivery
        }

        // Get current day in full format to match database format
        $currentDayOfWeekFull = strtolower($date->format('l')); // 'monday', 'tuesday', etc.

        // Check if current day is one of the enabled days
        return in_array($currentDayOfWeekFull, $enabledDays);
    }
}
