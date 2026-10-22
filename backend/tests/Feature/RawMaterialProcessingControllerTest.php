<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\RawMaterialProcessing;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Raw Material Processing endpoints:
 * - GET  /api/v1/raw-material-processings (+ filters)
 * - POST /api/v1/raw-material-processings
 * - GET  /api/v1/raw-material-processings/{rawMaterialProcessing}
 * - PUT  /api/v1/raw-material-processings/{rawMaterialProcessing}
 * - DELETE /api/v1/raw-material-processings/{rawMaterialProcessing}
 * - GET  /api/v1/raw-material-processings/statistics
 * - GET  /api/v1/raw-material-processings/conversion-efficiency
 * - GET  /api/v1/raw-material-processings/optimal-rates
 *
 * These routes are covered by no other test file (previously 0/8).
 */
#[Group('raw-material-processing')]
class RawMaterialProcessingControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    private function createUserWithRole(string $role): array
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
            'role' => $role,
            'created_at' => now(),
        ]);

        return [$user, $business, $branch];
    }

    private function createSupplier(Branch $branch): Supplier
    {
        return Supplier::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_code' => 'SUP-'.strtoupper(uniqid()),
            'name' => 'RMP Supplier',
            'contact_person' => 'Contact',
            'phone' => '9876533333',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'credit',
            'is_active' => true,
        ]);
    }

    private function createGoodsReceipt(Branch $branch, Supplier $supplier): GoodsReceipt
    {
        $receipt = GoodsReceipt::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'GRN-'.strtoupper(uniqid()),
            'receipt_date' => now()->toDateString(),
            'status' => 'pending',
            'total_amount' => 2500,
            'notes' => null,
            'received_by' => auth()->id(),
        ]);

        DB::table('goods_receipt_items')->insert([
            'goods_receipt_id' => $receipt->id,
            'raw_material_type' => 'Milk',
            'item_description' => 'Raw Milk',
            'quantity_received' => 100,
            'unit' => 'L',
            'unit_cost' => 25.00,
            'total_cost' => 2500,
        ]);

        return $receipt;
    }

    private function createProcessing(Branch $branch, GoodsReceipt $receipt, ProductVariant $variant, array $attributes = []): RawMaterialProcessing
    {
        $processing = RawMaterialProcessing::create(array_merge([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'goods_receipt_id' => $receipt->id,
            'raw_material_type' => 'Milk',
            'raw_quantity' => 100,
            'raw_unit' => 'L',
            'processing_date' => now()->toDateString(),
            'wastage_quantity' => 5,
            'wastage_percentage' => 5,
            'wastage_reason' => 'Spillage',
            'processing_notes' => null,
            'processed_by' => auth()->id(),
        ], $attributes));

        DB::table('raw_material_processing_outputs')->insert([
            'raw_material_processing_id' => $processing->id,
            'product_variant_id' => $variant->id,
            'output_quantity' => 90,
            'unit' => 'L',
            'conversion_rate' => 0.9,
            'notes' => null,
        ]);

        return $processing;
    }

    private function processingPayload(GoodsReceipt $receipt, ProductVariant $variant): array
    {
        return [
            'goods_receipt_id' => $receipt->id,
            'raw_material_type' => 'Milk',
            'raw_quantity' => 100,
            'raw_unit' => 'L',
            'processing_date' => now()->toDateString(),
            'outputs' => [
                [
                    'product_variant_id' => $variant->id,
                    'output_quantity' => 90,
                    'unit' => 'L',
                    'conversion_rate' => 0.9,
                ],
            ],
        ];
    }

    #[Test]
    public function manager_can_list_processings(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $this->createProcessing($branch, $receipt, $variant);

        $this->getJson('/api/v1/raw-material-processings')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['data' => []]]);
    }

    #[Test]
    public function manager_can_create_processing(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/raw-material-processings', $this->processingPayload($receipt, $variant))
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.raw_material_type', 'Milk')
            ->assertJsonStructure(['data' => ['id', 'outputs']]);
    }

    #[Test]
    public function store_requires_goods_receipt_with_raw_materials(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        // GR without raw materials (branded product only)
        $receipt = GoodsReceipt::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'GRN-'.strtoupper(uniqid()),
            'receipt_date' => now()->toDateString(),
            'status' => 'pending',
            'total_amount' => 1000,
            'notes' => null,
            'received_by' => $manager->id,
        ]);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        DB::table('goods_receipt_items')->insert([
            'goods_receipt_id' => $receipt->id,
            'product_variant_id' => $variant->id,
            'item_description' => 'Branded',
            'quantity_received' => 10,
            'unit' => 'pack',
            'unit_cost' => 100.00,
            'total_cost' => 1000,
        ]);

        // Service validation: GR contains no raw materials → 400
        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/raw-material-processings', $this->processingPayload($receipt, $variant))
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function manager_can_view_processing(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $processing = $this->createProcessing($branch, $receipt, $variant);

        $this->getJson("/api/v1/raw-material-processings/{$processing->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $processing->id);
    }

    #[Test]
    public function manager_can_update_processing(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $processing = $this->createProcessing($branch, $receipt, $variant);

        $this->putJson("/api/v1/raw-material-processings/{$processing->id}", [
            'processing_date' => '2026-10-15',
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $processing->id);
    }

    #[Test]
    public function manager_can_delete_processing(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $processing = $this->createProcessing($branch, $receipt, $variant);

        $this->deleteJson("/api/v1/raw-material-processings/{$processing->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('raw_material_processings', ['id' => $processing->id]);
    }

    #[Test]
    public function manager_can_view_statistics(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $this->createProcessing($branch, $receipt, $variant);

        $this->getJson('/api/v1/raw-material-processings/statistics')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_processings', 1);
    }

    #[Test]
    public function manager_can_view_conversion_efficiency(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $this->createProcessing($branch, $receipt, $variant);

        $this->getJson('/api/v1/raw-material-processings/conversion-efficiency')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonIsArray('data');
    }

    #[Test]
    public function manager_can_view_optimal_rates(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $this->createProcessing($branch, $receipt, $variant);

        $this->getJson('/api/v1/raw-material-processings/optimal-rates?raw_material_type=Milk')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function counter_staff_is_denied(): void
    {
        [$counter, $business, $branch] = $this->createUserWithRole('counter_staff');
        $this->actingAs($counter);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);
        $variant = ProductVariant::factory()->create(['branch_id' => $branch->id]);
        $processing = $this->createProcessing($branch, $receipt, $variant);

        $this->getJson("/api/v1/raw-material-processings/{$processing->id}")
            ->assertStatus(403);
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/raw-material-processings')
            ->assertStatus(401);
    }
}