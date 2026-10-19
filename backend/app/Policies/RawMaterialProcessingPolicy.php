<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RawMaterialProcessing;
use App\Models\User;

/**
 * RawMaterialProcessingPolicy - Authorization for raw material processing
 *
 * Tracks conversion of raw milk/materials into finished packaged products.
 * Multi-tenancy is enforced via business_id/branch_id comparisons.
 *
 * Roles allowed: portal_owner, business_owner, manager, accountant
 * (matches the purchase/goods-receipt flow it depends on).
 */
class RawMaterialProcessingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    public function view(User $user, RawMaterialProcessing $rawMaterialProcessing): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $rawMaterialProcessing->business_id === $user->business_id;
        }

        return $user->branch_id === $rawMaterialProcessing->branch_id
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    public function update(User $user, RawMaterialProcessing $rawMaterialProcessing): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $rawMaterialProcessing->business_id === $user->business_id;
        }

        return $user->branch_id === $rawMaterialProcessing->branch_id
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    public function delete(User $user, RawMaterialProcessing $rawMaterialProcessing): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $rawMaterialProcessing->business_id === $user->business_id;
        }

        return $user->branch_id === $rawMaterialProcessing->branch_id
            && $user->hasRole('manager');
    }
}
