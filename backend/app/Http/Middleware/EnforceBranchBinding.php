<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceBranchBinding
{
    /**
     * Models that require branch validation
     */
    protected array $branchModels = [
        'customer' => \App\Models\Customer::class,
        'invoice' => \App\Models\Invoice::class,
        'delivery' => \App\Models\Delivery::class,
        'subscription' => \App\Models\Subscription::class,
        'countersale' => \App\Models\CounterSale::class,
        'payment' => \App\Models\Payment::class,
        'supplier' => \App\Models\Supplier::class,
        'purchaseorder' => \App\Models\PurchaseOrder::class,
        'goodsreceipt' => \App\Models\GoodsReceipt::class,
        'inventory' => \App\Models\Inventory::class,
    ];

    /**
     * Handle an incoming request with automatic branch validation
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Portal owners and business owners can access all branches
        // Portal owners don't have a branch_id, so they bypass branch validation
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            return $next($request);
        }

        // For branch staff, validate branch access
        if (! $user->branch_id) {
            return response()->json([
                'success' => false,
                'message' => 'User not assigned to any branch.',
                'error_code' => 'NO_BRANCH_ASSIGNED',
            ], 403);
        }

        // Validate all route model bindings
        foreach ($request->route()->parameters() as $key => $model) {
            if ($this->shouldValidateModel($key, $model)) {
                if (! $this->validateModelBranch($model, $user->branch_id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Access denied: Resource belongs to different branch.',
                        'error_code' => 'BRANCH_ACCESS_DENIED',
                    ], 403);
                }
            }
        }

        return $next($request);
    }

    /**
     * Check if model should be validated for branch access
     */
    protected function shouldValidateModel(string $key, mixed $model): bool
    {
        if (! is_object($model) || ! ($model instanceof Model)) {
            return false;
        }

        $modelClass = get_class($model);

        return in_array($modelClass, $this->branchModels) ||
               in_array($key, array_keys($this->branchModels));
    }

    /**
     * Validate that model belongs to user's branch
     */
    protected function validateModelBranch(Model $model, string $userBranchId): bool
    {
        // Direct branch_id check
        if (isset($model->branch_id)) {
            return $model->branch_id === $userBranchId;
        }

        // For models that don't directly have branch_id, check through relationships
        if (method_exists($model, 'customer') && $model->customer) {
            return $model->customer->branch_id === $userBranchId;
        }

        if (method_exists($model, 'branch')) {
            $branch = $model->branch;

            return $branch && $branch->id === $userBranchId;
        }

        // SECURITY FIX: Fail closed instead of fail open
        // If we cannot determine branch ownership, deny access
        \Log::error('Branch validation failed - could not determine branch ownership', [
            'model' => get_class($model),
            'model_id' => $model->id ?? 'unknown',
            'user_branch' => $userBranchId,
            'user_id' => request()->user()->id ?? 'unknown',
        ]);

        return false; // Changed from true to false - deny access when uncertain
    }
}
