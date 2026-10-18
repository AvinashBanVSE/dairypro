<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Helpers\DateHelper;
use App\Services\Delivery\AutoAssignmentService;
use App\Services\Delivery\DeliveryGeneratorService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class GenerateDailyDeliveries implements ShouldQueue
{
    use Queueable;

    private Carbon $targetDate;

    /**
     * Create a new job instance.
     */
    public function __construct(?Carbon $targetDate = null)
    {
        $this->targetDate = $targetDate ?? DateHelper::tomorrow();
    }

    /**
     * Execute the job.
     */
    public function handle(
        DeliveryGeneratorService $deliveryGenerator,
        AutoAssignmentService $autoAssignment
    ): void {
        try {
            Log::info('Starting daily delivery generation', [
                'target_date' => $this->targetDate->toDateString(),
            ]);

            // Generate deliveries for the target date
            $deliveries = $deliveryGenerator->generateForDate($this->targetDate);

            $totalGenerated = $deliveries->count();
            $morning = $deliveries->where('delivery_slot', 'morning')->count();
            $evening = $deliveries->where('delivery_slot', 'evening')->count();

            Log::info('Deliveries generated successfully', [
                'target_date' => $this->targetDate->toDateString(),
                'total_generated' => $totalGenerated,
                'morning' => $morning,
                'evening' => $evening,
            ]);

            // Auto-assign deliveries if any were generated
            if ($totalGenerated > 0) {
                $assignedCount = $autoAssignment->assignPendingDeliveries($this->targetDate);

                Log::info('Auto-assignment completed', [
                    'target_date' => $this->targetDate->toDateString(),
                    'assigned_count' => $assignedCount,
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Failed to generate daily deliveries', [
                'target_date' => $this->targetDate->toDateString(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e; // Re-throw to mark job as failed
        }
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'delivery-generation',
            'date:'.$this->targetDate->toDateString(),
        ];
    }
}
