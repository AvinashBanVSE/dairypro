<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Helpers\DateHelper;
use App\Services\Accounting\SupplierMonthlyBillingService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateMonthlySupplierStatements implements ShouldQueue
{
    use Queueable;

    private Carbon $billingMonth;

    private string $branchId;

    /**
     * Create a new job instance.
     */
    public function __construct(?Carbon $billingMonth = null, ?string $branchId = null)
    {
        $this->billingMonth = $billingMonth ?? DateHelper::now()->subMonth();
        $this->branchId = $branchId;
    }

    /**
     * Execute the job.
     */
    public function handle(SupplierMonthlyBillingService $billingService): void
    {
        try {
            Log::info('Starting monthly supplier statement generation', [
                'billing_month' => $this->billingMonth->format('Y-m'),
                'branch_id' => $this->branchId,
            ]);

            if ($this->branchId) {
                // Generate for specific branch
                $this->generateForBranch($billingService, $this->branchId);
            } else {
                // Generate for all branches
                $this->generateForAllBranches($billingService);
            }

        } catch (\Exception $e) {
            Log::error('Failed to generate monthly supplier statements', [
                'billing_month' => $this->billingMonth->format('Y-m'),
                'branch_id' => $this->branchId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Generate statements for a specific branch
     */
    private function generateForBranch(SupplierMonthlyBillingService $billingService, string $branchId): void
    {
        // Get a system user for the branch (or create a default one)
        $systemUser = $this->getSystemUser($branchId);

        $results = $billingService->generateMonthlyStatementsForBranch(
            $branchId,
            $this->billingMonth->format('Y-m'),
            $systemUser->id
        );

        Log::info('Monthly supplier statements generated for branch', [
            'branch_id' => $branchId,
            'billing_month' => $this->billingMonth->format('Y-m'),
            'generated' => $results['total_generated'],
            'errors' => $results['total_errors'],
        ]);
    }

    /**
     * Generate statements for all branches
     */
    private function generateForAllBranches(SupplierMonthlyBillingService $billingService): void
    {
        $branches = DB::table('branches')->pluck('id');

        $totalGenerated = 0;
        $totalErrors = 0;

        foreach ($branches as $branchId) {
            try {
                $this->generateForBranch($billingService, $branchId);
                $totalGenerated++;
            } catch (\Exception $e) {
                $totalErrors++;
                Log::error('Failed to generate statements for branch', [
                    'branch_id' => $branchId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Monthly supplier statements generation completed', [
            'billing_month' => $this->billingMonth->format('Y-m'),
            'branches_processed' => $totalGenerated,
            'branches_failed' => $totalErrors,
        ]);
    }

    /**
     * Get or create a system user for the branch
     */
    private function getSystemUser(string $branchId)
    {
        // Try to find an existing system user for the branch
        $systemUser = DB::table('users')
            ->where('branch_id', $branchId)
            ->where('email', 'like', '%system%')
            ->first();

        if ($systemUser) {
            return \App\Models\User::find($systemUser->id);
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

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'supplier-monthly-statements',
            'month:'.$this->billingMonth->format('Y-m'),
            'branch:'.($this->branchId ?? 'all'),
        ];
    }
}
