<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Helpers\DateHelper;
use App\Models\Branch;
use App\Services\Inventory\StockMovementService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class ProcessStockAlerts implements ShouldQueue
{
    use Queueable;

    private Carbon $alertDate;

    /**
     * Create a new job instance.
     */
    public function __construct(?Carbon $alertDate = null)
    {
        $this->alertDate = $alertDate ?? DateHelper::tomorrow();
    }

    /**
     * Execute the job.
     */
    public function handle(StockMovementService $stockService): void
    {
        try {
            Log::info('Starting stock alerts processing', [
                'alert_date' => $this->alertDate->toDateString(),
            ]);

            $totalAlerts = 0;
            $branches = Branch::all();

            foreach ($branches as $branch) {
                $alerts = $stockService->checkNextDayAlert($branch->id);

                if (! empty($alerts)) {
                    $this->processAlertsForBranch($branch, $alerts);
                    $totalAlerts += count($alerts);
                }
            }

            Log::info('Stock alerts processed successfully', [
                'alert_date' => $this->alertDate->toDateString(),
                'total_alerts' => $totalAlerts,
                'branches_processed' => $branches->count(),
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to process stock alerts', [
                'alert_date' => $this->alertDate->toDateString(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Process alerts for a specific branch
     */
    private function processAlertsForBranch($branch, array $alerts): void
    {
        // Group alerts by severity
        $criticalAlerts = array_filter($alerts, fn ($alert) => $alert['severity'] === 'critical');
        $warningAlerts = array_filter($alerts, fn ($alert) => $alert['severity'] === 'warning');

        Log::info('Processing alerts for branch', [
            'branch_id' => $branch->id,
            'branch_name' => $branch->name,
            'critical_alerts' => count($criticalAlerts),
            'warning_alerts' => count($warningAlerts),
            'total_alerts' => count($alerts),
        ]);

        // Log critical alerts separately
        if (! empty($criticalAlerts)) {
            Log::warning('Critical stock alerts detected', [
                'branch_id' => $branch->id,
                'branch_name' => $branch->name,
                'alerts' => $criticalAlerts,
            ]);
        }

        // Here you could integrate with notification systems:
        // - Send emails to branch managers
        // - Send SMS alerts for critical items
        // - Push notifications to mobile apps
        // - Integration with Slack/Teams

        // For now, we'll just log the alerts
        foreach ($alerts as $alert) {
            Log::info('Stock alert', [
                'branch_id' => $branch->id,
                'product_variant_id' => $alert['product_variant_id'],
                'product_name' => $alert['product_name'],
                'current_stock' => $alert['current_stock'],
                'required_stock' => $alert['required_stock'],
                'shortage' => $alert['shortage'],
                'severity' => $alert['severity'],
            ]);
        }
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'stock-alerts',
            'date:'.$this->alertDate->toDateString(),
        ];
    }
}
