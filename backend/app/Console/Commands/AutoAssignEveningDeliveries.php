<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Services\Delivery\AutoAssignmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoAssignEveningDeliveries extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deliveries:auto-assign-evening {date? : The date to assign for (defaults to today)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Auto-assign evening deliveries to staff after generation';

    /**
     * Create a new command instance.
     */
    public function __construct(
        private AutoAssignmentService $assigner
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $date = $this->argument('date')
            ? DateHelper::parse($this->argument('date'))
            : DateHelper::today();

        $this->info("Auto-assigning EVENING deliveries for {$date->toDateString()}...");

        try {
            $assigned = $this->assigner->assignPendingDeliveries($date, 'evening');

            $this->info("✓ Assigned {$assigned} evening deliveries");

            Log::info('Evening deliveries auto-assigned', [
                'date' => $date->toDateString(),
                'slot' => 'evening',
                'assigned_count' => $assigned,
            ]);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error("✗ Failed to auto-assign evening deliveries: {$e->getMessage()}");

            Log::error('Evening delivery auto-assignment failed', [
                'date' => $date->toDateString(),
                'slot' => 'evening',
                'error' => $e->getMessage(),
            ]);

            return Command::FAILURE;
        }
    }
}
