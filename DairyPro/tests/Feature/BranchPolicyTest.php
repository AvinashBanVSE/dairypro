<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Policies\BranchPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected $owner;

    protected $manager;

    protected $branch1;

    protected $branch2;

    protected $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new BranchPolicy;

        // Create branches
        $this->branch1 = Branch::create([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'address' => '123 Main Street',
            'phone' => '9876543210',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        $this->branch2 = Branch::create([
            'name' => 'Downtown Branch',
            'code' => 'DOWN',
            'address' => '456 Downtown Street',
            'phone' => '9876543211',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create users
        $this->owner = User::create([
            'branch_id' => $this->branch1->id,
            'name' => 'Owner User',
            'email' => 'owner@test.com',
            'phone' => '9876543210',
            'password' => bcrypt('password123'),
            'is_active' => true,
        ]);

        $this->manager = User::create([
            'branch_id' => $this->branch1->id,
            'name' => 'Manager User',
            'email' => 'manager@test.com',
            'phone' => '9876543211',
            'password' => bcrypt('password123'),
            'is_active' => true,
        ]);

        // Assign roles
        $this->owner->roles()->create(['role' => 'owner']);
        $this->manager->roles()->create(['role' => 'manager']);
    }

    #[Test]
    public function owner_can_view_any_branches()
    {
        $this->assertTrue($this->policy->viewAny($this->owner));
    }

    #[Test]
    public function manager_can_view_any_branches()
    {
        $this->assertTrue($this->policy->viewAny($this->manager));
    }

    #[Test]
    public function owner_can_view_all_branches()
    {
        $this->assertTrue($this->policy->view($this->owner, $this->branch1));
        $this->assertTrue($this->policy->view($this->owner, $this->branch2));
    }

    #[Test]
    public function manager_can_only_view_their_branch()
    {
        $this->assertTrue($this->policy->view($this->manager, $this->branch1));
        $this->assertFalse($this->policy->view($this->manager, $this->branch2));
    }

    #[Test]
    public function only_owner_can_create_branches()
    {
        $this->assertTrue($this->policy->create($this->owner));
        $this->assertFalse($this->policy->create($this->manager));
    }

    #[Test]
    public function only_owner_can_update_branches()
    {
        $this->assertTrue($this->policy->update($this->owner, $this->branch1));
        $this->assertTrue($this->policy->update($this->owner, $this->branch2));
        $this->assertFalse($this->policy->update($this->manager, $this->branch1));
        $this->assertFalse($this->policy->update($this->manager, $this->branch2));
    }

    #[Test]
    public function only_owner_can_delete_branches()
    {
        $this->assertTrue($this->policy->delete($this->owner, $this->branch1));
        $this->assertTrue($this->policy->delete($this->owner, $this->branch2));
        $this->assertFalse($this->policy->delete($this->manager, $this->branch1));
        $this->assertFalse($this->policy->delete($this->manager, $this->branch2));
    }

    #[Test]
    public function only_owner_can_switch_branches()
    {
        $this->assertTrue($this->policy->switchBranch($this->owner));
        $this->assertFalse($this->policy->switchBranch($this->manager));
    }

    #[Test]
    public function owner_can_view_statistics_for_all_branches()
    {
        $this->assertTrue($this->policy->viewStatistics($this->owner, $this->branch1));
        $this->assertTrue($this->policy->viewStatistics($this->owner, $this->branch2));
    }

    #[Test]
    public function manager_can_only_view_statistics_for_their_branch()
    {
        $this->assertTrue($this->policy->viewStatistics($this->manager, $this->branch1));
        $this->assertFalse($this->policy->viewStatistics($this->manager, $this->branch2));
    }
}
