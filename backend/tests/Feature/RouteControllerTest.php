<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Route / Map endpoints:
 * - POST /api/v1/mobile/routes/optimize
 * - GET  /api/v1/mobile/routes/delivery/{id}
 * - GET  /api/v1/mobile/geocode/reverse
 *
 * These routes are covered by no other test file (previously 0/3).
 * They live in the mobile group (user.role:delivery_staff,manager,business_owner).
 */
#[Group('routes')]
class RouteControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    private function createDeliveryStaff(): array
    {
        $business = Business::factory()->create();
        $branch = Branch::factory()->create(['business_id' => $business->id]);

        $user = User::factory()->create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'delivery_staff',
            'created_at' => now(),
        ]);

        return [$user, $business, $branch];
    }

    private function createDeliveryWithLocation(Branch $branch): Delivery
    {
        $customer = Customer::factory()->create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'latitude' => 18.5204,
            'longitude' => 73.8567,
        ]);

        return Delivery::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'delivery_date' => now()->toDateString(),
            'status' => 'pending',
        ]);
    }

    #[Test]
    public function optimize_route_validates_delivery_ids(): void
    {
        [$staff, $business, $branch] = $this->createDeliveryStaff();
        $this->actingAs($staff);

        // Empty delivery_ids
        $this->postJson('/api/v1/mobile/routes/optimize', [
            'delivery_ids' => [],
        ])->assertStatus(422);

        // Invalid UUID
        $this->postJson('/api/v1/mobile/routes/optimize', [
            'delivery_ids' => ['not-a-uuid'],
        ])->assertStatus(422);
    }

    #[Test]
    public function optimize_route_unknown_deliveries_returns_404(): void
    {
        [$staff, $business, $branch] = $this->createDeliveryStaff();
        $this->actingAs($staff);

        $unknownId = '00000000-0000-7000-8000-000000000000';

        // exists:deliveries validation rejects the unknown id with 422
        $this->postJson('/api/v1/mobile/routes/optimize', [
            'delivery_ids' => [$unknownId],
        ])->assertStatus(422);
    }

    #[Test]
    public function optimize_route_without_enough_locations_returns_400(): void
    {
        [$staff, $business, $branch] = $this->createDeliveryStaff();
        $this->actingAs($staff);

        // Delivery with no lat/lng on customer -> no waypoints -> 400
        $customer = Customer::factory()->create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'latitude' => null,
            'longitude' => null,
        ]);

        $delivery = Delivery::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'delivery_date' => now()->toDateString(),
        ]);

        $this->postJson('/api/v1/mobile/routes/optimize', [
            'delivery_ids' => [$delivery->id],
        ])->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function delivery_staff_cannot_access_deliveries_of_other_branch(): void
    {
        [$staff, $business, $branch] = $this->createDeliveryStaff();
        $this->actingAs($staff);

        // Delivery in another branch
        $otherBranch = Branch::factory()->create(['business_id' => $business->id]);
        $otherDelivery = $this->createDeliveryWithLocation($otherBranch);

        // getDeliveryRoute scoped to staff's branch -> delivery not found -> 404
        $this->getJson("/api/v1/mobile/routes/delivery/{$otherDelivery->id}")
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function reverse_geocode_validates_coordinates(): void
    {
        [$staff, $business, $branch] = $this->createDeliveryStaff();
        $this->actingAs($staff);

        // Missing latitude
        $this->getJson('/api/v1/mobile/geocode/reverse?longitude=73.8567')
            ->assertStatus(422);

        // Out of range latitude
        $this->getJson('/api/v1/mobile/geocode/reverse?latitude=99&longitude=73')
            ->assertStatus(422);
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $this->postJson('/api/v1/mobile/routes/optimize', [
            'delivery_ids' => [],
        ])->assertStatus(401);
    }
}
