<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Test suite for user branch transfer authorization
 *
 * Regression test for the critical authorization bug in UserController@update
 * where the can() method was called with incorrect syntax for the createInBranch policy.
 *
 * Bug: Line 522 used variadic syntax instead of array syntax
 * Fix: Changed from can('createInBranch', User::class, $branchId)
 *      to can('createInBranch', [User::class, $branchId])
 */
class UserBranchTransferTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch1;

    protected Branch $branch2;

    protected User $manager;

    protected User $businessOwner;

    protected User $portalOwner;

    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        // Create two branches in the same business
        $this->branch1 = $this->createBranch();
        $this->branch2 = $this->createBranch([
            'business_id' => $this->branch1->business_id,
            'code' => 'BR2',
        ]);

        // Create users with different roles
        $this->manager = $this->createUser($this->branch1, ['manager']);
        $this->businessOwner = $this->createUser($this->branch1, ['business_owner']);
        $this->portalOwner = $this->createUser($this->branch1, ['portal_owner']);
        $this->staffUser = $this->createUser($this->branch1, ['counter_staff']);
    }

    #[Test]
    public function manager_can_update_user_within_same_branch()
    {
        // Manager updating a user in their own branch (no branch change)
        $token = $this->actingAsUser($this->manager);

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => 'Updated Name',
            'phone' => $this->staffUser->phone,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'id' => $this->staffUser->id,
            'name' => 'Updated Name',
            'branch_id' => $this->branch1->id, // Still in same branch
        ]);
    }

    #[Test]
    public function manager_cannot_move_user_to_different_branch()
    {
        // Manager trying to move user to different branch (should fail)
        $token = $this->actingAsUser($this->manager);

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => $this->staffUser->name,
            'phone' => $this->staffUser->phone,
            'branch_id' => $this->branch2->id, // Trying to change branch
        ]);

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'message' => 'You do not have permission to move users to this branch.',
        ]);

        // Verify user is still in original branch
        $this->assertDatabaseHas('users', [
            'id' => $this->staffUser->id,
            'branch_id' => $this->branch1->id,
        ]);
    }

    #[Test]
    public function business_owner_can_move_user_between_branches()
    {
        // Business owner can move users across branches within their business
        $token = $this->actingAsUser($this->businessOwner);

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => $this->staffUser->name,
            'phone' => $this->staffUser->phone,
            'branch_id' => $this->branch2->id,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'id' => $this->staffUser->id,
            'branch_id' => $this->branch2->id, // Successfully moved
        ]);
    }

    #[Test]
    public function portal_owner_can_move_user_to_any_branch()
    {
        // Portal owner has global access
        $token = $this->actingAsUser($this->portalOwner);

        // Create a branch in a different business
        $otherBranch = $this->createBranch();

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => $this->staffUser->name,
            'phone' => $this->staffUser->phone,
            'branch_id' => $otherBranch->id,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'id' => $this->staffUser->id,
            'branch_id' => $otherBranch->id, // Successfully moved to different business
        ]);
    }

    #[Test]
    public function authorization_check_uses_correct_policy_syntax()
    {
        // This test specifically validates that the authorization check
        // uses array syntax [User::class, $branchId] not variadic syntax

        // Manager should be denied when trying to move user
        $token = $this->actingAsUser($this->manager);

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => $this->staffUser->name,
            'phone' => $this->staffUser->phone,
            'branch_id' => $this->branch2->id,
        ]);

        // If authorization check uses wrong syntax, this would incorrectly succeed
        // or throw an exception. Correct syntax returns 403.
        $response->assertStatus(403);
        $response->assertJsonStructure([
            'success',
            'message',
        ]);
    }

    #[Test]
    public function business_owner_cannot_move_user_to_branch_of_another_business()
    {
        // Isolation: a business owner must never place users into another
        // business's branch (cross-tenant write). Only the portal owner may
        // move users across businesses (covered by the portal test above).
        $token = $this->actingAsUser($this->businessOwner);

        // Create branch in different business
        $otherBranch = $this->createBranch();

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => $this->staffUser->name,
            'phone' => $this->staffUser->phone,
            'branch_id' => $otherBranch->id,
        ]);

        // Cross-business move by a business owner is denied.
        $response->assertStatus(403);
        $this->assertDatabaseHas('users', [
            'id' => $this->staffUser->id,
            'branch_id' => $this->branch1->id,
        ]);
    }

    #[Test]
    public function manager_can_update_user_without_changing_branch()
    {
        // Ensure managers can still update user details when branch_id is not in request
        $token = $this->actingAsUser($this->manager);

        $response = $this->putJson("/api/v1/users/{$this->staffUser->id}", [
            'name' => 'New Name',
            'phone' => $this->staffUser->phone,
            'is_active' => false,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'id' => $this->staffUser->id,
            'name' => 'New Name',
            'is_active' => false,
            'branch_id' => $this->branch1->id, // Branch unchanged
        ]);
    }
}
