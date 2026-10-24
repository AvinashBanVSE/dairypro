<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * TaxonomyPolicy - Authorization for product taxonomy (brands, categories, subcategories)
 *
 * Taxonomy provides product classification and organization structure.
 * Supports both global (business-wide) and branch-specific taxonomy items.
 *
 * Authorization: All users can view, only managers can create/modify.
 * Scope: Global taxonomy managed by business owners, branch taxonomy by branch managers.
 * Multi-Tenancy: Optional branch_id for branch-specific items.
 *
 * @see App\Models\Brand
 * @see App\Models\Category
 * @see App\Models\Subcategory
 */
class TaxonomyPolicy
{
    /**
     * Determine if the user can view any taxonomy items (brands, categories, subcategories)
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view taxonomy
        return true;
    }

    /**
     * Determine if the user can view the taxonomy item
     */
    public function view(User $user, $taxonomyItem): bool
    {
        // Business Owner can view all taxonomy items
        if ($this->canManage($user, $taxonomyItem)) {
            return true;
        }

        // Others can only view taxonomy items from their branch
        if (isset($taxonomyItem->branch_id)) {
            return $user->branch_id === $taxonomyItem->branch_id;
        }

        // If no branch_id (global taxonomy), everyone can view
        return true;
    }

    /**
     * Determine if the user can create taxonomy items
     */
    public function create(User $user): bool
    {
        // Only Business Owner and Manager can create taxonomy items
        return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
    }

    /**
     * Determine if the user can update the taxonomy item
     */
    public function update(User $user, $taxonomyItem): bool
    {
        // Business Owner can update all taxonomy items
        if ($this->canManage($user, $taxonomyItem)) {
            return true;
        }

        // Managers can only update taxonomy items from their branch
        if ($user->hasRole('manager')) {
            if (isset($taxonomyItem->branch_id)) {
                return $user->branch_id === $taxonomyItem->branch_id;
            }

            // If no branch_id (global taxonomy), only business owner can update
            return false;
        }

        return false;
    }

    /**
     * Determine if the user can delete the taxonomy item
     */
    public function delete(User $user, $taxonomyItem): bool
    {
        // Business Owner can delete all taxonomy items
        if ($this->canManage($user, $taxonomyItem)) {
            return true;
        }

        // Managers can only delete taxonomy items from their branch
        if ($user->hasRole('manager')) {
            if (isset($taxonomyItem->branch_id)) {
                return $user->branch_id === $taxonomyItem->branch_id;
            }

            // If no branch_id (global taxonomy), only business owner can delete
            return false;
        }

        return false;
    }

    // ===== BRAND-SPECIFIC METHODS =====

    /**
     * Determine if the user can create brands
     */
    public function createBrand(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Determine if the user can update brands
     */
    public function updateBrand(User $user, $brand): bool
    {
        return $this->update($user, $brand);
    }

    /**
     * Determine if the user can delete brands
     */
    public function deleteBrand(User $user, $brand): bool
    {
        return $this->delete($user, $brand);
    }

    // ===== CATEGORY-SPECIFIC METHODS =====

    /**
     * Determine if the user can create categories
     */
    public function createCategory(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Determine if the user can update categories
     */
    public function updateCategory(User $user, $category): bool
    {
        return $this->update($user, $category);
    }

    /**
     * Determine if the user can delete categories
     */
    public function deleteCategory(User $user, $category): bool
    {
        return $this->delete($user, $category);
    }

    // ===== SUBCATEGORY-SPECIFIC METHODS =====

    /**
     * Determine if the user can create subcategories
     */
    public function createSubcategory(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Determine if the user can update subcategories
     */
    public function updateSubcategory(User $user, $subcategory): bool
    {
        return $this->update($user, $subcategory);
    }

    /**
     * Determine if the user can delete subcategories
     */
    public function deleteSubcategory(User $user, $subcategory): bool
    {
        return $this->delete($user, $subcategory);
    }

    /**
     * Determine if the user can reorder taxonomy items
     */
    public function reorder(User $user): bool
    {
        // Only Business Owner and Manager can reorder
        return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
    }

    /**
     * Determine if the user can manage brand-category associations
     *
     * Associations are a taxonomy structure mutation, so the same roles that
     * can create taxonomy items can manage them. Tenancy is enforced by the
     * handlers, which resolve both endpoints to the selected branch and
     * reject brands or categories that do not belong to it.
     */
    public function manageAssociations(User $user): bool
    {
        return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
    }

    /**
     * Portal owners manage any taxonomy item; business owners are restricted to
     * items of their own business (audit C3). Global items without a business_id
     * remain shared.
     */
    private function canManage(User $user, $taxonomyItem): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return ! isset($taxonomyItem->business_id)
                || $taxonomyItem->business_id === $user->business_id;
        }

        return false;
    }
}
