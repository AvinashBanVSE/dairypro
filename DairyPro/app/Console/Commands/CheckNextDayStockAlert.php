<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Events\StockShortageAlert;
use App\Models\Branch;
use App\Services\Inventory\StockMovementService;
use Illuminate\Console\Command;

class CheckNextDayStockAlert extends Command
{
    protected $signature = 'stock:check-next-day-alert';

    protected $description = 'Check if tomorrow\'s stock is sufficient';

    public function __construct(
        private StockMovementService $stockService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $branches = Branch::where('is_active', true)->get();

        foreach ($branches as $branch) {
            $alerts = $this->stockService->checkNextDayAlert($branch->id);

            if (count($alerts) > 0) {
                $this->warn("Stock alerts for {$branch->name}:");

                foreach ($alerts as $alert) {
                    $name = $alert['product_name'] ?? ($alert['name'] ?? 'Unknown Product');
                    $shortage = $alert['shortage'] ?? ($alert['short'] ?? null);
                    if ($shortage === null && isset($alert['required'], $alert['available'])) {
                        $shortage = max(0, (float) $alert['required'] - (float) $alert['available']);
                    }
                    $shortageText = $shortage !== null ? $shortage : 'N/A';
                    $this->line("- {$name}: Short by {$shortageText}");

                    // In production, send notifications; during tests event may not exist
                    if (class_exists(\App\Events\StockShortageAlert::class)) {
                        event(new StockShortageAlert($branch, $alerts));
                    }
                }
            }
        }

        return Command::SUCCESS;
    }
}
