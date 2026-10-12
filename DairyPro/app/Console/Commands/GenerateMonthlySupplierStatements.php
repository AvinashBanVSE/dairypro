<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Services\Accounting\SupplierMonthlyBillingService;
use Illuminate\Console\Command;

class GenerateMonthlySupplierStatements extends Command
{
    protected $signature = 'suppliers:generate-monthly-statements {month?} {--branch=}';

    protected $description = 'Generate monthly statements for suppliers';

    public function __construct(
        private SupplierMonthlyBillingService $billingService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $month = $this->argument('month') ?? DateHelper::now()->subMonth()->format('Y-m');
        $branchId = $this->option('branch');

        $this->info("Generating supplier statements for {$month}...");

        if ($branchId) {
            // Generate for specific branch
            $this->generateForBranch($branchId, $month);
        } else {
            // Generate for all branches
            $this->generateForAllBranches($month);
        }

        return Command::SUCCESS;
    }

    private function generateForBranch(string $branchId, string $month): void
    {
        $this->info("Generating statements for branch: {$branchId}");

        // Get a system user for the branch
        $systemUser = $this->getSystemUser($branchId);

        try {
            $results = $this->billingService->generateMonthlyStatementsForBranch(
                $branchId,
                $month,
                $systemUser->id
            );

            $this->info("Generated {$results['total_generated']} statements with {$results['total_errors']} errors");

            if (! empty($results['errors'])) {
                $this->warn('Errors encountered:');
                foreach ($results['errors'] as $error) {
                    $this->error("  - {$error['supplier_name']}: {$error['error']}");
                }
            }

        } catch (\Exception $e) {
            $this->error("Failed to generate statements for branch {$branchId}: {$e->getMessage()}");
        }
    }

    private function generateForAllBranches(string $month): void
    {
        $branches = \App\Models\Branch::all();

        $this->info("Generating statements for all branches ({$branches->count()} branches)");

        $totalGenerated = 0;
        $totalErrors = 0;

        foreach ($branches as $branch) {
            try {
                $this->generateForBranch($branch->id, $month);
                $totalGenerated++;
            } catch (\Exception $e) {
                $totalErrors++;
                $this->error("Failed for branch {$branch->name}: {$e->getMessage()}");
            }
        }

        $this->info("Completed: {$totalGenerated} branches processed, {$totalErrors} branches failed");
    }

    private function getSystemUser(string $branchId)
    {
        // Try to find an existing system user for the branch
        $systemUser = \App\Models\User::where('branch_id', $branchId)
            ->where('email', 'like', '%system%')
            ->first();

        if ($systemUser) {
            return $systemUser;
        }

        // Create a system user if none exists
        return \App\Models\User::create([
            'name' => 'System User',
            'email' => 'system@dairypro.local',
            'password' => bcrypt('system'),
            'branch_id' => $branchId,
            'is_active' => true,
        ]);
    }
}
