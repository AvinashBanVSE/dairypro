<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Services\Delivery\DeliveryGeneratorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateMorningDeliveries extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deliveries:generate-morning {date? : The date to generate for (defaults to today)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate morning slot deliveries for today at 00:01 AM IST';

    /**
     * Create a new command instance.
     */
    public function __construct(
        private DeliveryGeneratorService $generator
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

        $this->info("Generating MORNING deliveries for {$date->toDateString()}...");

        try {
            // Generate only morning slot deliveries
            $deliveries = $this->generator->generateForDate($date, 'morning');

            $count = $deliveries->count();

            $this->info("✓ Created {$count} morning deliveries");

            // Log the generation
            Log::info('Morning deliveries generated', [
                'date' => $date->toDateString(),
                'slot' => 'morning',
                'count' => $count,
                'generated_at' => now()->toDateTimeString(),
            ]);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error("✗ Failed to generate morning deliveries: {$e->getMessage()}");

            Log::error('Morning delivery generation failed', [
                'date' => $date->toDateString(),
                'slot' => 'morning',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }
}
