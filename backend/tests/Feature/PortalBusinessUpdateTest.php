<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regression tests for the portal business update endpoint
 * (PUT /api/v1/portal/businesses/{business}):
 * - portal owner can update business fields (incl. subscription_status / is_active)
 * - business_code is immutable through update
 * - invalid enum values are rejected with 422
 * - non-portal users are forbidden (403)
 * - unauthenticated requests are rejected (401)
 */
#[Group('portal-business')]
class PortalBusinessUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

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

    private function createBusinessOwner(Business $business): User
    {
        $owner = User::factory()->create([
            'name' => 'Business Owner Test',
            'business_id' => $business->id,
            'branch_id' => null,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'business_owner',
            'created_at' => now(),
        ]);

        return $owner;
    }

    #[Test]
    public function portal_owner_can_update_business_fields(): void
    {
        $this->actingAs($this->createPortalOwner());

        $business = Business::factory()->create([
            'subscription_status' => 'trial',
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/v1/portal/businesses/{$business->id}", [
            'business_name' => 'Updated Dairy Co',
            'contact_person' => 'New Contact',
            'email' => 'updated@example.com',
            'phone' => '9876500000',
            'address' => 'New Address Line',
            'business_type' => 'milk_delivery',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => false,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $business->refresh();

        $this->assertSame('Updated Dairy Co', $business->business_name);
        $this->assertSame('New Contact', $business->contact_person);
        $this->assertSame('updated@example.com', $business->email);
        $this->assertSame('9876500000', $business->phone);
        $this->assertSame('New Address Line', $business->address);
        $this->assertSame('milk_delivery', $business->business_type);
        $this->assertSame('premium', $business->subscription_plan);
        $this->assertSame('active', $business->subscription_status);
        $this->assertFalse($business->is_active);
    }

    #[Test]
    public function business_code_cannot_be_changed_via_update(): void
    {
        $this->actingAs($this->createPortalOwner());

        $business = Business::factory()->create([
            'business_code' => 'BUSIMMUT1',
        ]);

        $response = $this->putJson("/api/v1/portal/businesses/{$business->id}", [
            'business_name' => 'Renamed Co',
            'business_code' => 'BUSHACKED',
        ]);

        $response->assertOk();

        $business->refresh();

        $this->assertSame('Renamed Co', $business->business_name);
        $this->assertSame('BUSIMMUT1', $business->business_code);
    }

    #[Test]
    public function update_rejects_invalid_subscription_status(): void
    {
        $this->actingAs($this->createPortalOwner());

        $business = Business::factory()->create();

        $response = $this->putJson("/api/v1/portal/businesses/{$business->id}", [
            'subscription_status' => 'discontinued',
        ]);

        $response->assertStatus(422);

        $business->refresh();

        $this->assertNotSame('discontinued', $business->subscription_status);
    }

    #[Test]
    public function update_rejects_invalid_business_type(): void
    {
        $this->actingAs($this->createPortalOwner());

        $business = Business::factory()->create();

        $response = $this->putJson("/api/v1/portal/businesses/{$business->id}", [
            'business_type' => 'space_station',
        ]);

        $response->assertStatus(422);

        $business->refresh();

        $this->assertNotSame('space_station', $business->business_type);
    }

    #[Test]
    public function non_portal_owner_is_forbidden_from_updating_business(): void
    {
        $business = Business::factory()->create();
        $this->actingAs($this->createBusinessOwner($business));

        $response = $this->putJson("/api/v1/portal/businesses/{$business->id}", [
            'business_name' => 'Forbidden Rename',
        ]);

        $response->assertStatus(403);

        $business->refresh();

        $this->assertNotSame('Forbidden Rename', $business->business_name);
    }

    #[Test]
    public function update_requires_authentication(): void
    {
        $business = Business::factory()->create();

        $response = $this->putJson("/api/v1/portal/businesses/{$business->id}", [
            'business_name' => 'Anonymous Rename',
        ]);

        $response->assertStatus(401);

        $business->refresh();

        $this->assertNotSame('Anonymous Rename', $business->business_name);
    }
}
