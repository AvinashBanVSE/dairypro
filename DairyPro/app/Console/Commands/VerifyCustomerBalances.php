<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Customer;
use Illuminate\Support\Facades\Log;

class VerifyCustomerBalances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ledger:verify-balances {--fix : Automatically fix discrepancies}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify customer balances against ledger entries and optionally fix discrepancies';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting customer balance verification...');
        
        $fix = $this->option('fix');
        $discrepancies = 0;
        $fixed = 0;
        $total = 0;

        Customer::chunk(100, function ($customers) use (&$discrepancies, &$fixed, &$total, $fix) {
            foreach ($customers as $customer) {
                $total++;
                
                // Get cached balance
                $cachedBalance = (float) $customer->current_balance;
                
                // Calculate actual balance from ledger
                $actualBalance = $customer->recalculateBalance();
                
                // Check for discrepancy (allow 0.01 difference for rounding)
                if (abs($cachedBalance - $actualBalance) > 0.01) {
                    $discrepancies++;
                    
                    $this->warn("Discrepancy found for customer: {$customer->name} ({$customer->customer_code})");
                    $this->line("  Cached: ₹" . number_format($cachedBalance, 2));
                    $this->line("  Actual: ₹" . number_format($actualBalance, 2));
                    $this->line("  Difference: ₹" . number_format($actualBalance - $cachedBalance, 2));
                    
                    // Log the discrepancy
                    Log::warning('Customer balance discrepancy', [
                        'customer_id' => $customer->id,
                        'customer_name' => $customer->name,
                        'cached_balance' => $cachedBalance,
                        'actual_balance' => $actualBalance,
                        'difference' => $actualBalance - $cachedBalance,
                    ]);
                    
                    // Fix if requested
                    if ($fix) {
                        $customer->update(['current_balance' => $actualBalance]);
                        $fixed++;
                        $this->info("  ✓ Fixed");
                    }
                }
            }
        });

        $this->newLine();
        $this->info("Verification complete:");
        $this->line("  Total customers checked: {$total}");
        $this->line("  Discrepancies found: {$discrepancies}");
        
        if ($fix) {
            $this->line("  Discrepancies fixed: {$fixed}");
        } else if ($discrepancies > 0) {
            $this->warn("  Run with --fix option to automatically correct discrepancies");
        }

        return Command::SUCCESS;
    }
}
