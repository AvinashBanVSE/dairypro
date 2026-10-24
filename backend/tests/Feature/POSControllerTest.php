<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * API tests for POS/counter-sale endpoints not covered by POSAndAccountingTest.
 *
 * POSAndAccountingTest covers: index (list), store (create), check-customer.
 * This file covers:
 * - GET    /api/v1/pos/{id}            (show sale details)
 * - GET    /api/v1/pos/{id}/receipt    (receipt data)
 * - GET    /api/v1/pos/daily-summary   (daily summary)
 * - GET    /api/v1/pos/search/sales    (search by customer)
 * - GET    /api/v1/pos/analytics/report (date-range analytics)
 * - PUT    /api/v1/pos/{id}            (update — method missing in controller)
 * - DELETE /api/v1/pos/{id}            (destroy — method missing in controller)
 */
#[Group('pos')]
class POSControllerTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected Customer $customer;

    protected ProductVariant $product;

    protected CounterSale $sale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);
        $this->createInventory($this->branch, $this->product, 100.0);

        // Seed one counter sale so show/receipt/daily-summary/search have data.
        $this->sale = CounterSale::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => 120.00,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'created_by' => $this->manager->id,
        ]);

        DB::table('counter_sale_items')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'counter_sale_id' => $this->sale->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'created_at' => now(),
        ]);
    }

    /** Authenticate requests as the manager with branch/business context. */
    private function as(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id);
    }

    // ==================== SHOW ====================

    #[Test]
    public function manager_can_view_sale_details(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/'.$this->sale->id);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'sale' => [
                        'id',
                        'branch_id',
                        'total_amount',
                        'payment_method',
                        'payment_status',
                    ],
                    'receipt_data' => [
                        'sale_id',
                        'total_amount',
                        'items',
                    ],
                ],
            ])
            ->assertJsonPath('data.sale.id', $this->sale->id)
            ->assertJsonPath('data.sale.total_amount', '120.00')
            ->assertJsonPath('data.receipt_data.customer_name', $this->customer->name);
    }

    #[Test]
    public function show_returns_404_for_missing_sale(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/'.(string) Str::uuid());

        $response->assertNotFound()
            ->assertJsonPath('success', false);
    }

    // ==================== RECEIPT ====================

    #[Test]
    public function manager_can_get_receipt_data(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/'.$this->sale->id.'/receipt');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sale_id', $this->sale->id)
            ->assertJsonPath('data.total_amount', '120.00')
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonStructure([
                'data' => [
                    'sale_date',
                    'branch_name',
                    'customer_name',
                    'items',
                ],
            ]);
    }

    #[Test]
    public function receipt_returns_404_for_missing_sale(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/'.uuid_create().'/receipt');

        $response->assertNotFound()
            ->assertJsonPath('success', false);
    }

    // ==================== DAILY SUMMARY ====================

    #[Test]
    public function manager_can_get_daily_summary(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/daily-summary?date='.now()->toDateString());

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.date', now()->toDateString())
            ->assertJsonPath('data.branch_id', $this->branch->id)
            ->assertJsonPath('data.summary.total_sales', 1)
            ->assertJsonPath('data.summary.total_amount', 120)
            ->assertJsonStructure([
                'data' => [
                    'summary' => [
                        'payment_methods',
                        'top_products',
                    ],
                ],
            ]);
    }

    #[Test]
    public function daily_summary_filters_by_date(): void
    {
        $this->as();
        // No sales yesterday → totals zero.
        $response = $this->getJson('/api/v1/pos/daily-summary?date='.now()->subDay()->toDateString());

        $response->assertOk()
            ->assertJsonPath('data.summary.total_sales', 0)
            ->assertJsonPath('data.summary.total_amount', 0);
    }

    #[Test]
    public function daily_summary_validates_date_format(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/daily-summary?date=not-a-date');

        $response->assertStatus(422);
    }

    // ==================== SEARCH ====================

    #[Test]
    public function manager_can_search_sales_by_customer_name(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/search/sales?q='.urlencode($this->customer->name).'&limit=10');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonIsArray('data');
    }

    #[Test]
    public function search_requires_query(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/search/sales');

        $response->assertStatus(422);
    }

    // ==================== ANALYTICS ====================

    #[Test]
    public function manager_can_get_sales_analytics(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/analytics/report?from_date='.now()->toDateString().'&to_date='.now()->toDateString());

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'period' => ['from', 'to'],
                    'total_sales',
                    'total_amount',
                    'daily_breakdown',
                    'payment_method_breakdown',
                ],
            ])
            ->assertJsonPath('data.total_sales', 1)
            ->assertJsonPath('data.total_amount', 120);
    }

    #[Test]
    public function analytics_requires_valid_date_range(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/analytics/report?from_date=2026-10-01&to_date=2026-09-01');

        $response->assertStatus(422);
    }

    #[Test]
    public function analytics_requires_from_date(): void
    {
        $this->as();
        $response = $this->getJson('/api/v1/pos/analytics/report?to_date='.now()->toDateString());

        $response->assertStatus(422);
    }

    // ==================== PERMISSION / CONTEXT ====================

    #[Test]
    public function delivery_staff_cannot_access_pos(): void
    {
        $delivery = $this->createUser($this->branch, ['delivery_staff']);

        $response = $this->actingAs($delivery, 'sanctum')
            ->getJson('/api/v1/pos');

        $response->assertForbidden();
    }

    #[Test]
    public function unauthenticated_cannot_access_pos(): void
    {
        Auth::logout();  // clear the auth user set by TestHelpers::createCustomer

        $response = $this->getJson('/api/v1/pos/daily-summary');

        // Auth middleware must reject; must NOT be a 500 from a null user.
        $this->assertContains(
            $response->status(),
            [401, 403, 404],
            'Unauthenticated POS access should return 401/403, not '.$response->status()
        );
    }

    #[Test]
    public function counter_staff_can_access_pos(): void
    {
        $staff = $this->createUser($this->branch, ['counter_staff']);

        $response = $this->actingAs($staff, 'sanctum')
            ->getJson('/api/v1/pos/daily-summary');

        $response->assertOk();
    }

    // ==================== UPDATE / DESTROY (apiResource) ====================

    #[Test]
    public function update_route_does_not_500(): void
    {
        $this->as();
        // Route exists via apiResource but POSController has no update() method.
        // This test documents current behaviour: it should return a controlled
        // error (404/405/422/400) rather than a 500.
        $response = $this->putJson('/api/v1/pos/'.$this->sale->id, [
            'payment_method' => 'upi',
        ]);

        $this->assertNotEquals(500, $response->status(), 'PUT /pos/{id} must not throw a 500');
    }

    #[Test]
    public function destroy_route_does_not_500(): void
    {
        $this->as();
        $response = $this->deleteJson('/api/v1/pos/'.$this->sale->id);

        $this->assertNotEquals(500, $response->status(), 'DELETE /pos/{id} must not throw a 500');
    }
}
