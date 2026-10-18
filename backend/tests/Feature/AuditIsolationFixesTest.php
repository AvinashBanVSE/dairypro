<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for the tenant-isolation gaps found during the users-page
 * review (available branches, user creation, branch switching, reports).
 *
 * Cross-tenant data access must be impossible: every branch-facing endpoint
 * has to stay inside the caller's business (owners) or branch (staff).
 */
#[Group('audit-isolation')]
class AuditIsolationFixesTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $ownerA;

    protected User $managerA;

    protected Customer $customerA;

    protected Customer $customerB;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branchA = $this->createBranch();
        $this->branchB = $this->createBranch();
        $this->ownerA = $this->createUser($this->branchA, ['business_owner'], ['phone' => '9888000001']);
        $this->managerA = $this->createUser($this->branchA, ['manager'], ['phone' => '9888000002']);
        $this->customerA = $this->createCustomer($this->branchA);
        $this->customerB = $this->createCustomer($this->branchB);
        $this->product = $this->createProduct();
    }

    private function createDeliveredDelivery(Customer $customer): Delivery
    {
        return $this->createDelivery($customer, $this->product, [
            'delivery_date' => Carbon::today()->toDateString(),
            'status' => 'delivered',
        ]);
    }

    #[Test]
    public function business_owner_sees_only_own_business_branches()
    {
        $this->actingAsUser($this->ownerA);

        $response = $this->getJson('/api/v1/users/available-branches');

        $response->assertStatus(200);
        $branchIds = collect($response->json('data'))->pluck('id');

        $this->assertTrue($branchIds->contains($this->branchA->id));
        $this->assertFalse($branchIds->contains($this->branchB->id));
    }

    #[Test]
    public function manager_sees_only_own_branch()
    {
        $this->actingAsUser($this->managerA);

        $response = $this->getJson('/api/v1/users/available-branches');

        $response->assertStatus(200);
        $branchIds = collect($response->json('data'))->pluck('id');

        $this->assertEquals([$this->branchA->id], $branchIds->values()->all());
        $this->assertFalse($branchIds->contains($this->branchB->id));
    }

    #[Test]
    public function business_owner_cannot_create_user_in_other_business_branch()
    {
        $this->actingAsUser($this->ownerA);

        $this->postJson('/api/v1/users', [
            'name' => 'Cross Business User',
            'phone' => '9777000011',
            'password' => 'password123',
            'branch_id' => $this->branchB->id,
            'roles' => ['manager'],
        ])->assertStatus(403);

        // No user may have been created.
        $this->assertDatabaseMissing('users', ['phone' => '9777000011']);
    }

    #[Test]
    public function business_owner_can_create_user_in_own_branch()
    {
        $this->actingAsUser($this->ownerA);

        $this->postJson('/api/v1/users', [
            'name' => 'Own Branch User',
            'phone' => '9777000012',
            'password' => 'password123',
            'branch_id' => $this->branchA->id,
            'roles' => ['manager'],
        ])->assertStatus(201);

        $this->assertDatabaseHas('users', ['phone' => '9777000012', 'branch_id' => $this->branchA->id]);
    }

    #[Test]
    public function business_owner_cannot_switch_to_other_business_branch()
    {
        $this->actingAsUser($this->ownerA);

        $this->postJson('/api/v1/branches/switch', [
            'branch_id' => $this->branchB->id,
        ])->assertStatus(403);
    }

    #[Test]
    public function manager_deliveries_report_is_confined_to_own_branch()
    {
        $deliveryA = $this->createDeliveredDelivery($this->customerA);
        $deliveryB = $this->createDeliveredDelivery($this->customerB);

        $this->actingAsUser($this->managerA);

        $response = $this->getJson('/api/v1/reports/deliveries');

        $response->assertStatus(200);
        $ids = collect($response->json('data.deliveries'))->pluck('id');

        $this->assertTrue($ids->contains($deliveryA->id));
        $this->assertFalse($ids->contains($deliveryB->id));
    }

    #[Test]
    public function manager_deliveries_report_rejects_foreign_branch_param()
    {
        $this->createDeliveredDelivery($this->customerA);

        $this->actingAsUser($this->managerA);

        $this->getJson('/api/v1/reports/deliveries?branch_id='.$this->branchB->id)
            ->assertStatus(403);
    }

    #[Test]
    public function business_owner_deliveries_report_is_confined_to_own_business()
    {
        $deliveryA = $this->createDeliveredDelivery($this->customerA);
        $deliveryB = $this->createDeliveredDelivery($this->customerB);

        $this->actingAsUser($this->ownerA);

        $response = $this->getJson('/api/v1/reports/deliveries');

        $response->assertStatus(200);
        $ids = collect($response->json('data.deliveries'))->pluck('id');

        $this->assertTrue($ids->contains($deliveryA->id));
        $this->assertFalse($ids->contains($deliveryB->id));
    }
}
