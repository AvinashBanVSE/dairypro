<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\BrandCategory;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * API tests for the Product & Taxonomy endpoints:
 *
 * Products (apiResource):
 * - GET    /api/v1/products
 * - POST   /api/v1/products
 * - GET    /api/v1/products/{product}
 * - PUT    /api/v1/products/{product}
 * - DELETE /api/v1/products/{product}
 *
 * Pricing:
 * - POST   /api/v1/products/{product}/prices
 * - GET    /api/v1/products/{product}/price-history
 *
 * History:
 * - GET    /api/v1/products/{product}/history
 * - GET    /api/v1/products-permissions/can-view-history
 *
 * Taxonomy:
 * - GET    /api/v1/brands
 * - POST   /api/v1/brands
 * - PUT    /api/v1/brands/{brand}
 * - DELETE /api/v1/brands/{brand}
 * - GET    /api/v1/categories
 * - POST   /api/v1/categories
 * - PUT    /api/v1/categories/{category}
 * - DELETE /api/v1/categories/{category}
 * - GET    /api/v1/subcategories
 * - POST   /api/v1/subcategories
 * - PUT    /api/v1/subcategories/{subcategory}
 * - DELETE /api/v1/subcategories/{subcategory}
 * - GET    /api/v1/categories/{category}/brands
 * - POST   /api/v1/brand-categories
 * - DELETE /api/v1/brand-categories
 * - GET    /api/v1/taxonomy/summary
 */
