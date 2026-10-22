<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Goods Receipt endpoints:
 * - GET    /api/v1/goods-receipts (+ filters)
 * - POST   /api/v1/goods-receipts
 * - GET    /api/v1/goods-receipts/{goodsReceipt}
 * - PUT    /api/v1/goods-receipts/{goodsReceipt}
 * - DELETE /api/v1/goods-receipts/{goodsReceipt}
 * - POST   /api/v1/goods-receipts/{goodsReceipt}/process
 * - POST   /api/v1/goods-receipts/{goodsReceipt}/cancel
 * - POST   /api/v1/goods-receipts/{goodsReceipt}/reverse
 * - GET    /api/v1/goods-receipts/{goodsReceipt}/matching
 * - GET    /api/v1/goods-receipts/statistics
 *
 * These routes are covered by no other test file (previously 0/10).
 *
 * NOTE: PDF routes (PO pdf) are not covered because the 230 test server
 * lacks node/npm which spatie/browsershot requires.
 */
#[Group('goods-receipts')]
class GoodsReceiptControllerTest extends TestCase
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
            'name' => 'GR Supplier',
            'contact_person' => 'Contact',
            'phone' => '9876522222',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'credit',
            'is_active' => true,
        ]);
    }

    private function createGoodsReceipt(Branch $branch, Supplier $supplier, array $attributes = [], bool $rawMaterial = true): GoodsReceipt
    {
        $receipt = GoodsReceipt::create(array_merge([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'GRN-'.strtoupper(uniqid()),
            'receipt_date' => now()->toDateString(),
            'status' => 'pending',
            'total_amount' => 2500,
            'notes' => null,
            'received_by' => auth()->id(),
        ], $attributes));

        $itemData = $rawMaterial
            ? [
                'goods_receipt_id' => $receipt->id,
                'raw_material_type' => 'Milk',
                'item_description' => 'Raw Milk',
                'quantity_received' => 100,
                'unit' => 'L',
                'unit_cost' => 25.00,
                'total_cost' => 2500,
            ]
            : $this->brandedItemData($receipt);

        DB::table('goods_receipt_items')->insert($itemData);

        return $receipt;
    }

    private function brandedItemData(GoodsReceipt $receipt): array
    {
        $variant = ProductVariant::factory()->create(['branch_id' => $receipt->branch_id]);

        return [
            'goods_receipt_id' => $receipt->id,
            'product_variant_id' => $variant->id,
            'item_description' => 'Packaged Product',
            'quantity_received' => 10,
            'unit' => 'pack',
            'unit_cost' => 100.00,
            'total_cost' => 1000,
        ];
    }

    private function grPayload(Supplier $supplier): array
    {
        return [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                [
                    'item_description' => 'Raw Milk',
                    'quantity_received' => 100,
                    'unit' => 'L',
                    'unit_cost' => 25.00,
                ],
            ],
        ];
    }

    #[Test]
    public function manager_can_list_goods_receipts(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createGoodsReceipt($branch, $supplier);

        $this->getJson('/api/v1/goods-receipts')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['data' => []]]);
    }

    #[Test]
    public function manager_can_create_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/goods-receipts', $this->grPayload($supplier));

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonStructure(['data' => ['id', 'receipt_number', 'items']]);

        // `receipt_number` must be non-null — model column (receipt_number) must match resource
        $this->assertNotNull($response->json('data.receipt_number'));
    }

    #[Test]
    public function store_requires_items(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/goods-receipts', [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'items' => [],
        ])->assertStatus(422);
    }

    #[Test]
    public function manager_can_view_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        $this->getJson("/api/v1/goods-receipts/{$receipt->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $receipt->id);
    }

    #[Test]
    public function manager_can_update_pending_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        $this->putJson("/api/v1/goods-receipts/{$receipt->id}", [
            'notes' => 'Updated GR notes',
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.notes', 'Updated GR notes');
    }

    #[Test]
    public function cannot_update_processed_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier, ['status' => 'processed']);

        $this->putJson("/api/v1/goods-receipts/{$receipt->id}", ['notes' => 'nope'])
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_cancel_pending_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        $this->postJson("/api/v1/goods-receipts/{$receipt->id}/cancel", ['reason' => 'Cancel this receipt'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');
    }

    #[Test]
    public function cannot_cancel_reversed_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier, ['status' => 'reversed']);

        $this->postJson("/api/v1/goods-receipts/{$receipt->id}/cancel", ['reason' => 'nope'])
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_delete_pending_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        $this->deleteJson("/api/v1/goods-receipts/{$receipt->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('goods_receipts', ['id' => $receipt->id]);
    }

    #[Test]
    public function cannot_delete_processed_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier, ['status' => 'processed']);

        $this->deleteJson("/api/v1/goods-receipts/{$receipt->id}")
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_process_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        // Raw material GR: processing records ledger purchase + marks processed
        $this->postJson("/api/v1/goods-receipts/{$receipt->id}/process")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'processed');
    }

    #[Test]
    public function cannot_process_cancelled_goods_receipt(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier, ['status' => 'cancelled']);

        $this->postJson("/api/v1/goods-receipts/{$receipt->id}/process")
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_view_matching_analysis(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        $this->getJson("/api/v1/goods-receipts/{$receipt->id}/matching")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_po', false);
    }

    #[Test]
    public function manager_can_view_statistics(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createGoodsReceipt($branch, $supplier);
        $this->createGoodsReceipt($branch, $supplier, ['status' => 'processed']);

        $this->getJson('/api/v1/goods-receipts/statistics')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_receipts', 2);
    }

    #[Test]
    public function counter_staff_is_denied(): void
    {
        [$counter, $business, $branch] = $this->createUserWithRole('counter_staff');
        $this->actingAs($counter);

        $supplier = $this->createSupplier($branch);
        $receipt = $this->createGoodsReceipt($branch, $supplier);

        $this->getJson("/api/v1/goods-receipts/{$receipt->id}")
            ->assertStatus(403);
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/goods-receipts')
            ->assertStatus(401);
    }
}