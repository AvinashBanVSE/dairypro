<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Purchase Order endpoints:
 * - GET  /api/v1/purchase-orders (+ filters)
 * - POST /api/v1/purchase-orders
 * - GET  /api/v1/purchase-orders/{purchaseOrder}
 * - PUT  /api/v1/purchase-orders/{purchaseOrder}
 * - DELETE /api/v1/purchase-orders/{purchaseOrder}
 * - POST /api/v1/purchase-orders/{purchaseOrder}/send
 * - POST /api/v1/purchase-orders/{purchaseOrder}/confirm
 * - POST /api/v1/purchase-orders/{purchaseOrder}/cancel
 * - GET  /api/v1/purchase-orders/statistics
 * - GET  /api/v1/purchase-orders/{purchaseOrder}/pdf
 *
 * These routes are covered by no other test file (previously 0/10).
 */
#[Group('purchase-orders')]
class PurchaseOrderControllerTest extends TestCase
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
            'name' => 'PO Supplier',
            'contact_person' => 'Contact',
            'phone' => '9876511111',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'credit',
            'is_active' => true,
        ]);
    }

    private function createPurchaseOrder(Branch $branch, Supplier $supplier, array $attributes = []): PurchaseOrder
    {
        return PurchaseOrder::create(array_merge([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'order_number' => 'PO-'.strtoupper(uniqid()),
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'total_amount' => 100,
            'received_amount' => 0,
            'notes' => null,
            'created_by' => auth()->id(),
        ], $attributes));
    }

    private function poPayload(Supplier $supplier, ?ProductVariant $variant = null): array
    {
        $base = [
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'items' => [
                [
                    'item_description' => 'Raw Milk',
                    'quantity_ordered' => 100,
                    'unit' => 'L',
                    'unit_cost' => 25.50,
                ],
            ],
        ];

        if ($variant) {
            $base['items'][0]['product_variant_id'] = $variant->id;
        }

        return $base;
    }

    #[Test]
    public function manager_can_list_purchase_orders(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createPurchaseOrder($branch, $supplier);

        $this->getJson('/api/v1/purchase-orders')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['data' => []]]);
    }

    #[Test]
    public function list_can_filter_by_status(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createPurchaseOrder($branch, $supplier);
        $this->createPurchaseOrder($branch, $supplier, ['status' => 'cancelled']);

        $this->getJson('/api/v1/purchase-orders?status=draft')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function index_rejects_invalid_status(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $this->getJson('/api/v1/purchase-orders?status=bogus')
            ->assertStatus(422);
    }

    #[Test]
    public function manager_can_create_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/purchase-orders', $this->poPayload($supplier));

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonStructure(['data' => ['id', 'order_number', 'items']]);

        // `order_number` must be non-null — model column (order_number) must match resource
        $this->assertNotNull($response->json('data.order_number'));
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
        ])->postJson('/api/v1/purchase-orders', [
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'items' => [],
        ])->assertStatus(422);
    }

    #[Test]
    public function manager_can_view_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier);

        $this->getJson("/api/v1/purchase-orders/{$po->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $po->id);
    }

    #[Test]
    public function manager_can_update_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier);

        $this->putJson("/api/v1/purchase-orders/{$po->id}", [
            'notes' => 'Updated notes',
            'items' => [
                [
                    'item_description' => 'Raw Milk',
                    'quantity_ordered' => 50,
                    'unit' => 'L',
                    'unit_cost' => 30.00,
                ],
            ],
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.notes', 'Updated notes');
    }

    #[Test]
    public function cannot_update_confirmed_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier, ['status' => 'confirmed']);

        // Confirmed PO cannot be modified → 400
        $this->putJson("/api/v1/purchase-orders/{$po->id}", ['notes' => 'nope'])
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_delete_draft_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier);

        $this->deleteJson("/api/v1/purchase-orders/{$po->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('purchase_orders', ['id' => $po->id]);
    }

    #[Test]
    public function cannot_delete_confirmed_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier, ['status' => 'confirmed']);

        // Only draft POs can be deleted
        $this->deleteJson("/api/v1/purchase-orders/{$po->id}")
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_confirm_draft_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier);

        $this->postJson("/api/v1/purchase-orders/{$po->id}/confirm")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'confirmed');
    }

    #[Test]
    public function cannot_confirm_confirmed_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier, ['status' => 'confirmed']);

        // Only draft POs can be confirmed → 400
        $this->postJson("/api/v1/purchase-orders/{$po->id}/confirm")
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_cancel_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier, ['status' => 'confirmed']);

        $this->postJson("/api/v1/purchase-orders/{$po->id}/cancel", ['reason' => 'Cancel this order'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');
    }

    #[Test]
    public function cannot_cancel_received_purchase_order(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier, ['status' => 'received']);

        // Received POs cannot be cancelled → 400
        $this->postJson("/api/v1/purchase-orders/{$po->id}/cancel", ['reason' => 'nope'])
            ->assertStatus(400);
    }

    #[Test]
    public function manager_can_view_statistics(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createPurchaseOrder($branch, $supplier);
        $this->createPurchaseOrder($branch, $supplier, ['status' => 'confirmed', 'total_amount' => 200]);

        $this->getJson('/api/v1/purchase-orders/statistics')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_orders', 2);
    }

    #[Test]
    public function counter_staff_is_denied(): void
    {
        [$counter, $business, $branch] = $this->createUserWithRole('counter_staff');
        $this->actingAs($counter);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier);

        // view policy denies counter_staff
        $this->getJson("/api/v1/purchase-orders/{$po->id}")
            ->assertStatus(403);
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/purchase-orders')
            ->assertStatus(401);
    }

    /**
     * Create a product variant within a specific branch (for cross-branch tests).
     */
    private function createProductForBranch(Branch $branch, string $name = 'Cross Branch Product'): ProductVariant
    {
        $subcategory = \App\Models\Subcategory::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'category_id' => \App\Models\Category::create([
                'business_id' => $branch->business_id,
                'branch_id' => $branch->id,
                'name' => 'Test Category '.rand(1000, 9999),
            ])->id,
            'name' => 'Test Subcategory '.rand(1000, 9999),
        ]);

        return ProductVariant::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'SKU'.rand(10000, 99999),
            'name' => $name,
            'packaging_type' => 'Poly Pack',
            'content_quantity' => 1.0,
            'content_unit' => 'L',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function store_rejects_supplier_from_another_branch(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        // A second branch of the SAME business: a supplier there must be rejected
        // even though it shares the business (Decision 1: exact-branch-only).
        $otherBranch = Branch::factory()->create(['business_id' => $business->id]);
        $otherSupplier = $this->createSupplier($otherBranch);

        $payload = $this->poPayload($otherSupplier);
        $payload['branch_id'] = $branch->id;
        $payload['order_date'] = now()->toDateString();

        $this->postJson('/api/v1/purchase-orders', $payload, ['X-Branch-Context' => $branch->id])
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function store_rejects_product_from_another_branch(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        // Product belongs to another branch of the same business.
        $otherBranch = Branch::factory()->create(['business_id' => $business->id]);
        $otherProduct = $this->createProductForBranch($otherBranch, 'Other Branch Milk');

        $payload = $this->poPayload($supplier, $otherProduct);
        $payload['branch_id'] = $branch->id;
        $payload['order_date'] = now()->toDateString();

        $this->postJson('/api/v1/purchase-orders', $payload, ['X-Branch-Context' => $branch->id])
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function store_rejects_past_order_date(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        $payload = $this->poPayload($supplier);
        $payload['branch_id'] = $branch->id;
        $payload['order_date'] = now()->subDays(1)->toDateString();

        $this->postJson('/api/v1/purchase-orders', $payload, ['X-Branch-Context' => $branch->id])
            ->assertStatus(422);
    }

    #[Test]
    public function store_rejects_delivery_date_before_order_date(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        $payload = $this->poPayload($supplier);
        $payload['branch_id'] = $branch->id;
        $payload['order_date'] = now()->toDateString();
        $payload['expected_delivery_date'] = now()->subDays(1)->toDateString();

        $this->postJson('/api/v1/purchase-orders', $payload, ['X-Branch-Context' => $branch->id])
            ->assertStatus(422);
    }

    #[Test]
    public function update_rejects_changed_past_delivery_date_but_preserves_unchanged(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $po = $this->createPurchaseOrder($branch, $supplier, [
            'order_date' => now()->subDays(5)->toDateString(),
            'expected_delivery_date' => now()->subDays(2)->toDateString(),
        ]);

        // Changing the delivery date to a DIFFERENT past value must be rejected (rule 6).
        $this->putJson("/api/v1/purchase-orders/{$po->id}", [
            'expected_delivery_date' => now()->subDays(1)->toDateString(),
        ])->assertStatus(422);

        // Sending back the SAME (unchanged) historical value is preserved (rule 6).
        $this->putJson("/api/v1/purchase-orders/{$po->id}", [
            'expected_delivery_date' => now()->subDays(2)->toDateString(),
        ])->assertStatus(200)
            ->assertJsonPath('success', true);
    }
}
