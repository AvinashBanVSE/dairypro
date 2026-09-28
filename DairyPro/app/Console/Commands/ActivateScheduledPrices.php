<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\ProductPrice;
use App\Helpers\DateHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ActivateScheduledPrices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'prices:activate-scheduled';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Activate scheduled prices that are effective today and close previous active prices';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $today = DateHelper::today();
        $this->info("Activating scheduled prices for: {$today->toDateString()}");

        DB::beginTransaction();
        try {
            // Find all scheduled prices that should become active today
            $scheduledPrices = ProductPrice::query()
                ->where('status', 'Scheduled')
                ->where('effective_from', '<=', $today->toDateString())
                ->get();

            if ($scheduledPrices->isEmpty()) {
                $this->info('No scheduled prices to activate today.');
                DB::commit();
                return 0;
            }

            $activatedCount = 0;
            $closedCount = 0;
            $skippedCount = 0;

            // Group scheduled prices by product_variant_id and price_type to detect conflicts
            $pricesByProductAndType = $scheduledPrices->groupBy(function ($price) {
                return $price->product_variant_id . '|' . $price->price_type;
            });

            // Check for duplicate scheduled prices for same product/type/date
            foreach ($pricesByProductAndType as $key => $prices) {
                if ($prices->count() > 1) {
                    $this->error("  ⚠ Warning: Multiple scheduled prices found for the same product and type:");
                    foreach ($prices as $price) {
                        $this->line("    - Price ID: {$price->id}, Amount: ₹{$price->price}, Effective: {$price->effective_from}");
                    }
                    $this->error("  Skipping activation for this product to prevent conflicts. Please resolve manually.");
                    $skippedCount += $prices->count();
                    continue;
                }
            }

            // Filter out skipped prices
            $pricesToActivate = $scheduledPrices->filter(function ($price) use ($pricesByProductAndType) {
                $key = $price->product_variant_id . '|' . $price->price_type;
                return $pricesByProductAndType[$key]->count() === 1;
            });

            foreach ($pricesToActivate as $scheduledPrice) {
                // Find the current active price for this product and price type
                $activePrice = ProductPrice::query()
                    ->where('product_variant_id', $scheduledPrice->product_variant_id)
                    ->where('price_type', $scheduledPrice->price_type)
                    ->where('status', 'Active')
                    ->where('id', '!=', $scheduledPrice->id) // Exclude the scheduled price itself
                    ->first();

                if ($activePrice) {
                    // Close the previous active price
                    // Set effective_to to the day before the scheduled price becomes effective
                    $effectiveTo = Carbon::parse($scheduledPrice->effective_from)->subDay();
                    
                    $activePrice->update([
                        'effective_to' => $effectiveTo->toDateString(),
                        'status' => 'Closed',
                        'auto_closed' => true,
                    ]);

                    $closedCount++;
                    
                    $this->line("  Closed previous price: Product {$activePrice->product_variant_id}, {$activePrice->price_type}, ₹{$activePrice->price}");
                }

                // Activate the scheduled price
                $scheduledPrice->update([
                    'status' => 'Active',
                ]);

                $activatedCount++;
                
                $this->line("  Activated price: Product {$scheduledPrice->product_variant_id}, {$scheduledPrice->price_type}, ₹{$scheduledPrice->price}");
            }

            DB::commit();

            $this->info("\n✓ Successfully activated {$activatedCount} scheduled price(s)");
            $this->info("✓ Closed {$closedCount} previous active price(s)");
            
            if ($skippedCount > 0) {
                $this->warn("⚠ Skipped {$skippedCount} price(s) due to conflicts");
            }

            // Log the operation
            Log::info('Scheduled prices activated', [
                'date' => $today->toDateString(),
                'activated' => $activatedCount,
                'closed' => $closedCount,
                'skipped' => $skippedCount,
            ]);

            return 0;

        } catch (\Exception $e) {
            DB::rollBack();
            
            $this->error("✗ Failed to activate scheduled prices: {$e->getMessage()}");
            
            Log::error('Failed to activate scheduled prices', [
                'date' => $today->toDateString(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return 1;
        }
    }
}
