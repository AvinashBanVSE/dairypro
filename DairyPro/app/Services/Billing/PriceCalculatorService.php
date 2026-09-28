<?php

namespace App\Services\Billing;

use App\Models\ProductVariant;
use App\Models\ProductPrice;
use App\Helpers\DateHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PriceCalculatorService
{
    /**
     * Get applicable price for a product on a specific date
     */
    public function getPriceForDate(
        string $productVariantId,
        string $priceType, // 'retail' or 'wholesale'
        Carbon $date
    ): float {
        // Find active price for the date
        $activePrice = ProductPrice::query()
            ->where('product_variant_id', $productVariantId)
            ->where('price_type', $priceType)
            ->where('status', 'Active')
            ->where('effective_from', '<=', $date->toDateString())
            ->orderBy('effective_from', 'desc')
            ->first();

        if ($activePrice) {
            return $activePrice->price;
        }

        // If no active price, look for a price that was effective on that date
        $price = ProductPrice::query()
            ->where('product_variant_id', $productVariantId)
            ->where('price_type', $priceType)
            ->where('effective_from', '<=', $date->toDateString())
            ->where(function ($query) use ($date) {
                $query->where('status', 'Active')
                    ->orWhere(function ($q) use ($date) {
                        $q->where('status', 'Closed')
                           ->where('effective_to', '>=', $date->toDateString());
                    });
            })
            ->orderBy('effective_from', 'desc')
            ->first();

        if (!$price) {
            throw new \Exception("No price found for product on {$date->toDateString()}");
        }

        return $price->price;
    }

    /**
     * Add new price with auto-closing of previous price
     */
    public function addNewPrice(
        string $productVariantId,
        string $priceType,
        float $newPrice,
        Carbon $effectiveFrom,
        string $userId,
        string $branchId,
        ?string $businessId = null
    ): ProductPrice {
        // Validate that effective_from is not in the past
        $today = DateHelper::today();
        if ($effectiveFrom->isBefore($today)) {
            throw new \Exception("Cannot update prices for past dates");
        }

        // Validate price is positive
        if ($newPrice <= 0) {
            throw new \Exception("Price must be greater than 0");
        }

        DB::beginTransaction();
        try {
            // Check if there's already a scheduled price for this exact date
            $existingScheduledPrice = ProductPrice::query()
                ->where('product_variant_id', $productVariantId)
                ->where('price_type', $priceType)
                ->where('effective_from', $effectiveFrom->toDateString())
                ->where('status', 'Scheduled')
                ->first();

            if ($existingScheduledPrice) {
                // Close the existing scheduled price and create a new one for audit trail
                $existingScheduledPrice->update([
                    'effective_to' => $effectiveFrom->toDateString(),
                    'status' => 'Closed',
                    'auto_closed' => true,
                    'closed_by' => $userId,
                ]);
            }

            // Find current active price
            $previousPrice = ProductPrice::query()
                ->where('product_variant_id', $productVariantId)
                ->where('price_type', $priceType)
                ->where('status', 'Active')
                ->first();

            if ($previousPrice) {
                // Handle different scenarios for closing previous price
                if ($effectiveFrom->isSameDay($today)) {
                    // Same day price update - CLOSE the previous price and CREATE a new one for audit trail
                    $previousPrice->update([
                        'effective_to' => $effectiveFrom->toDateString(),
                        'status' => 'Closed',
                        'auto_closed' => true,
                        'closed_by' => $userId,
                    ]);
                    
                    // Commit the closure first to ensure the unique constraint is satisfied
                    DB::commit();
                    
                    // Start a new transaction for creating the new price
                    DB::beginTransaction();
                    
                    // Create new price record for the same day to maintain audit trail
                    $newPriceRecord = ProductPrice::create([
                        'business_id' => $businessId,
                        'branch_id' => $branchId,
                        'product_variant_id' => $productVariantId,
                        'price_type' => $priceType,
                        'price' => $newPrice,
                        'effective_from' => $effectiveFrom->toDateString(),
                        'effective_to' => null,
                        'status' => 'Active',
                        'created_by' => $userId,
                    ]);
                    
                    DB::commit();
                    return $newPriceRecord;
                } else {
                    // Future date price - DO NOT close the previous price immediately
                    // The previous price should remain active until the future price takes effect
                }
            }

            // Determine status for new price
            $status = $effectiveFrom->isSameDay($today) ? 'Active' : 'Scheduled';

            // Create new price
            $newPriceRecord = ProductPrice::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'product_variant_id' => $productVariantId,
                'price_type' => $priceType,
                'price' => $newPrice,
                'effective_from' => $effectiveFrom->toDateString(),
                'effective_to' => null,
                'status' => $status,
                'created_by' => $userId,
            ]);

            DB::commit();
            return $newPriceRecord;

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get price history for a product
     */
    public function getPriceHistory(string $productVariantId, string $priceType): array
    {
        return ProductPrice::query()
            ->where('product_variant_id', $productVariantId)
            ->where('price_type', $priceType)
            ->orderBy('effective_from', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get current active price for a product
     */
    public function getCurrentPrice(string $productVariantId, string $priceType): ?ProductPrice
    {
        $today = DateHelper::today();
        
        return ProductPrice::query()
            ->where('product_variant_id', $productVariantId)
            ->where('price_type', $priceType)
            ->where('status', 'Active')
            ->where('effective_from', '<=', $today->toDateString())
            ->orderBy('effective_from', 'desc')
            ->first();
    }
}
