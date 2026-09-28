<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Laravel\Sanctum\Sanctum;

class BranchManagementTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected $owner;
    protected $manager;
    protected $branch1;
    protected $branch2;

    protected function setUp(): void
    {
        parent::setUp();
        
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

        // Create owner user
        $this->owner = User::create([
            'branch_id' => $this->branch1->id,
            'name' => 'Owner User',
            'email' => 'owner@test.com',
            'phone' => '9876543210',
            'password' => bcrypt('password123'),
            'is_active' => true,
        ]);

        // Create manager user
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
    public function owner_can_list_all_branches()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/branches');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        '*' => [
                            'id',
                            'name',
                            'code',
                            'address',
                            'phone',
                            'timezone',
                            'is_active',
                            'users_count',
                            'customers_count',
                            'inventory_count'
                        ]
                    ]
                ]);

        $this->assertCount(2, $response->json('data'));
    }

    #[Test]
    public function non_owner_can_only_see_their_branch()
    {
        Sanctum::actingAs($this->manager);

        $response = $this->getJson('/api/v1/branches');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals($this->branch1->id, $response->json('data.0.id'));
    }

    #[Test]
    public function owner_can_create_new_branch()
    {
        Sanctum::actingAs($this->owner);

        $branchData = [
            'name' => 'New Branch',
            'code' => 'NEW',
            'address' => '789 New Street',
            'phone' => '9876543212',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ];

        $response = $this->postJson('/api/v1/branches', $branchData);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'id',
                        'name',
                        'code',
                        'address',
                        'phone',
                        'timezone',
                        'is_active'
                    ],
                    'message'
                ]);

        $this->assertDatabaseHas('branches', [
            'name' => 'New Branch',
            'code' => 'NEW'
        ]);
    }

    #[Test]
    public function non_owner_cannot_create_branch()
    {
        Sanctum::actingAs($this->manager);

        $branchData = [
            'name' => 'Unauthorized Branch',
            'code' => 'UNAUTH',
            'address' => '999 Unauthorized Street',
            'phone' => '9876543213',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ];

        $response = $this->postJson('/api/v1/branches', $branchData);

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Only owners can create branches'
                ]);
    }

    #[Test]
    public function branch_creation_requires_valid_data()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/branches', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name', 'code']);
    }

    #[Test]
    public function branch_code_must_be_unique()
    {
        Sanctum::actingAs($this->owner);

        $branchData = [
            'name' => 'Duplicate Code Branch',
            'code' => 'MAIN', // Same as existing branch
            'address' => '999 Duplicate Street',
            'phone' => '9876543214',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ];

        $response = $this->postJson('/api/v1/branches', $branchData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['code']);
    }

    #[Test]
    public function owner_can_view_specific_branch()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson("/api/v1/branches/{$this->branch2->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'id' => $this->branch2->id,
                        'name' => 'Downtown Branch'
                    ]
                ]);
    }

    #[Test]
    public function non_owner_cannot_view_other_branches()
    {
        Sanctum::actingAs($this->manager);

        $response = $this->getJson("/api/v1/branches/{$this->branch2->id}");

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'You do not have access to this branch'
                ]);
    }

    #[Test]
    public function owner_can_update_branch()
    {
        Sanctum::actingAs($this->owner);

        $updateData = [
            'name' => 'Updated Branch Name',
            'address' => 'Updated Address',
            'phone' => '9876543215',
            'is_active' => false,
        ];

        $response = $this->putJson("/api/v1/branches/{$this->branch1->id}", $updateData);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'name' => 'Updated Branch Name',
                        'address' => 'Updated Address',
                        'phone' => '9876543215',
                        'is_active' => false,
                    ]
                ]);

        $this->assertDatabaseHas('branches', [
            'id' => $this->branch1->id,
            'name' => 'Updated Branch Name'
        ]);
    }

    #[Test]
    public function non_owner_cannot_update_branch()
    {
        Sanctum::actingAs($this->manager);

        $updateData = [
            'name' => 'Unauthorized Update',
        ];

        $response = $this->putJson("/api/v1/branches/{$this->branch1->id}", $updateData);

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Only owners can update branches'
                ]);
    }

    #[Test]
    public function owner_can_delete_empty_branch()
    {
        Sanctum::actingAs($this->owner);

        // Create a branch with no users or customers
        $emptyBranch = Branch::create([
            'name' => 'Empty Branch',
            'code' => 'EMPTY',
            'address' => 'Empty Street',
            'phone' => '9876543216',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        $response = $this->deleteJson("/api/v1/branches/{$emptyBranch->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Branch deleted successfully'
                ]);

        $this->assertDatabaseMissing('branches', [
            'id' => $emptyBranch->id
        ]);
    }

    #[Test]
    public function cannot_delete_branch_with_users()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->deleteJson("/api/v1/branches/{$this->branch1->id}");

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Cannot delete branch with existing users. Please reassign users first.'
                ]);
    }

    #[Test]
    public function cannot_delete_branch_with_customers()
    {
        Sanctum::actingAs($this->owner);

        // Create a customer for branch2
        Customer::create([
            'branch_id' => $this->branch2->id,
            'customer_code' => 'CUST001',
            'name' => 'Test Customer',
            'phone' => '9876543217',
            'address' => 'Customer Address',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $response = $this->deleteJson("/api/v1/branches/{$this->branch2->id}");

        $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Cannot delete branch with existing customers. Please reassign customers first.'
                ]);
    }

    #[Test]
    public function non_owner_cannot_delete_branch()
    {
        Sanctum::actingAs($this->manager);

        $response = $this->deleteJson("/api/v1/branches/{$this->branch1->id}");

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Only owners can delete branches'
                ]);
    }

    #[Test]
    public function owner_can_get_branch_statistics()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson("/api/v1/branches/{$this->branch1->id}/statistics");

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'users_count',
                        'customers_count',
                        'active_users_count',
                        'active_customers_count',
                        'inventory_items_count',
                        'total_sales_today',
                        'total_deliveries_today'
                    ]
                ]);
    }

    #[Test]
    public function non_owner_cannot_get_other_branch_statistics()
    {
        Sanctum::actingAs($this->manager);

        $response = $this->getJson("/api/v1/branches/{$this->branch2->id}/statistics");

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'You do not have access to this branch'
                ]);
    }

    #[Test]
    public function owner_can_switch_branches()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/branches/switch', [
            'branch_id' => $this->branch2->id
        ]);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'branch' => [
                                'id',
                                'name',
                                'code'
                            ]
                        ],
                        'message'
                    ]
                ]);

        // Verify user's branch was updated
        $this->owner->refresh();
        $this->assertEquals($this->branch2->id, $this->owner->branch_id);
    }

    #[Test]
    public function non_owner_cannot_switch_branches()
    {
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/v1/branches/switch', [
            'branch_id' => $this->branch2->id
        ]);

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Only owners can switch branches'
                ]);
    }

    #[Test]
    public function owner_can_get_available_branches()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/branches/available');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        '*' => [
                            'id',
                            'name',
                            'code',
                            'address',
                            'phone'
                        ]
                    ]
                ]);

        $this->assertCount(2, $response->json('data'));
    }

    #[Test]
    public function non_owner_cannot_get_available_branches()
    {
        Sanctum::actingAs($this->manager);

        $response = $this->getJson('/api/v1/branches/available');

        $response->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Only owners can view all branches'
                ]);
    }

    #[Test]
    public function branch_switch_requires_valid_branch_id()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/branches/switch', [
            'branch_id' => 'invalid-uuid'
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['branch_id']);
    }

    #[Test]
    public function branch_switch_requires_existing_branch()
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/branches/switch', [
            'branch_id' => '00000000-0000-0000-0000-000000000000'
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['branch_id']);
    }

    #[Test]
    public function branch_statistics_include_correct_counts()
    {
        Sanctum::actingAs($this->owner);

        // Create some test data
        Customer::create([
            'branch_id' => $this->branch1->id,
            'customer_code' => 'CUST001',
            'name' => 'Test Customer 1',
            'phone' => '9876543218',
            'address' => 'Customer Address 1',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        Customer::create([
            'branch_id' => $this->branch1->id,
            'customer_code' => 'CUST002',
            'name' => 'Test Customer 2',
            'phone' => '9876543219',
            'address' => 'Customer Address 2',
            'customer_type' => 'retail',
            'is_active' => false,
        ]);

        $response = $this->getJson("/api/v1/branches/{$this->branch1->id}/statistics");

        $response->assertStatus(200);
        
        $data = $response->json('data');
        $this->assertEquals(2, $data['users_count']); // owner + manager
        $this->assertEquals(2, $data['customers_count']); // 2 customers
        $this->assertEquals(2, $data['active_users_count']); // both users active
        $this->assertEquals(1, $data['active_customers_count']); // 1 active customer
    }
}
