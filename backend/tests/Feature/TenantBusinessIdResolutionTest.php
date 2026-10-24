<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for tenant-key (business_id) resolution on branch-scoped writes.
 *
 * The seeded portal owner (migration 2025_10_16_000007) intentionally carries
 * business_id = null, and EnforceBusinessBinding skips portal owners without
 * setting portal_business_context. Several store() actions resolved the tenant
 * key from `$user->business_id`, writing NULL into NOT NULL columns (a 500) or
 * producing rows invisible to every tenant-scoped query.
 *
 * The correct source is the selected branch, whose business is authoritative.
 * These tests run through the real HTTP middleware stack, so any reintroduction
 * of a `$user->business_id` read fails here.
 */
#[Group('tenant-key')]
class TenantBusinessIdResolutionTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected \App\Models\Branch $branch;

    protected User $portalOwner;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $business = Business::create([
            'business_name' => 'Tenant Key Business',
            'contact_person' => 'Owner',
            'email' => 'tenant-key@example.com',
            'phone' => '8888000001',
            'business_code' => 'TKB'.rand(100, 999),
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);

        $this->branch = $this->createBranch(['business_id' => $business->id]);

        // Genuine portal owner: no business and no branch on the user row.
        // The legacy 'owner' role maps to portal_owner inside createUser().
        $this->portalOwner = $this->createUser(
            $this->branch,
            ['owner'],
            ['branch_id' => null, 'business_id' => null, 'name' => 'Portal Owner (null business)']
        );

        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->portalOwner);
        $this->createInventory($this->branch, $this->product, 100.0);
    }

    /** Authenticate as the portal owner with explicit business + branch context. */
    private function asPortalOwner(): void
    {
        $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id);
    }

    /** Seed a brand/category pair inside the portal owner's branch. */
    private function seedBrandAndCategory(): array
    {
        return [
            'brand' => Brand::create([
                'business_id' => $this->branch->business_id,
                'branch_id' => $this->branch->id,
                'name' => 'Seed Brand',
            ]),
            'category' => Category::create([
                'business_id' => $this->branch->business_id,
                'branch_id' => $this->branch->id,
                'name' => 'Seed Category',
            ]),
        ];
    }

    // ==================== TAXONOMY ====================

    #[Test]
    public function portal_owner_brand_is_scoped_to_the_selected_branch_business(): void
    {
        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/brands', ['name' => 'Tenant Key Brand']);

        $response->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseHas('brands', [
            'name' => 'Tenant Key Brand',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function portal_owner_category_is_scoped_to_the_selected_branch_business(): void
    {
        // storeCategory requires at least one brand_ids entry, so seed one.
        $brand = Brand::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Category Parent Brand',
        ]);

        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/categories', [
            'name' => 'Tenant Key Category',
            'brand_ids' => [$brand->id],
        ]);

        $response->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseHas('categories', [
            'name' => 'Tenant Key Category',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function portal_owner_subcategory_is_scoped_to_the_selected_branch_business(): void
    {
        ['category' => $category] = $this->seedBrandAndCategory();

        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/subcategories', [
            'category_id' => $category->id,
            'name' => 'Tenant Key Subcategory',
        ]);

        $response->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseHas('subcategories', [
            'name' => 'Tenant Key Subcategory',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function portal_owner_brand_category_junction_is_scoped_to_the_selected_branch_business(): void
    {
        ['brand' => $brand, 'category' => $category] = $this->seedBrandAndCategory();

        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/brand-categories', [
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function portal_owner_can_dissociate_brand_category_in_their_branch(): void
    {
        ['brand' => $brand, 'category' => $category] = $this->seedBrandAndCategory();
        $secondBrand = Brand::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Second Brand',
        ]);

        foreach ([$brand, $secondBrand] as $b) {
            DB::table('brand_categories')->insert([
                'brand_id' => $b->id,
                'category_id' => $category->id,
                'branch_id' => $this->branch->id,
                'business_id' => $this->branch->business_id,
                'created_at' => now(),
            ]);
        }

        $this->asPortalOwner();
        $response = $this->deleteJson('/api/v1/brand-categories', [
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);

        $response->assertOk();
        $this->assertDatabaseMissing('brand_categories', [
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);
    }

    // ==================== TRANSACTIONS (business_id NOT NULL — previously a 500) ====================

    #[Test]
    public function portal_owner_counter_sale_stores_the_branch_business_id(): void
    {
        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => $this->customer->id,
            'items' => [
                ['product_variant_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 60.00],
            ],
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $response->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseHas('counter_sales', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function portal_owner_delivery_stores_the_branch_business_id(): void
    {
        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/deliveries', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 100.00,
            'delivery_date' => now()->addDay()->toDateString(),
            'delivery_slot' => 'morning',
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('deliveries', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function portal_owner_payment_stores_the_branch_business_id(): void
    {
        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 250.00,
            'payment_method' => 'upi',
            'payment_date' => now()->toDateString(),
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('payments', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    // ==================== REGRESSION: check-customer stays POST ====================

    #[Test]
    public function pos_check_customer_accepts_post_with_body_payload(): void
    {
        // The Android client declares this endpoint @POST and sends the phone
        // number in the JSON body; a GET-only route returns 405 for both the
        // app and the callers below.
        $this->asPortalOwner();
        $response = $this->postJson('/api/v1/pos/check-customer', [
            'phone' => $this->customer->phone,
        ]);

        $response->assertOk()->assertJsonPath('data.exists', true);
    }

    // ==================== NON-PORTAL ACTORS ARE UNCHANGED ====================

    #[Test]
    public function non_portal_owner_still_uses_their_own_business_id(): void
    {
        $manager = $this->createUser($this->branch, ['manager']);
        $this->actingAs($manager, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id);

        $response = $this->postJson('/api/v1/brands', ['name' => 'Manager Brand']);

        $response->assertCreated();

        $this->assertDatabaseHas('brands', [
            'name' => 'Manager Brand',
            'business_id' => $manager->business_id,
        ]);
    }
}
