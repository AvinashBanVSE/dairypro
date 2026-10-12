<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression: taxonomy creation (brand/category/subcategory) must be authorized
 * for business owners through the API.
 *
 * Previously TaxonomyPolicy was mapped only under an unresolvable Brand class
 * (missing `use App\Models\Brand` import in AuthServiceProvider) and Category/
 * Subcategory were not mapped at all, so every taxonomy creation returned 403
 * "This action is unauthorized".
 */
class TaxonomyAuthorizationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $businessOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->businessOwner = $this->createUser($this->branch, ['business_owner']);

        $this->withHeader('X-Business-Context', $this->branch->business_id);
        $this->withHeader('X-Branch-Context', $this->branch->id);
    }

    #[Test]
    public function business_owner_can_create_brand_via_api(): void
    {
        $response = $this->actingAs($this->businessOwner, 'sanctum')
            ->postJson('/api/v1/brands', ['name' => 'Regression Brand']);

        $response->assertStatus(201);
        $this->assertDatabaseHas('brands', [
            'name' => 'Regression Brand',
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function business_owner_can_create_category_via_api(): void
    {
        $brand = Brand::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Regression Brand 2',
        ]);

        $response = $this->actingAs($this->businessOwner, 'sanctum')
            ->postJson('/api/v1/categories', [
                'brand_ids' => [$brand->id],
                'name' => 'Regression Category',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('categories', [
            'name' => 'Regression Category',
            'branch_id' => $this->branch->id,
        ]);
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $brand->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    #[Test]
    public function business_owner_can_create_subcategory_via_api(): void
    {
        $brand = Brand::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Regression Brand 3',
        ]);

        // Create a category and read its id from the API response
        $categoryResponse = $this->actingAs($this->businessOwner, 'sanctum')
            ->postJson('/api/v1/categories', [
                'brand_ids' => [$brand->id],
                'name' => 'Regression Category 2',
            ]);
        $categoryResponse->assertStatus(201);
        $categoryId = $categoryResponse->json('data.id');

        $response = $this->actingAs($this->businessOwner, 'sanctum')
            ->postJson('/api/v1/subcategories', [
                'category_id' => $categoryId,
                'name' => 'Regression Subcategory',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('subcategories', [
            'name' => 'Regression Subcategory',
            'category_id' => $categoryId,
            'branch_id' => $this->branch->id,
        ]);
    }
}
