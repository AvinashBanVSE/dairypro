<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * API tests for PortalBusinessController endpoints not covered by PortalBusinessUpdateTest.
 *
 * PortalBusinessUpdateTest covers:
 * - PUT /portal/businesses/{business} (update)
 *
 * This file covers:
 * - GET    /api/v1/portal/businesses                (index)
 * - POST   /api/v1/portal/businesses                (store)
 * - GET    /api/v1/portal/businesses/{business}     (show)
 * - PUT    /api/v1/portal/businesses/{business}     (update)
 * - DELETE /api/v1/portal/businesses/{business}     (destroy)
 * - POST   /api/v1/portal/businesses/{business}/owners (createOwner)
 * - GET    /api/v1/portal/businesses/statistics      (statistics)
 *
 * NOTE: All routes require portal_owner role (middleware portal.owner).
 */
#[Group('portal-business')]
class PortalBusinessControllerTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected User $portalOwner;

    protected Branch $branch;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->portalOwner = $this->createPortalOwner();

        $this->business = Business::factory()->create();

        $this->branch = Branch::factory()->create(['business_id' => $this->business->id]);
    }

    /** Create a portal owner user with portal_owner role. */
    private function createPortalOwner(): User
    {
        $owner = User::factory()->create([
            'name' => 'Portal Owner Test',
            'business_id' => null,
            'branch_id' => null,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'portal_owner',
            'created_at' => now(),
        ]);

        return $owner;
    }

    /** Portal owner helper. */
    private function asPortalOwner(): void
    {
        $this->actingAs($this->portalOwner, 'sanctum');
    }

    // ==================== INDEX ====================

    #[Test]
    public function portal_owner_can_list_all_businesses(): void
    {
        $this->asPortalOwner();

        $response = $this->getJson('/api/v1/portal/businesses');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'data',
                    'current_page',
                    'per_page',
                    'total',
                    'last_page',
                ],
            ]);
    }

    #[Test]
    public function index_filters_by_status(): void
    {
        $this->asPortalOwner();

        // Create a business with different status
        Business::factory()->create(['subscription_status' => 'active']);

        $response = $this->getJson('/api/v1/portal/businesses?status=trial');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.subscription_status', 'trial');
    }

    #[Test]
    public function index_filters_by_type(): void
    {
        $this->asPortalOwner();

        Business::factory()->create(['business_type' => 'milk_delivery']);

        $response = $this->getJson('/api/v1/portal/businesses?type=milk_delivery');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.business_type', 'milk_delivery');
    }

    #[Test]
    public function index_filters_by_search(): void
    {
        $this->asPortalOwner();

        Business::factory()->create(['business_name' => 'Test Company ABC']);

        $response = $this->getJson('/api/v1/portal/businesses?search=Test Company');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.business_name', 'Test Company ABC');
    }

    // ==================== STORE ====================

    #[Test]
    public function portal_owner_can_create_business(): void
    {
        $this->asPortalOwner();

        $response = $this->postJson('/api/v1/portal/businesses', [
            'business_name' => 'New Dairy Farm',
            'business_code' => 'NDF-001',  // Manual code for testing
            'contact_person' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '9998887776',
            'address' => '123 Farm Street',
            'business_type' => 'dairy',
            'subscription_plan' => 'standard',
            'trial_days' => 30,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.business_name', 'New Dairy Farm')
            ->assertJsonPath('data.business_code', 'NDF-001')
            ->assertJsonPath('data.subscription_status', 'trial');

        // Verify default branch created
        $this->assertDatabaseHas('branches', [
            'business_id' => $response->json('data.id'),
            'name' => 'New Dairy Farm - Main Branch',
        ]);

        $defaultBranch = \App\Models\Branch::where('business_id', $response->json('data.id'))->first();
        $this->assertNotNull($defaultBranch);
        $this->assertStringStartsWith('NDF-', $defaultBranch->code);
    }

    #[Test]
    public function store_requires_required_fields(): void
    {
        $this->asPortalOwner();

        $response = $this->postJson('/api/v1/portal/businesses', [
            // Missing all required fields: business_name, contact_person, business_type, subscription_plan
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['business_name', 'contact_person', 'business_type', 'subscription_plan']);
    }

    #[Test]
    public function store_validates_business_type_enum(): void
    {
        $this->asPortalOwner();

        $response = $this->postJson('/api/v1/portal/businesses', [
            'business_name' => 'Test',
            'contact_person' => 'Test Person',
            'business_type' => 'invalid_type',
            'subscription_plan' => 'basic',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['business_type']);
    }

    #[Test]
    public function store_validates_subscription_plan_enum(): void
    {
        $this->asPortalOwner();

        $response = $this->postJson('/api/v1/portal/businesses', [
            'business_name' => 'Test',
            'contact_person' => 'Test Person',
            'business_type' => 'dairy',
            'subscription_plan' => 'invalid_plan',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription_plan']);
    }

    // ==================== SHOW ====================

    #[Test]
    public function portal_owner_can_view_business_details(): void
    {
        $this->asPortalOwner();

        $response = $this->getJson('/api/v1/portal/businesses/'.$this->business->id);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.business.id', $this->business->id)
            ->assertJsonPath('data.business.business_name', $this->business->business_name)
            // Note: Laravel serializes the relation key snake_case, so the key is 'business_owners'
            ->assertJsonStructure([
                'data' => [
                    'business' => ['id', 'business_name', 'business_code', 'branches', 'business_owners'],
                    'statistics' => ['total_branches', 'total_users', 'total_customers'],
                ],
            ]);
    }

    // ==================== UPDATE ====================

    #[Test]
    public function portal_owner_can_update_business(): void
    {
        $this->asPortalOwner();

        $response = $this->putJson('/api/v1/portal/businesses/'.$this->business->id, [
            'business_name' => 'Updated Business Name',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.business_name', 'Updated Business Name')
            ->assertJsonPath('data.subscription_status', 'active');

        $this->assertDatabaseHas('businesses', [
            'id' => $this->business->id,
            'business_name' => 'Updated Business Name',
            'subscription_status' => 'active',
        ]);
    }

    #[Test]
    public function update_rejects_invalid_subscription_status(): void
    {
        $this->asPortalOwner();

        $response = $this->putJson('/api/v1/portal/businesses/'.$this->business->id, [
            'subscription_status' => 'invalid_status',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription_status']);
    }

    // ==================== DESTROY ====================

    #[Test]
    public function portal_owner_can_delete_business_without_users_or_customers(): void
    {
        $this->asPortalOwner();

        $businessId = $this->business->id;

        $response = $this->deleteJson('/api/v1/portal/businesses/'.$businessId);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', "Business '{$this->business->business_name}' deleted successfully");

        // Business model uses SoftDeletes
        $this->assertSoftDeleted('businesses', ['id' => $businessId]);
    }

    #[Test]
    public function destroy_blocks_business_with_users(): void
    {
        $this->asPortalOwner();

        $withUsers = Business::factory()->create();

        // Attach a user to the business via the users relation
        $user = User::factory()->create([
            'business_id' => $withUsers->id,
            'branch_id' => null,
        ]);

        $response = $this->deleteJson('/api/v1/portal/businesses/'.$withUsers->id);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['users']);

        // Business still exists
        $this->assertDatabaseHas('businesses', ['id' => $withUsers->id]);
    }

    #[Test]
    public function destroy_blocks_business_with_customers(): void
    {
        $this->asPortalOwner();

        $withCustomers = Business::factory()->create();

        // Attach a customer to the business: customer must have branch_id of that business
        $branch = Branch::factory()->create(['business_id' => $withCustomers->id]);
        \App\Models\Customer::factory()->create(['branch_id' => $branch->id]);

        $response = $this->deleteJson('/api/v1/portal/businesses/'.$withCustomers->id);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['customers']);

        // Business still exists
        $this->assertDatabaseHas('businesses', ['id' => $withCustomers->id]);
    }

    // ==================== CREATE OWNER ====================

    #[Test]
    public function portal_owner_can_create_business_owner(): void
    {
        $this->asPortalOwner();

        $response = $this->postJson('/api/v1/portal/businesses/'.$this->business->id.'/owners', [
            'name' => 'Business Owner Name',
            'email' => 'owner@example.com',
            'phone' => '7776665554',
            'password' => 'Password@123',
            'branch_id' => $this->branch->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'Business Owner Name')
            ->assertJsonPath('data.user.phone', '7776665554');

        $this->assertDatabaseHas('users', [
            'name' => 'Business Owner Name',
            'phone' => '7776665554',
            'business_id' => $this->business->id,
        ]);

        // Verify role assigned
        $this->assertDatabaseHas('user_roles', [
            'user_id' => $response->json('data.user.id'),
            'role' => 'business_owner',
        ]);
    }

    #[Test]
    public function create_owner_requires_required_fields(): void
    {
        $this->asPortalOwner();

        $response = $this->postJson('/api/v1/portal/businesses/'.$this->business->id.'/owners', [
            'name' => 'Incomplete Owner',
            // Missing: phone, password, branch_id
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'password', 'branch_id']);
    }

    #[Test]
    public function create_owner_rejects_branch_from_different_business(): void
    {
        $this->asPortalOwner();

        // Create a branch from a different business
        $otherBranch = Branch::factory()->create();

        $response = $this->postJson('/api/v1/portal/businesses/'.$this->business->id.'/owners', [
            'name' => 'Test Owner',
            'phone' => '1112223334',
            'password' => 'Password@123',
            'branch_id' => $otherBranch->id,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['branch_id']);
    }

    // ==================== STATISTICS ====================

    #[Test]
    public function portal_owner_can_get_portal_statistics(): void
    {
        $this->asPortalOwner();

        // Create some test data
        Business::factory()->count(5)->create();
        User::factory()->count(3)->create();
        \App\Models\Customer::factory()->count(10)->create();

        $response = $this->getJson('/api/v1/portal/businesses/statistics');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'total_businesses',
                    'active_businesses',
                    'trial_businesses',
                    'active_subscriptions',
                    'suspended_businesses',
                    'total_users',
                    'total_customers',
                    'businesses_by_type',
                    'businesses_by_plan',
                ],
            ]);
    }

    // ==================== PERMISSIONS ====================

    #[Test]
    public function business_owner_is_forbidden_from_portal_businesses(): void
    {
        $businessOwner = User::factory()->create([
            'name' => 'Business Owner',
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $businessOwner->id,
            'role' => 'business_owner',
        ]);

        $response = $this->actingAs($businessOwner, 'sanctum')
            ->getJson('/api/v1/portal/businesses');

        $response->assertForbidden();
    }

    #[Test]
    public function unauthenticated_is_rejected(): void
    {
        $response = $this->getJson('/api/v1/portal/businesses');

        $response->assertStatus(401);
    }
}
