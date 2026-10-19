<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GoodsReceipt;
use App\Models\User;

/**
 * GoodsReceiptPolicy - Authorization for goods receipt management
 *
 * Goods receipts record incoming stock from purchase orders and
 * convert them into inventory. Multi-tenancy is enforced via
 * business_id/branch_id comparisons.
 *
 * Roles allowed (per config('permissions.resources.goods_receipt.roles')):
 *   portal_owner, business_owner, manager, accountant
 */
class GoodsReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    public function view(User $user, GoodsReceipt $goodsReceipt): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $goodsReceipt->business_id === $user->business_id;
        }

        return $user->branch_id === $goodsReceipt->branch_id
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    public function update(User $user, GoodsReceipt $goodsReceipt): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $goodsReceipt->business_id === $user->business_id;
        }

        return $user->branch_id === $goodsReceipt->branch_id
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    public function delete(User $user, GoodsReceipt $goodsReceipt): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $goodsReceipt->business_id === $user->business_id;
        }

        return $user->branch_id === $goodsReceipt->branch_id
            && $user->hasRole('manager');
    }
}
