<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression: product creation authorization.
 *
 * ProductVariantPolicy::create() permits portal_owner, business_owner and
 * manager only. Staff roles (delivery_staff, counter_staff) must be denied at
 * the backend and must leave no product records behind.
 */
class ProductCreationAuthorizationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    private User $manager;

    private User $deliveryStaff;

    private User $counterStaff;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();

        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->deliveryStaff = $this->createUser($this->branch, ['delivery_staff']);
        $this->counterStaff = $this->createUser($this->branch, ['counter_staff']);

        $seed = $this->createProduct([
            'sku' => 'SEED-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT),
        ]);

        $this->payload = [
            'subcategory_id' => $seed->subcategory_id,
            'sku' => 'SKU-AUTH-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT),
            'name' => 'Authorized Product',
            'content_unit' => 'liter',
            'content_quantity' => 1.0,
        ];
    }

    private function createProductAs(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->postJson('/api/v1/products', $this->payload);
    }

    #[Test]
    public function manager_can_create_a_product(): void
    {
        $this->createProductAs($this->manager)->assertCreated();

        $this->assertDatabaseHas('product_variants', [
            'sku' => $this->payload['sku'],
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function delivery_staff_cannot_create_a_product(): void
    {
        $this->createProductAs($this->deliveryStaff)->assertStatus(403);
        $this->assertDatabaseMissing('product_variants', [
            'sku' => $this->payload['sku'],
        ]);
    }

    #[Test]
    public function counter_staff_cannot_create_a_product(): void
    {
        $this->createProductAs($this->counterStaff)->assertStatus(403);
        $this->assertDatabaseMissing('product_variants', [
            'sku' => $this->payload['sku'],
        ]);
    }
}
