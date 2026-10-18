<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Services\Delivery\AutoAssignmentService;
use App\Services\Delivery\DeliveryGeneratorService;
use Illuminate\Console\Command;

class GenerateTomorrowDeliveries extends Command
{
    protected $signature = 'deliveries:generate-tomorrow';

    protected $description = 'Generate delivery list for tomorrow';

    public function __construct(
        private DeliveryGeneratorService $generator,
        private AutoAssignmentService $assigner
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $tomorrow = DateHelper::tomorrow();

        $this->info("Generating deliveries for {$tomorrow->toDateString()}...");

        $deliveries = $this->generator->generateForDate($tomorrow);

        $this->info("Created {$deliveries->count()} deliveries");
        $this->info('Morning: '.$deliveries->where('delivery_slot', 'morning')->count());
        $this->info('Evening: '.$deliveries->where('delivery_slot', 'evening')->count());

        // Auto-assign the generated deliveries
        $this->info('Auto-assigning deliveries...');
        $assigned = $this->assigner->assignPendingDeliveries($tomorrow);
        $this->info("Auto-assigned {$assigned} deliveries");

        return Command::SUCCESS;
    }
}
