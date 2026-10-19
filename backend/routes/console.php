<?php

declare(strict_types=1);

use App\Helpers\DateHelper;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// =============================================
// SCHEDULED JOBS (Per FINAL_IMPLEMENTATION_PLAN.md)
// All scheduled tasks use Asia/Kolkata (IST) timezone
// =============================================

// Job 1: Generate Morning Deliveries (00:01 / 12:01 AM IST)
Schedule::command('deliveries:generate-morning')
    ->dailyAt('00:01')
    ->timezone(DateHelper::TIMEZONE)
    ->name('generate-morning-deliveries')
    ->description('Generate morning slot deliveries for today at 00:01 AM IST')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Generate morning deliveries job failed');
    });

// Job 2: Auto-Assign Morning Deliveries (00:06 / 12:06 AM IST)
Schedule::command('deliveries:auto-assign-morning')
    ->dailyAt('00:06')
    ->timezone(DateHelper::TIMEZONE)
    ->name('auto-assign-morning-deliveries')
    ->description('Auto-assign morning deliveries to staff after generation')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Auto-assign morning deliveries job failed');
    });

// Job 3: Generate Evening Deliveries (12:01 / 12:01 PM IST)
Schedule::command('deliveries:generate-evening')
    ->dailyAt('12:01')
    ->timezone(DateHelper::TIMEZONE)
    ->name('generate-evening-deliveries')
    ->description('Generate evening slot deliveries for today at 12:01 PM IST')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Generate evening deliveries job failed');
    });

// Job 4: Auto-Assign Evening Deliveries (12:06 / 12:06 PM IST)
Schedule::command('deliveries:auto-assign-evening')
    ->dailyAt('12:06')
    ->timezone(DateHelper::TIMEZONE)
    ->name('auto-assign-evening-deliveries')
    ->description('Auto-assign evening deliveries to staff after generation')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Auto-assign evening deliveries job failed');
    });

// Job 5: Activate Scheduled Prices (00:00 / 12:00 AM IST)
Schedule::command('prices:activate-scheduled')
    ->dailyAt('00:00')
    ->timezone(DateHelper::TIMEZONE)
    ->name('activate-scheduled-prices')
    ->description('Activate scheduled prices that are effective today and close previous active prices')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Activate scheduled prices job failed');
    });

// Job 6: Check Next-Day Stock Alerts (18:00 / 6:00 PM IST)
Schedule::command('stock:check-next-day-alert')
    ->dailyAt('18:00')
    ->timezone(DateHelper::TIMEZONE)
    ->name('check-next-day-stock-alerts')
    ->description('Check if stock is sufficient for tomorrow\'s deliveries')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Stock alerts check job failed');
    });

// Job 7: Generate Monthly Invoices (1st of month at 00:01 / 12:01 AM IST)
Schedule::command('invoices:generate-monthly')
    ->monthlyOn(1, '00:01')
    ->timezone(DateHelper::TIMEZONE)
    ->name('generate-monthly-invoices')
    ->description('Generate invoices for postpaid customers for the previous month')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Monthly invoice generation job failed');
    });

// Job 8: Daily Backup (02:00 / 2:00 AM IST)
Schedule::command('backup:create')
    ->dailyAt('02:00')
    ->timezone(DateHelper::TIMEZONE)
    ->name('daily-backup')
    ->description('Create encrypted database backup')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Daily backup job failed');
    });

// Job 9: Clean Old Backups (03:00 / 3:00 AM IST)
Schedule::command('backup:clean')
    ->dailyAt('03:00')
    ->timezone(DateHelper::TIMEZONE)
    ->name('clean-old-backups')
    ->description('Delete backups older than 90 days')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Backup cleanup job failed');
    });

// Job 10: Verify Customer Balances (04:00 / 4:00 AM IST)
Schedule::command('ledger:verify-balances --fix')
    ->dailyAt('04:00')
    ->timezone(DateHelper::TIMEZONE)
    ->name('verify-customer-balances')
    ->description('Verify and fix customer balance discrepancies')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Balance verification job failed');
    });

// Job 11: Auto-Renew Subscriptions (01:00 / 1:00 AM IST)
Schedule::command('subscriptions:auto-renew')
    ->dailyAt('01:00')
    ->timezone(DateHelper::TIMEZONE)
    ->name('auto-renew-subscriptions')
    ->description('Auto-renew subscriptions that have expired and have auto_renew enabled')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(function () {
        \Log::error('Auto-renew subscriptions job failed');
    });

// Note: Job 9 (Queue Worker) runs continuously via Supervisor
// Configuration: php artisan queue:work --tries=3 --timeout=90

// =============================================
// MANUAL COMMANDS (For Testing and Manual Execution)
// =============================================

Artisan::command('dairy:generate-deliveries {date?}', function ($date = null) {
    $targetDate = $date ? DateHelper::parse($date) : DateHelper::tomorrow();

    $this->info("Generating deliveries for: {$targetDate->toDateString()} (IST)");

    // Use the delivery generator service directly
    $generator = app(\App\Services\Delivery\DeliveryGeneratorService::class);
    $assigner = app(\App\Services\Delivery\AutoAssignmentService::class);

    $deliveries = $generator->generateForDate($targetDate);

    $morning = $deliveries->where('delivery_slot', 'morning')->count();
    $evening = $deliveries->where('delivery_slot', 'evening')->count();

    $this->info("Created {$deliveries->count()} deliveries");
    $this->info("Morning: {$morning}");
    $this->info("Evening: {$evening}");

    // Auto-assign the generated deliveries
    $this->info('Auto-assigning deliveries...');
    $assigned = $assigner->assignPendingDeliveries($targetDate);
    $this->info("Auto-assigned {$assigned} deliveries");

    $this->info('Delivery generation completed!');
})->purpose('Manually generate deliveries for a specific date');

Artisan::command('dairy:generate-invoices {month?}', function ($month = null) {
    $billingMonth = $month ? DateHelper::parse($month) : DateHelper::now()->subMonth();

    $this->info("Generating invoices for: {$billingMonth->format('Y-m')} (IST)");

    // Call the command directly
    $this->call('invoices:generate-monthly');

    $this->info('Invoice generation completed!');
})->purpose('Manually generate invoices for a specific month');

Artisan::command('dairy:check-stock-alerts {date?}', function ($date = null) {
    $alertDate = $date ? DateHelper::parse($date) : DateHelper::tomorrow();

    $this->info("Processing stock alerts for: {$alertDate->toDateString()} (IST)");

    // Call the command directly
    $this->call('stock:check-next-day-alert');

    $this->info('Stock alerts processing completed!');
})->purpose('Manually process stock alerts for a specific date');

Artisan::command('dairy:activate-prices', function () {
    $this->info('Activating scheduled prices...');

    // Call the command directly
    $this->call('prices:activate-scheduled');

    $this->info('Price activation completed!');
})->purpose('Manually activate scheduled prices that are effective today');

Artisan::command('dairy:auto-renew-subscriptions', function () {
    $this->info('Processing auto-renewal for subscriptions...');

    // Call the command directly
    $this->call('subscriptions:auto-renew');

    $this->info('Auto-renewal processing completed!');
})->purpose('Manually process auto-renewal for expired subscriptions with auto_renew enabled');
