<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Subscription;
use App\Helpers\DateHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class AutoRenewSubscriptions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subscriptions:auto-renew';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Auto-renew subscriptions that have expired and have auto_renew enabled';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $today = DateHelper::today();
        $this->info("Checking for subscriptions to auto-renew on: {$today->toDateString()}");

        DB::beginTransaction();
        try {
            // Find subscriptions that:
            // 1. Have auto_renew = true
            // 2. Have end_date in the past (or no end date but are inactive)
            // 3. Are currently inactive (expired)
            $expiredSubscriptions = Subscription::where('auto_renew', true)
                ->where(function ($query) use ($today) {
                    $query->where('end_date', '<', $today->toDateString())
                          ->orWhere(function ($q) {
                              $q->whereNull('end_date')
                                ->where('is_active', false);
                          });
                })
                ->where('is_active', false)
                ->where('is_paused', false)
                ->with(['customer', 'productVariant'])
                ->get();

            if ($expiredSubscriptions->isEmpty()) {
                $this->info('No subscriptions found for auto-renewal.');
                DB::commit();
                return Command::SUCCESS;
            }

            $renewedCount = 0;
            $errors = [];

            foreach ($expiredSubscriptions as $subscription) {
                try {
                    // Handle different subscription patterns
                    $newEndDate = $this->calculateRenewalEndDate($subscription, $today);

                    // Prepare update data
                    $updateData = [
                        'is_active' => true,
                        'start_date' => $today->toDateString(), // Reset start date to today
                    ];

                    // Only set end_date if we have a new end date
                    if ($newEndDate) {
                        $updateData['end_date'] = $newEndDate->toDateString();
                    }

                    // Update the subscription
                    $subscription->update($updateData);

                    // Log the auto-renewal
                    $logMessage = $newEndDate 
                        ? "Subscription auto-renewed from {$subscription->end_date} to {$newEndDate->toDateString()}"
                        : "Subscription reactivated (no end date - continues indefinitely)";
                    
                    $subscription->logActivity(
                        'auto_renewed',
                        null,
                        null,
                        null,
                        'Auto-renewal processed',
                        $logMessage
                    );

                    $renewedCount++;
                    
                    $endDateMessage = $newEndDate 
                        ? " (New end date: {$newEndDate->toDateString()})"
                        : " (No end date - continues indefinitely)";
                    
                    $this->line("✓ Auto-renewed: {$subscription->customer->name} - {$subscription->productVariant->name}{$endDateMessage}");

                    Log::info('Subscription auto-renewed', [
                        'subscription_id' => $subscription->id,
                        'customer_name' => $subscription->customer->name,
                        'old_end_date' => $subscription->end_date,
                        'new_end_date' => $newEndDate ? $newEndDate->toDateString() : null,
                        'renewal_date' => $today->toDateString()
                    ]);

                } catch (\Exception $e) {
                    $error = "Failed to auto-renew subscription {$subscription->id} for {$subscription->customer->name}: {$e->getMessage()}";
                    $errors[] = $error;
                    $this->error("✗ {$error}");
                    
                    Log::error('Auto-renewal failed', [
                        'subscription_id' => $subscription->id,
                        'customer_name' => $subscription->customer->name,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            DB::commit();

            $this->info("Auto-renewal completed: {$renewedCount} subscriptions renewed");
            
            if (!empty($errors)) {
                $this->warn("Errors encountered: " . count($errors));
                foreach ($errors as $error) {
                    $this->error("  - {$error}");
                }
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("Auto-renewal process failed: {$e->getMessage()}");
            
            Log::error('Auto-renewal process failed', [
                'error' => $e->getMessage(),
                'date' => $today->toDateString()
            ]);

            return Command::FAILURE;
        }
    }

    /**
     * Calculate the renewal end date based on subscription pattern
     */
    private function calculateRenewalEndDate(Subscription $subscription, Carbon $today): Carbon
    {
        // If subscription has no end date, it should continue indefinitely
        // But if it's inactive, we need to reactivate it without setting an end date
        if (!$subscription->end_date) {
            // For no-end-date subscriptions, we don't set a new end date
            // They continue indefinitely
            return null; // This will be handled specially in the update logic
        }

        $originalStartDate = Carbon::parse($subscription->start_date);
        $originalEndDate = Carbon::parse($subscription->end_date);

        // Check if this is a monthly subscription pattern
        if ($this->isMonthlySubscription($originalStartDate, $originalEndDate)) {
            // Monthly renewal: Start from current month's 1st to current month's end
            $currentMonthStart = $today->copy()->startOfMonth();
            $currentMonthEnd = $currentMonthStart->copy()->endOfMonth();
            return $currentMonthEnd;
        }

        // For all other patterns, use the original duration
        $originalDuration = $originalStartDate->diffInDays($originalEndDate);
        return $today->copy()->addDays($originalDuration);
    }

    /**
     * Detect if subscription follows a monthly pattern
     */
    private function isMonthlySubscription(Carbon $startDate, Carbon $endDate): bool
    {
        // Monthly pattern = End date is month-end (regardless of start date)
        $endDateMonth = $endDate->copy()->endOfMonth();
        return $endDate->isSameDay($endDateMonth);
    }
}