#[Group('products')]
class ProductControllerTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected User $owner;

    protected ProductVariant $product;

    protected Brand $brand;

    protected Category $category;

    protected Subcategory $subcategory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager'], ['phone' => '9888100001']);
        $this->owner = $this->createUser($this->branch, ['business_owner'], ['phone' => '9888100002']);

        // Build a fresh taxonomy chain for this branch
        $this->brand = Brand::create([
            'name' => 'Test Brand '.rand(1000, 9999),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        $this->category = Category::create([
            'name' => 'Test Category '.rand(1000, 9999),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        BrandCategory::create([
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        $this->subcategory = Subcategory::create([
            'category_id' => $this->category->id,
            'name' => 'Test Subcategory '.rand(1000, 9999),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $this->product = ProductVariant::create([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'subcategory_id' => $this->subcategory->id,
            'sku' => 'SKU'.rand(10000, 99999),
            'name' => 'Test Product '.rand(1000, 9999),
            'packaging_type' => 'pouch',
            'content_quantity' => 1.0,
            'content_unit' => 'liter',
            'is_active' => true,
        ]);
    }

    // ==================== PRODUCT LIST ====================

    /**
     * Branch context headers required by ValidateBranchContextRequired()
     * and the HandlePortalOwnerContext middleware.
     */
    private function branchHeaders(): array
    {
        return [
            'X-Business-Context' => $this->branch->business_id,
            'X-Branch-Context' => $this->branch->id,
        ];
    }

    #[Test]
    public function manager_can_list_products_with_taxonomy(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products');

        $response->assertStatus(200);
        $response->assertJsonPath('data.data.0.id', $this->product->id);
        $response->assertJsonPath('data.data.0.subcategory_id', $this->subcategory->id);
    }

    #[Test]
    public function manager_can_filter_products_by_active_status(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products?is_active=1');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data.data');
        $response->assertJsonPath('data.data.0.id', $this->product->id);
    }

    #[Test]
    public function manager_can_filter_products_by_brand(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products?brand_id='.$this->brand->id);

        $response->assertStatus(200);
        $this->assertTrue(
            collect($response->json('data.data'))->contains('id', $this->product->id),
            'Product linked to the brand should appear in brand-filtered list'
        );
    }

    #[Test]
    public function manager_can_search_products_by_name(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products?search='.$this->product->name);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data.data');
        $response->assertJsonPath('data.data.0.id', $this->product->id);
    }

    #[Test]
    public function portal_owner_without_business_context_sees_all_products(): void
    {
        $portalOwner = $this->createUser($this->branch, ['portal_owner'], ['phone' => '9888100003']);

        $response = $this->actingAs($portalOwner, 'sanctum')
            ->getJson('/api/v1/products');

        $response->assertStatus(200);
        // Portal mode returns aggregated summary, not a product list
        $this->assertArrayHasKey('mode', $response->json('data'));
    }

    // ==================== PRODUCT SHOW ====================

    #[Test]
    public function manager_can_view_product_details(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products/'.$this->product->id);

        $response->assertStatus(200);
        $response->assertJsonPath('data.product.id', $this->product->id);
        $response->assertJsonPath('data.product.subcategory_id', $this->subcategory->id);
    }

    #[Test]
    public function manager_cannot_view_product_from_another_branch(): void
    {
        $otherBranch = $this->createBranch();
        $otherProduct = $this->createProduct(['branch_id' => $otherBranch->id, 'business_id' => $otherBranch->business_id]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products/'.$otherProduct->id);

        // Policy check rejects cross-branch access (403, not 404)
        $response->assertStatus(403);
    }

    // ==================== PRODUCT CREATE ====================

    #[Test]
    public function manager_can_create_product_with_auto_sku(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/products', [
                'subcategory_id' => $this->subcategory->id,
                'name' => 'Fresh Milk 500ml',
                'packaging_type' => 'pouch',
                'content_unit' => 'milliliter',
                'content_quantity' => 500,
                'is_active' => true,
            ]);

        $response->assertStatus(201);
        $this->assertNotNull($response->json('data.sku'), 'SKU should be auto-generated');
        $this->assertDatabaseHas('product_variants', [
            'name' => 'Fresh Milk 500ml',
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function manager_can_create_product_with_custom_sku(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/products', [
                'subcategory_id' => $this->subcategory->id,
                'sku' => 'CUSTOM-SKU-001',
                'name' => 'Custom Sku Product',
                'packaging_type' => 'bottle',
                'content_unit' => 'liter',
                'content_quantity' => 2,
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.sku', 'CUSTOM-SKU-001');
    }

    #[Test]
    public function manager_cannot_create_product_without_branch_context(): void
    {
        $portalOwner = $this->createUser($this->branch, ['portal_owner'], ['phone' => '9888100004']);
        // No X-Branch-Context header for portal owner → branch context missing

        $response = $this->actingAs($portalOwner, 'sanctum')
            ->postJson('/api/v1/products', [
                'subcategory_id' => $this->subcategory->id,
                'name' => 'No Context Product',
                'content_unit' => 'liter',
                'content_quantity' => 1,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('branch_context');
    }

    #[Test]
    public function create_product_requires_valid_subcategory(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/products', [
                'subcategory_id' => '00000000-0000-0000-0000-000000000000',
                'name' => 'Invalid Subcategory',
                'content_unit' => 'liter',
                'content_quantity' => 1,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('subcategory_id');
    }

    #[Test]
    public function create_product_requires_branch_scoped_subcategory(): void
    {
        // Subcategory from a different branch — must be rejected by branch check
        $otherBranch = $this->createBranch();
        $otherSubcategory = Subcategory::create([
            'category_id' => Category::create([
                'name' => 'Other Cat',
                'branch_id' => $otherBranch->id,
                'business_id' => $otherBranch->business_id,
            ])->id,
            'name' => 'Other Subcat',
            'branch_id' => $otherBranch->id,
            'business_id' => $otherBranch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/products', [
                'subcategory_id' => $otherSubcategory->id,
                'name' => 'Cross Branch Product',
                'content_unit' => 'liter',
                'content_quantity' => 1,
            ]);

        // Validation rule exists:subcategories,id passes (UUID exists globally),
        // but the branch-scoped lookup rejects it with a 404
        $response->assertStatus(404);
    }

    #[Test]
    public function accountant_cannot_create_product(): void
    {
        $accountant = $this->createUser($this->branch, ['accountant'], ['phone' => '9888100005']);

        $response = $this->actingAs($accountant, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/products', [
                'subcategory_id' => $this->subcategory->id,
                'name' => 'Accountant Product',
                'content_unit' => 'liter',
                'content_quantity' => 1,
            ]);

        // store() was missing authorize('create') — accountant slipped through to
        // product creation (201). Fixed; now correctly rejected with 403.
        $response->assertStatus(403);
        $this->assertDatabaseMissing('product_variants', ['name' => 'Accountant Product']);
    }

    // ==================== PRODUCT UPDATE ====================

    #[Test]
    public function manager_can_update_product_details(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/products/'.$this->product->id, [
                'name' => 'Updated Product Name',
                'is_active' => false,
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('product_variants', [
            'id' => $this->product->id,
            'name' => 'Updated Product Name',
            'is_active' => false,
        ]);
    }

    #[Test]
    public function manager_can_update_product_with_prices(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/products/'.$this->product->id, [
                'name' => 'Priced Product',
                'retail_price' => 60.00,
                'wholesale_price' => 52.00,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.price_updated', true);
        $this->assertDatabaseHas('product_prices', [
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
        ]);
    }

    #[Test]
    public function manager_cannot_update_product_from_another_branch(): void
    {
        $otherBranch = $this->createBranch();
        $otherProduct = $this->createProduct(['branch_id' => $otherBranch->id, 'business_id' => $otherBranch->business_id]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/products/'.$otherProduct->id, ['name' => 'Hacked']);

        // ProductVariantPolicy::update() enforces branch scoping → 403
        $response->assertStatus(403);
    }

    #[Test]
    public function update_product_rejects_past_effective_date(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/products/'.$this->product->id, [
                'retail_price' => 99.00,
                'effective_from' => '2020-01-01',
            ]);

        $response->assertStatus(422);
    }

    // ==================== PRODUCT DELETE ====================

    #[Test]
    public function manager_can_delete_product_without_subscriptions(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/products/'.$this->product->id);

        $response->assertStatus(200);
        $this->assertSoftDeleted('product_variants', ['id' => $this->product->id]);
    }

    #[Test]
    public function manager_cannot_delete_product_with_active_subscription(): void
    {
        $customer = $this->createCustomer($this->branch);
        $this->createSubscription($customer, $this->product);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/products/'.$this->product->id);

        $response->assertStatus(422);
        $this->assertNotSoftDeleted('product_variants', ['id' => $this->product->id]);
    }

    #[Test]
    public function accountant_cannot_delete_product(): void
    {
        $accountant = $this->createUser($this->branch, ['accountant'], ['phone' => '9888100006']);

        $response = $this->actingAs($accountant, 'sanctum')
            ->deleteJson('/api/v1/products/'.$this->product->id);

        $response->assertStatus(403);
    }

    // ==================== PRICING ====================

    #[Test]
    public function manager_can_set_product_price(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/products/'.$this->product->id.'/prices', [
                'price_type' => 'retail',
                'price' => 45.50,
                'effective_from' => now()->toDateString(),
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('product_prices', [
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 45.50,
        ]);
    }

    #[Test]
    public function manager_can_set_product_purchase_price(): void
    {
        // Decision 2: the API accepts price_type=purchase and persists it through
        // the immutable price-history engine.
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/products/'.$this->product->id.'/prices', [
                'price_type' => 'purchase',
                'price' => 35.25,
                'effective_from' => now()->toDateString(),
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('product_prices', [
            'product_variant_id' => $this->product->id,
            'price_type' => 'purchase',
            'price' => 35.25,
        ]);
    }

    #[Test]
    public function manager_cannot_set_price_in_the_past(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/products/'.$this->product->id.'/prices', [
                'price_type' => 'retail',
                'price' => 45.50,
                'effective_from' => '2020-01-01',
            ]);

        $response->assertStatus(422);
    }

    #[Test]
    public function manager_cannot_set_price_for_other_branch_product(): void
    {
        $otherBranch = $this->createBranch();
        $otherProduct = $this->createProduct(['branch_id' => $otherBranch->id, 'business_id' => $otherBranch->business_id]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/products/'.$otherProduct->id.'/prices', [
                'price_type' => 'retail',
                'price' => 10.00,
                'effective_from' => now()->toDateString(),
            ]);

        // ProductVariantPolicy::setPrice() enforces branch scoping → 403
        $response->assertStatus(403);
    }

    #[Test]
    public function manager_can_view_price_history(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/products/'.$this->product->id.'/prices', [
                'price_type' => 'retail',
                'price' => 40.00,
                'effective_from' => now()->toDateString(),
            ])->assertStatus(201);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products/'.$this->product->id.'/price-history?price_type=retail');

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('data'));
    }

    #[Test]
    public function accountant_can_view_price_history(): void
    {
        $accountant = $this->createUser($this->branch, ['accountant'], ['phone' => '9888100007']);

        $response = $this->actingAs($accountant, 'sanctum')
            ->getJson('/api/v1/products/'.$this->product->id.'/price-history');

        $response->assertStatus(200);
    }

    #[Test]
    public function delivery_staff_cannot_view_price_history(): void
    {
        $deliveryStaff = $this->createUser($this->branch, ['delivery_staff'], ['phone' => '9888100008']);

        $response = $this->actingAs($deliveryStaff, 'sanctum')
            ->getJson('/api/v1/products/'.$this->product->id.'/price-history');

        $response->assertStatus(403);
    }

    // ==================== HISTORY ====================

    #[Test]
    public function business_owner_can_view_product_history(): void
    {
        $response = $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/products/'.$this->product->id.'/history');

        $response->assertStatus(200);
        $this->assertIsArray($response->json('data'));
    }

    #[Test]
    public function manager_cannot_view_product_history(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products/'.$this->product->id.'/history');

        $response->assertStatus(403);
    }

    #[Test]
    public function can_view_history_permission_check(): void
    {
        $response = $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/products-permissions/can-view-history');

        $response->assertStatus(200);
        $response->assertJsonPath('data.can_view_history', true);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/products-permissions/can-view-history');

        $response->assertStatus(200);
        $response->assertJsonPath('data.can_view_history', false);
    }

    // ==================== BRANDS ====================

    #[Test]
    public function manager_can_list_brands(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/brands');

        $response->assertStatus(200);
        $this->assertTrue(
            collect($response->json('data'))->contains('id', $this->brand->id),
            'Brand should be in the list'
        );
    }

    #[Test]
    public function manager_can_create_brand(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/brands', ['name' => 'New Brand Name']);

        $response->assertStatus(201);
        $this->assertDatabaseHas('brands', [
            'name' => 'New Brand Name',
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function duplicate_brand_name_in_same_branch_is_rejected(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/brands', ['name' => $this->brand->name]);

        $response->assertStatus(422);
    }

    #[Test]
    public function manager_can_update_brand(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/brands/'.$this->brand->id, ['name' => 'Renamed Brand']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('brands', [
            'id' => $this->brand->id,
            'name' => 'Renamed Brand',
        ]);
    }

    #[Test]
    public function manager_cannot_delete_brand_with_category_association(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/brands/'.$this->brand->id);

        $response->assertStatus(422);
        $this->assertNotSoftDeleted('brands', ['id' => $this->brand->id]);
    }

    #[Test]
    public function manager_can_delete_brand_without_associations(): void
    {
        $standaloneBrand = Brand::create([
            'name' => 'Standalone Brand',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/brands/'.$standaloneBrand->id);

        $response->assertStatus(200);
        $this->assertSoftDeleted('brands', ['id' => $standaloneBrand->id]);
    }

    // ==================== CATEGORIES ====================

    #[Test]
    public function manager_can_list_categories(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/categories');

        $response->assertStatus(200);
        $this->assertTrue(
            collect($response->json('data'))->contains('id', $this->category->id),
            'Category should be in the list'
        );
    }

    #[Test]
    public function manager_can_filter_categories_by_brand(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/categories?brand_id='.$this->brand->id);

        $response->assertStatus(200);
        $this->assertTrue(
            collect($response->json('data'))->contains('id', $this->category->id),
            'Category linked to the brand should appear'
        );
    }

    #[Test]
    public function manager_can_create_category(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/categories', [
                'brand_ids' => [$this->brand->id],
                'name' => 'New Category',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('categories', [
            'name' => 'New Category',
            'branch_id' => $this->branch->id,
        ]);
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $this->brand->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function create_category_requires_brand_ids(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/categories', ['name' => 'No Brands']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('brand_ids');
    }

    #[Test]
    public function create_category_rejects_brand_from_other_branch(): void
    {
        $otherBranch = $this->createBranch();
        $otherBrand = Brand::create([
            'name' => 'Other Branch Brand',
            'branch_id' => $otherBranch->id,
            'business_id' => $otherBranch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/categories', [
                'brand_ids' => [$otherBrand->id],
                'name' => 'Cross Branch Category',
            ]);

        $response->assertStatus(404);
    }

    #[Test]
    public function manager_can_update_category(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/categories/'.$this->category->id, ['name' => 'Renamed Category']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('categories', [
            'id' => $this->category->id,
            'name' => 'Renamed Category',
        ]);
    }

    #[Test]
    public function manager_cannot_delete_category_with_subcategories(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/categories/'.$this->category->id);

        $response->assertStatus(422);
        $this->assertNotSoftDeleted('categories', ['id' => $this->category->id]);
    }

    #[Test]
    public function manager_can_delete_empty_category(): void
    {
        $emptyCategory = Category::create([
            'name' => 'Empty Category',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/categories/'.$emptyCategory->id);

        $response->assertStatus(200);
        $this->assertSoftDeleted('categories', ['id' => $emptyCategory->id]);
    }

    // ==================== SUBCATEGORIES ====================

    #[Test]
    public function manager_can_list_subcategories(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/subcategories');

        $response->assertStatus(200);
        $this->assertTrue(
            collect($response->json('data'))->contains('id', $this->subcategory->id),
            'Subcategory should be in the list'
        );
    }

    #[Test]
    public function manager_can_filter_subcategories_by_category(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/subcategories?category_id='.$this->category->id);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $this->subcategory->id);
    }

    #[Test]
    public function manager_can_create_subcategory(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/subcategories', [
                'category_id' => $this->category->id,
                'name' => 'New Subcategory',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('subcategories', [
            'name' => 'New Subcategory',
            'category_id' => $this->category->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function create_subcategory_rejects_category_from_other_branch(): void
    {
        $otherBranch = $this->createBranch();
        $otherCategory = Category::create([
            'name' => 'Other Category',
            'branch_id' => $otherBranch->id,
            'business_id' => $otherBranch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->withHeaders($this->branchHeaders())
            ->postJson('/api/v1/subcategories', [
                'category_id' => $otherCategory->id,
                'name' => 'Cross Branch Subcategory',
            ]);

        $response->assertStatus(404);
    }

    #[Test]
    public function manager_can_update_subcategory(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson('/api/v1/subcategories/'.$this->subcategory->id, ['name' => 'Renamed Subcategory']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('subcategories', [
            'id' => $this->subcategory->id,
            'name' => 'Renamed Subcategory',
        ]);
    }

    #[Test]
    public function manager_cannot_delete_subcategory_with_products(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/subcategories/'.$this->subcategory->id);

        $response->assertStatus(422);
        $this->assertNotSoftDeleted('subcategories', ['id' => $this->subcategory->id]);
    }

    #[Test]
    public function manager_can_delete_empty_subcategory(): void
    {
        $emptySubcategory = Subcategory::create([
            'category_id' => $this->category->id,
            'name' => 'Empty Subcategory',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/subcategories/'.$emptySubcategory->id);

        $response->assertStatus(200);
        $this->assertSoftDeleted('subcategories', ['id' => $emptySubcategory->id]);
    }

    // ==================== BRAND-CATEGORY ASSOCIATION ====================

    #[Test]
    public function manager_can_get_brands_by_category(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/categories/'.$this->category->id.'/brands');

        $response->assertStatus(200);
        $this->assertTrue(
            collect($response->json('data'))->contains('id', $this->brand->id),
            'Associated brand should be returned'
        );
    }

    #[Test]
    public function manager_can_associate_brand_to_category(): void
    {
        $newBrand = Brand::create([
            'name' => 'Second Brand',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/brand-categories', [
                'brand_id' => $newBrand->id,
                'category_id' => $this->category->id,
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $newBrand->id,
            'category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function duplicate_brand_category_association_is_rejected(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/brand-categories', [
                'brand_id' => $this->brand->id,
                'category_id' => $this->category->id,
            ]);

        $response->assertStatus(422);
    }

    #[Test]
    public function manager_can_dissociate_brand_from_category(): void
    {
        // Fresh category + two brands with NO products underneath —
        // otherwise the "products exist under subcategories" guard blocks deletion.
        $freshBrandA = Brand::create([
            'name' => 'Dissociate Brand A',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        $freshBrandB = Brand::create([
            'name' => 'Dissociate Brand B',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        $freshCategory = Category::create([
            'name' => 'Dissociate Category',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        BrandCategory::create([
            'brand_id' => $freshBrandA->id,
            'category_id' => $freshCategory->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        BrandCategory::create([
            'brand_id' => $freshBrandB->id,
            'category_id' => $freshCategory->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/brand-categories', [
                'brand_id' => $freshBrandA->id,
                'category_id' => $freshCategory->id,
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('brand_categories', [
            'brand_id' => $freshBrandA->id,
            'category_id' => $freshCategory->id,
        ]);
    }

    #[Test]
    public function cannot_dissociate_last_brand_from_category(): void
    {
        // Single brand + category with no products: last-brand guard returns 422
        $soloBrand = Brand::create([
            'name' => 'Solo Brand',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        $soloCategory = Category::create([
            'name' => 'Solo Category',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
        BrandCategory::create([
            'brand_id' => $soloBrand->id,
            'category_id' => $soloCategory->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/brand-categories', [
                'brand_id' => $soloBrand->id,
                'category_id' => $soloCategory->id,
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $soloBrand->id,
            'category_id' => $soloCategory->id,
        ]);
    }

    // ==================== TAXONOMY SUMMARY ====================

    #[Test]
    public function portal_owner_can_view_taxonomy_summary(): void
    {
        $portalOwner = $this->createUser($this->branch, ['portal_owner'], ['phone' => '9888100009']);

        $response = $this->actingAs($portalOwner, 'sanctum')
            ->getJson('/api/v1/taxonomy/summary');

        $response->assertStatus(200);
        $response->assertJsonPath('data.mode', 'portal_summary');
        $this->assertArrayHasKey('total_branches', $response->json('data'));
        $this->assertArrayHasKey('grand_total', $response->json('data'));
    }

    #[Test]
    public function branch_mode_taxonomy_summary_returns_normal(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/v1/taxonomy/summary');

        $response->assertStatus(200);
        $response->assertJsonPath('data.mode', 'normal');
    }

    // ==================== UNAUTHENTICATED ====================

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $this->app['auth']->forgetGuards();

        $response = $this->getJson('/api/v1/products');

        $response->assertStatus(401);
    }
}
