<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression: ProductController::store() must resolve business_id from the
 * validated branch context rather than from $request->user()->business_id.
 *
 * Portal owners intentionally carry no business_id on their user row (see
 * migration 2025_10_16_000007), so writing that value directly produced
 * SQLSTATE[23502] on the NOT NULL business_id column. The fix resolves the
 * tenant key from the selected branch, which is always available and always
 * validated by the branch context middleware.
 */
class ProductCreationContextTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Business $business;

    protected Branch $branch;

    protected Branch $branchOther;

    protected User $portalOwner;

    protected User $businessOwner;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->business = Business::create([
            'business_name' => 'Portal Product Co',
            'contact_person' => 'Owner',
            'email' => 'portal-product@example.com',
            'phone' => '8899'.rand(1000, 9999),
            'business_code' => 'PCT'.rand(100, 999),
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);
        $this->assertNotNull($this->business->id);

        $this->branch = $this->createBranch(['business_id' => $this->business->id]);
        $this->branchOther = $this->createBranch(['business_id' => $this->business->id]);

        $this->portalOwner = $this->createUser($this->branch, ['owner'], [
            'branch_id' => null,
            'business_id' => null,
            'name' => 'Portal Owner (no tenant)',
        ]);
        $this->businessOwner = $this->createUser($this->branch, ['business_owner']);

        $seed = $this->createProduct([
            'branch_id' => $this->branch->id,
            'business_id' => $this->business->id,
            'sku' => 'SEED-PORTAL-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT),
        ]);
        $this->payload = [
            'subcategory_id' => $seed->subcategory_id,
            'sku' => 'SKU-PORTAL-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT),
            'name' => 'Portal Created Product',
            'content_unit' => 'liter',
            'content_quantity' => 1.0,
        ];
    }

    #[Test]
    public function portal_owner_can_create_a_product_with_a_valid_context(): void
    {
        $response = $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->business->id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->postJson('/api/v1/products', $this->payload);

        $response->assertCreated();

        // The persisted tenant keys must match the validated context, not null.
        $this->assertDatabaseHas('product_variants', [
            'sku' => $this->payload['sku'],
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function business_owner_business_id_is_unchanged(): void
    {
        // With the context-aware resolver, business owners resolve their branch
        // through X-Branch-Context; the tenant key still comes from the branch.
        $this->actingAs($this->businessOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->business->id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->postJson('/api/v1/products', $this->payload)
            ->assertCreated();

        $this->assertDatabaseHas('product_variants', [
            'sku' => $this->payload['sku'],
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function portal_owner_cannot_create_a_product_in_a_branch_of_another_business(): void
    {
        $otherBusiness = Business::create([
            'business_name' => 'Foreign Tenant',
            'contact_person' => 'Owner',
            'email' => 'foreign-tenant@example.com',
            'phone' => '8898'.rand(1000, 9999),
            'business_code' => 'FRT'.rand(100, 999),
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);
        $foreignBranch = $this->createBranch(['business_id' => $otherBusiness->id]);

        // Business A selected with business B's branch: the resolver
        // neutralises that branch, so the payload's subcategory is looked up
        // outside the branch the request claims and cannot be found.
        $response = $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->business->id)
            ->withHeader('X-Branch-Context', $foreignBranch->id)
            ->postJson('/api/v1/products', $this->payload);

        $response->assertStatus(404);

        $this->assertDatabaseMissing('product_variants', [
            'sku' => $this->payload['sku'],
        ]);
        $this->assertEquals(0, \App\Models\ProductVariant::where('business_id', $otherBusiness->id)->count());
    }

    #[Test]
    public function portal_owner_cannot_create_a_product_without_a_branch_context(): void
    {
        $response = $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->business->id)
            ->postJson('/api/v1/products', $this->payload);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('product_variants', [
            'sku' => $this->payload['sku'],
        ]);
    }

    #[Test]
    public function portal_owner_cannot_duplicate_a_sku_within_a_branch(): void
    {
        $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->business->id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->postJson('/api/v1/products', $this->payload)
            ->assertCreated();

        // Same SKU, same branch: the uniqueness rule must still fire once the
        // branch scope is resolved correctly for a portal owner.
        $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->business->id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->postJson('/api/v1/products', $this->payload)
            ->assertStatus(422);
    }
}
