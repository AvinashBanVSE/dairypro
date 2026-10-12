<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Models\Branch;
use App\Services\Delivery\AutoAssignmentService;
use Illuminate\Console\Command;

class AutoAssignTomorrowDeliveries extends Command
{
    protected $signature = 'deliveries:auto-assign-tomorrow';

    protected $description = 'Auto-assign tomorrow\'s deliveries to staff';

    public function __construct(
        private AutoAssignmentService $assigner
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $tomorrow = DateHelper::tomorrow();

        $this->info("Auto-assigning deliveries for {$tomorrow->toDateString()}...");

        $totalAssigned = 0;
        $branches = Branch::where('is_active', true)->get();

        foreach ($branches as $branch) {
            $assigned = $this->assigner->assignPendingDeliveries($tomorrow, null, $branch->id);
            $totalAssigned += $assigned;
            $this->info("✓ Assigned {$assigned} deliveries for branch: {$branch->name}");
        }

        $this->info("Total: {$totalAssigned} deliveries assigned across all branches");

        return Command::SUCCESS;
    }
}
