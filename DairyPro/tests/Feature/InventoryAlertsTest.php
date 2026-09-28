<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * Test suite for inventory alerts based on reorder_level
 * 
 * Tests the new inventory alert system that uses the reorder_level column
 * to determine critical and warning alerts.
 */
class InventoryAlertsTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $manager;
    protected ProductVariant $product1;
    protected ProductVariant $product2;
    protected ProductVariant $product3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);

        // Create products with different reorder levels
        $this->product1 = $this->createProduct([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'reorder_level' => 20,
        ]);

        $this->product2 = $this->createProduct([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'reorder_level' => 10,
        ]);

        $this->product3 = $this->createProduct([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'reorder_level' => 15,
        ]);
    }

    #[Test]
    public function critical_alert_when_stock_is_zero()
    {
        // Set stock to 0 for product1
        $this->createInventory($this->branch, $this->product1, 0);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'branch_id',
                'total_alerts',
                'critical_count',
                'warning_count',
                'alerts',
            ],
        ]);

        $data = $response->json('data');
        $this->assertGreaterThan(0, $data['critical_count']);
        
        // Find our product in alerts
        $alert = collect($data['alerts'])->firstWhere('product_variant_id', $this->product1->id);
        $this->assertNotNull($alert);
        $this->assertEquals('critical', $alert['alert_level']);
        $this->assertEquals(0, $alert['current_stock']);
    }

    #[Test]
    public function critical_alert_when_stock_below_half_reorder_level()
    {
        // Stock = 8, reorder_level = 20
        // 8 <= (20 * 0.5) = 8 <= 10, so CRITICAL
        $this->createInventory($this->branch, $this->product1, 8);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        $alert = collect($data['alerts'])->firstWhere('product_variant_id', $this->product1->id);
        $this->assertNotNull($alert);
        $this->assertEquals('critical', $alert['alert_level']);
        $this->assertEquals(8, $alert['current_stock']);
        $this->assertEquals(20, $alert['reorder_level']);
    }

    #[Test]
    public function warning_alert_when_stock_at_reorder_level()
    {
        // Stock = 15, reorder_level = 20
        // 15 > (20 * 0.5) but 15 <= 20, so WARNING
        $this->createInventory($this->branch, $this->product1, 15);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        $alert = collect($data['alerts'])->firstWhere('product_variant_id', $this->product1->id);
        $this->assertNotNull($alert);
        $this->assertEquals('warning', $alert['alert_level']);
    }

    #[Test]
    public function no_alert_when_stock_above_reorder_level()
    {
        // Stock = 25, reorder_level = 20
        // 25 > 20, so OK (no alert)
        $this->createInventory($this->branch, $this->product1, 25);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        // Should not be in alerts
        $alert = collect($data['alerts'])->firstWhere('product_variant_id', $this->product1->id);
        $this->assertNull($alert);
    }

    #[Test]
    public function multiple_alerts_with_different_levels()
    {
        // Product1: 0 stock -> CRITICAL
        $this->createInventory($this->branch, $this->product1, 0);
        
        // Product2: 5 stock, reorder 10 -> 5 <= (10*0.5) -> CRITICAL
        $this->createInventory($this->branch, $this->product2, 5);
        
        // Product3: 12 stock, reorder 15 -> 12 > 7.5 and 12 <= 15 -> WARNING
        $this->createInventory($this->branch, $this->product3, 12);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertEquals(3, $data['total_alerts']);
        $this->assertEquals(2, $data['critical_count']); // product1 and product2
        $this->assertEquals(1, $data['warning_count']); // product3
    }

    #[Test]
    public function dashboard_shows_real_inventory_alerts()
    {
        // Set up various stock levels
        $this->createInventory($this->branch, $this->product1, 0); // Critical
        $this->createInventory($this->branch, $this->product2, 8); // Warning

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/dashboard/statistics');

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertArrayHasKey('inventory_alerts', $data);
        $this->assertGreaterThan(0, $data['inventory_alerts']['critical']);
        $this->assertGreaterThan(0, $data['inventory_alerts']['total']);
    }

    #[Test]
    public function alerts_only_show_products_with_reorder_level()
    {
        // Create product without reorder_level
        $productNoReorder = $this->createProduct([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'reorder_level' => null,
        ]);

        // Set all products to low stock
        $this->createInventory($this->branch, $this->product1, 5);
        $this->createInventory($this->branch, $productNoReorder, 5);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        // Should only show product1 (has reorder_level)
        $alertIds = collect($data['alerts'])->pluck('product_variant_id')->toArray();
        $this->assertContains($this->product1->id, $alertIds);
        $this->assertNotContains($productNoReorder->id, $alertIds);
    }

    #[Test]
    public function alerts_include_product_details()
    {
        $this->createInventory($this->branch, $this->product1, 5);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        $alert = collect($data['alerts'])->first();
        
        // Verify all required fields are present
        $this->assertArrayHasKey('product_variant_id', $alert);
        $this->assertArrayHasKey('product_name', $alert);
        $this->assertArrayHasKey('sku', $alert);
        $this->assertArrayHasKey('category_name', $alert);
        $this->assertArrayHasKey('current_stock', $alert);
        $this->assertArrayHasKey('reorder_level', $alert);
        $this->assertArrayHasKey('alert_level', $alert);
    }

    #[Test]
    public function alerts_scoped_to_user_branch()
    {
        // Create another branch with products
        $branch2 = $this->createBranch([
            'business_id' => $this->branch->business_id,
        ]);
        $product4 = $this->createProduct([
            'branch_id' => $branch2->id,
            'business_id' => $branch2->business_id,
            'reorder_level' => 10,
        ]);

        // Set low stock on both branches
        $this->createInventory($this->branch, $this->product1, 5);
        $this->createInventory($branch2, $product4, 5);

        $token = $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);
        $data = $response->json('data');

        // Manager should only see alerts from their branch
        $this->assertEquals($this->branch->id, $data['branch_id']);
        
        $alertIds = collect($data['alerts'])->pluck('product_variant_id')->toArray();
        $this->assertContains($this->product1->id, $alertIds);
        $this->assertNotContains($product4->id, $alertIds);
    }
}
