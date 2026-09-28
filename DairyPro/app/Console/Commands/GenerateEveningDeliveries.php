<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Delivery\DeliveryGeneratorService;
use App\Models\Branch;
use App\Helpers\DateHelper;
use Illuminate\Support\Facades\Log;

class GenerateEveningDeliveries extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deliveries:generate-evening {date? : The date to generate for (defaults to today)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate evening slot deliveries for today at 12:01 PM IST';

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

        $this->info("Generating EVENING deliveries for {$date->toDateString()}...");

        try {
            // Generate evening slot deliveries for each active branch
            $totalCount = 0;
            $branches = Branch::where('is_active', true)->get();
            
            foreach ($branches as $branch) {
                $deliveries = $this->generator->generateForDate($date, 'evening', $branch->id);
                $count = $deliveries->count();
                $totalCount += $count;
                
                $this->info("✓ Created {$count} evening deliveries for branch: {$branch->name}");
            }
            
            $this->info("✓ Total: {$totalCount} evening deliveries across all branches");

            // Log the generation
            Log::info('Evening deliveries generated', [
                'date' => $date->toDateString(),
                'slot' => 'evening',
                'total_count' => $totalCount,
                'branches_processed' => $branches->count(),
                'generated_at' => now()->toDateTimeString()
            ]);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error("✗ Failed to generate evening deliveries: {$e->getMessage()}");
            
            Log::error('Evening delivery generation failed', [
                'date' => $date->toDateString(),
                'slot' => 'evening',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return Command::FAILURE;
        }
    }
}
