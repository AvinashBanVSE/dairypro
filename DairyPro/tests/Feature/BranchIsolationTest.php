<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class BranchIsolationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch1;
    protected Branch $branch2;
    protected User $user1;
    protected User $user2;
    protected Customer $customer1;
    protected Customer $customer2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        // Create two branches in the same business
        $this->branch1 = $this->createBranch(['name' => 'Branch 1']);
        $this->branch2 = $this->createBranch([
            'name' => 'Branch 2',
            'business_id' => $this->branch1->business_id
        ]);

        // Create users for each branch
        $this->user1 = $this->createUser($this->branch1, ['manager']);
        $this->user2 = $this->createUser($this->branch2, ['manager']);

        // Create customers for each branch
        $this->customer1 = $this->createCustomer($this->branch1);
        $this->customer2 = $this->createCustomer($this->branch2);
    }

    #[Test]
    public function user_cannot_access_customer_from_different_branch()
    {
        $this->actingAsUser($this->user1);

        // Try to access customer from branch2 while logged in as user1 (branch1)
        $response = $this->getJson("/api/v1/customers/{$this->customer2->id}");

        $response->assertStatus(403)
                ->assertJson([
                    'message' => 'This action is unauthorized.'
                ]);
    }

    #[Test]
    public function user_can_access_customer_from_same_branch()
    {
        $this->actingAsUser($this->user1);

        // Access customer from same branch should work
        $response = $this->getJson("/api/v1/customers/{$this->customer1->id}");
        
        $response->assertStatus(200)
                ->assertJson([
                    'success' => true
                ]);
    }

    #[Test]
    public function owner_can_access_resources_from_any_branch()
    {
        // Portal owners should not have a branch_id
        $owner = $this->createUser($this->branch1, ['owner'], ['branch_id' => null]);

        // Use Laravel's actingAs instead of custom actingAsUser
        $this->actingAs($owner, 'sanctum');

        // Portal owner needs business context to access business-scoped data
        $this->withHeader('X-Business-Context', $this->branch1->business_id);

        // Owner should be able to access customer from any branch
        $response = $this->getJson("/api/v1/customers/{$this->customer2->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true
                ]);
    }

    #[Test]
    public function invoice_generation_respects_branch_boundaries()
    {
        $this->actingAsUser($this->user1);

        // Try to generate invoice for customer from different branch
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer2->id,
            'month' => '2025-10'
        ]);

        $response->assertStatus(403);
    }

    #[Test]
    public function customers_index_only_shows_same_branch_data()
    {
        $this->actingAsUser($this->user1);

        $response = $this->getJson('/api/v1/customers');

        $response->assertStatus(200);
        $customers = $response->json('data.data');

        // Verify all returned customers belong to user's branch
        foreach ($customers as $customer) {
            // CustomerResource includes branch object, not branch_id
            $this->assertEquals($this->branch1->id, $customer['branch']['id']);
        }

        // Verify customer from branch2 is not included
        $customerIds = collect($customers)->pluck('id')->toArray();
        $this->assertNotContains($this->customer2->id, $customerIds);
    }
}