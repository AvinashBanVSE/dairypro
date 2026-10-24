<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\BrandCategory;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression: brand-category association endpoints must be authorized.
 *
 * POST /api/v1/brand-categories and DELETE /api/v1/brand-categories previously
 * had no authorize() call at all, so any authenticated branch-scoped user could
 * mutate the taxonomy association structure. The approved permitted roles are
 * business_owner, manager and portal_owner — the same roles that can create
 * taxonomy items (TaxonomyPolicy::create()).
 *
 * Tenancy is enforced by the handlers: both brand and category are resolved
 * within the selected branch, so a user cannot associate taxonomy nodes that
 * belong to another business.
 */
class TaxonomyAssociationAuthorizationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected Branch $branchB;

    protected User $businessOwner;

    protected User $manager;

    protected User $deliveryStaff;

    protected User $counterStaff;

    protected Brand $brand;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->branchB = $this->createBranch();

        $this->businessOwner = $this->createUser($this->branch, ['business_owner']);
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->deliveryStaff = $this->createUser($this->branch, ['delivery_staff']);
        $this->counterStaff = $this->createUser($this->branch, ['counter_staff']);

        $this->brand = Brand::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Association Brand',
        ]);
        $this->category = Category::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Association Category',
        ]);
    }

    private function associateAs(User $user, ?Branch $branch = null, ?Brand $brand = null, ?Category $category = null)
    {
        $target = $branch ?? $this->branch;

        $this->withHeader('X-Business-Context', $target->business_id);
        $this->withHeader('X-Branch-Context', $target->id);

        return $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/brand-categories', [
                'brand_id' => ($brand ?? $this->brand)->id,
                'category_id' => ($category ?? $this->category)->id,
            ]);
    }

    private function countAssociations(?Branch $branch = null): int
    {
        $target = $branch ?? $this->branch;

        return BrandCategory::where('branch_id', $target->id)->count();
    }

    #[Test]
    public function manager_can_associate_brand_and_category(): void
    {
        $response = $this->associateAs($this->manager);

        $response->assertCreated();
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function business_owner_can_associate_brand_and_category(): void
    {
        $this->associateAs($this->businessOwner)->assertCreated();
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function manager_can_dissociate_brand_and_category(): void
    {
        $secondBrand = Brand::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Second Brand',
        ]);

        $this->associateAs($this->manager);
        $this->associateAs($this->manager, brand: $secondBrand);
        $this->assertEquals(2, $this->countAssociations());

        $this->withHeader('X-Business-Context', $this->branch->business_id);
        $this->withHeader('X-Branch-Context', $this->branch->id);
        $this->actingAs($this->manager, 'sanctum')
            ->deleteJson('/api/v1/brand-categories', [
                'brand_id' => $this->brand->id,
                'category_id' => $this->category->id,
            ])
            ->assertOk();

        $this->assertEquals(1, $this->countAssociations());
        $this->assertDatabaseMissing('brand_categories', [
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function manager_cannot_associate_twice(): void
    {
        $this->associateAs($this->manager)->assertCreated();

        $this->associateAs($this->manager)->assertStatus(422);
        $this->assertEquals(1, $this->countAssociations());
    }

    #[Test]
    public function delivery_staff_cannot_associate(): void
    {
        $response = $this->associateAs($this->deliveryStaff);

        $response->assertStatus(403);
        $this->assertEquals(0, $this->countAssociations());
        $this->assertDatabaseMissing('brand_categories', [
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function counter_staff_cannot_associate(): void
    {
        $response = $this->associateAs($this->counterStaff);

        $response->assertStatus(403);
        $this->assertEquals(0, $this->countAssociations());
    }

    #[Test]
    public function delivery_staff_cannot_dissociate(): void
    {
        $this->associateAs($this->manager);
        $this->assertEquals(1, $this->countAssociations());

        $this->withHeader('X-Business-Context', $this->branch->business_id);
        $this->withHeader('X-Branch-Context', $this->branch->id);
        $response = $this->actingAs($this->deliveryStaff, 'sanctum')
            ->deleteJson('/api/v1/brand-categories', [
                'brand_id' => $this->brand->id,
                'category_id' => $this->category->id,
            ]);

        $response->assertStatus(403);
        $this->assertEquals(1, $this->countAssociations());
        $this->assertDatabaseHas('brand_categories', [
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
        ]);
    }

    #[Test]
    public function manager_cannot_associate_a_foreign_business_payload_in_another_business_branch(): void
    {
        $response = $this->associateAs(
            $this->manager,
            branch: $this->branchB,
            brand: $this->brand,
            category: $this->category,
        );

        // The branch context names another business's branch. The business
        // binding middleware rejects that before the handler runs, and no
        // association is created in either business.
        $response->assertStatus(403);
        $this->assertEquals(0, $this->countAssociations());
        $this->assertEquals(0, $this->countAssociations($this->branchB));
    }
}
