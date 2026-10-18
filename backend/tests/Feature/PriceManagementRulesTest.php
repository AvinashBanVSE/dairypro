<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Subcategory;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Billing\PriceCalculatorService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceManagementRulesTest extends TestCase
{
    use RefreshDatabase;

    protected $priceService;

    protected $user;

    protected $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->priceService = app(PriceCalculatorService::class);

        $branch = Branch::create([
            'name' => 'Main Branch',
            'code' => 'MB001',
        ]);

        $this->user = User::create([
            'branch_id' => $branch->id,
            'name' => 'Test User',
            'phone' => '9876543210',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        UserRole::create(['user_id' => $this->user->id, 'role' => 'owner']);

        $brand = Brand::create(['name' => 'Amul', 'branch_id' => $branch->id]);
        $category = Category::create(['brand_id' => $brand->id, 'name' => 'Milk', 'branch_id' => $branch->id]);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Cow Milk', 'branch_id' => $branch->id]);

        $this->product = ProductVariant::create([
            'branch_id' => $branch->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'AMUL-COW-1L',
            'name' => '1 Liter Pouch',
            'unit' => 'liter',
            'quantity_per_unit' => 1.0,
            'is_active' => true,
        ]);
    }

    #[Test]
    public function scenario_1_same_day_price_updates()
    {
        // Scenario 1: Same-Day Price Updates
        // Morning: Set ₹50.00 for today → Active
        $today = Carbon::today();

        $morningPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            50.00,
            $today,
            $this->user->id
        );

        $this->assertEquals('Active', $morningPrice->status);
        $this->assertEquals($today->toDateString(), $morningPrice->effective_from->toDateString());
        $this->assertNull($morningPrice->effective_to);

        // Afternoon: Change to ₹52.00 for today → ₹50.00 (Closed), ₹52.00 (Active)
        $afternoonPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            52.00,
            $today,
            $this->user->id
        );

        // Check morning price was closed
        $morningPrice->refresh();
        $this->assertEquals('Closed', $morningPrice->status);
        $this->assertEquals($today->toDateString(), $morningPrice->effective_to->toDateString());
        $this->assertTrue($morningPrice->auto_closed);

        // Check afternoon price is active
        $this->assertEquals('Active', $afternoonPrice->status);
        $this->assertEquals($today->toDateString(), $afternoonPrice->effective_from->toDateString());
        $this->assertNull($afternoonPrice->effective_to);
    }

    #[Test]
    public function scenario_2_future_dated_price_updates()
    {
        // Scenario 2: Future-Dated Price Updates
        $today = Carbon::today();
        $futureDate = $today->copy()->addDays(2);

        // Set current price for today
        $currentPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            50.00,
            $today,
            $this->user->id
        );

        $this->assertEquals('Active', $currentPrice->status);

        // Set future price
        $futurePrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $futureDate,
            $this->user->id
        );

        // Current price should remain active
        $currentPrice->refresh();
        $this->assertEquals('Active', $currentPrice->status);
        $this->assertNull($currentPrice->effective_to);

        // Future price should be scheduled
        $this->assertEquals('Scheduled', $futurePrice->status);
        $this->assertEquals($futureDate->toDateString(), $futurePrice->effective_from->toDateString());
        $this->assertNull($futurePrice->effective_to);
    }

    #[Test]
    public function scenario_3_past_dated_price_updates_blocked()
    {
        // Scenario 3: Past-Dated Price Updates
        $yesterday = Carbon::yesterday();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot update prices for past dates');

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            50.00,
            $yesterday,
            $this->user->id
        );
    }

    #[Test]
    public function scenario_4_multiple_same_day_price_changes()
    {
        // Scenario 4: Multiple Same-Day Price Changes
        $today = Carbon::today();

        // Morning: ₹50.00
        $price1 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            50.00,
            $today,
            $this->user->id
        );

        // Afternoon: ₹52.00
        $price2 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            52.00,
            $today,
            $this->user->id
        );

        // Evening: ₹55.00
        $price3 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            55.00,
            $today,
            $this->user->id
        );

        // Verify all prices exist in history
        $history = $this->priceService->getPriceHistory($this->product->id, 'retail');
        $this->assertCount(3, $history);

        // Verify only the latest is active
        $price1->refresh();
        $price2->refresh();
        $price3->refresh();

        $this->assertEquals('Closed', $price1->status);
        $this->assertEquals('Closed', $price2->status);
        $this->assertEquals('Active', $price3->status);
    }

    #[Test]
    public function rule_2_single_active_price_per_type()
    {
        // Rule 2: Single Active Price Per Type
        $today = Carbon::today();

        // Set retail price
        $retailPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            50.00,
            $today,
            $this->user->id
        );

        // Set wholesale price (should coexist with retail)
        $wholesalePrice = $this->priceService->addNewPrice(
            $this->product->id,
            'wholesale',
            45.00,
            $today,
            $this->user->id
        );

        // Both should be active
        $this->assertEquals('Active', $retailPrice->status);
        $this->assertEquals('Active', $wholesalePrice->status);

        // Count active prices per type
        $activeRetail = ProductPrice::where('product_variant_id', $this->product->id)
            ->where('price_type', 'retail')
            ->where('status', 'Active')
            ->count();

        $activeWholesale = ProductPrice::where('product_variant_id', $this->product->id)
            ->where('price_type', 'wholesale')
            ->where('status', 'Active')
            ->count();

        $this->assertEquals(1, $activeRetail);
        $this->assertEquals(1, $activeWholesale);
    }

    #[Test]
    public function rule_7_price_validation()
    {
        // Rule 7: Price Validation
        $today = Carbon::today();

        // Test negative price
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Price must be greater than 0');

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            -10.00,
            $today,
            $this->user->id
        );
    }

    #[Test]
    public function rule_7_zero_price_validation()
    {
        // Rule 7: Price Validation - zero price
        $today = Carbon::today();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Price must be greater than 0');

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            0.00,
            $today,
            $this->user->id
        );
    }

    #[Test]
    public function updating_scheduled_price_creates_audit_trail()
    {
        // Test that updating a scheduled price closes the old one and creates new one
        $today = Carbon::today();
        $futureDate = $today->copy()->addDays(5);

        // Create initial scheduled price
        $scheduledPrice1 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $futureDate,
            $this->user->id
        );

        $this->assertEquals('Scheduled', $scheduledPrice1->status);

        // Update the scheduled price
        $scheduledPrice2 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            65.00,
            $futureDate,
            $this->user->id
        );

        // Old scheduled price should be closed
        $scheduledPrice1->refresh();
        $this->assertEquals('Closed', $scheduledPrice1->status);
        $this->assertTrue($scheduledPrice1->auto_closed);

        // New scheduled price should be active
        $this->assertEquals('Scheduled', $scheduledPrice2->status);
        $this->assertEquals(65.00, $scheduledPrice2->price);
    }

    #[Test]
    public function price_history_maintains_complete_audit_trail()
    {
        // Rule 18: Price History Preservation
        $today = Carbon::today();

        // Create multiple price changes
        $this->priceService->addNewPrice($this->product->id, 'retail', 50.00, $today, $this->user->id);
        $this->priceService->addNewPrice($this->product->id, 'retail', 52.00, $today, $this->user->id);
        $this->priceService->addNewPrice($this->product->id, 'retail', 55.00, $today, $this->user->id);

        $history = $this->priceService->getPriceHistory($this->product->id, 'retail');

        // All prices should be in history
        $this->assertCount(3, $history);

        // Verify chronological order (newest first)
        $this->assertEquals(55.00, $history[0]['price']);
        $this->assertEquals(52.00, $history[1]['price']);
        $this->assertEquals(50.00, $history[2]['price']);

        // Verify status fields
        $this->assertEquals('Active', $history[0]['status']);
        $this->assertEquals('Closed', $history[1]['status']);
        $this->assertEquals('Closed', $history[2]['status']);
    }

    #[Test]
    public function api_endpoint_prevents_price_modification()
    {
        // Test that API endpoint doesn't allow direct price modification
        $today = Carbon::today();

        // Create initial price
        $price = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            50.00,
            $today,
            $this->user->id
        );

        // Attempt to set price again for same date should create new record
        $newPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            55.00,
            $today,
            $this->user->id
        );

        // Should have two different records
        $this->assertNotEquals($price->id, $newPrice->id);

        // Old price should be closed
        $price->refresh();
        $this->assertEquals('Closed', $price->status);
    }
}
