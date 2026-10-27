<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\Subcategory;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Billing\PriceCalculatorService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceManagementTest extends TestCase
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

        $brand = Brand::create(['name' => 'Amul']);
        $category = Category::create(['brand_id' => $brand->id, 'name' => 'Milk']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Cow Milk']);

        $this->product = ProductVariant::create([
            'subcategory_id' => $subcategory->id,
            'sku' => 'AMUL-COW-1L',
            'name' => '1 Liter Pouch',
            'unit' => 'liter',
            'quantity_per_unit' => 1.0,
            'is_active' => true,
        ]);
    }

    #[Test]
    public function price_auto_close_works_correctly()
    {
        // Clarification #10: Price auto-close mechanism

        // Add initial price effective June 1
        $firstPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            Carbon::parse('2025-06-01'),
            $this->user->id
        );

        $this->assertEquals('2025-06-01', $firstPrice->effective_from->toDateString());
        $this->assertNull($firstPrice->effective_to);
        $this->assertFalse($firstPrice->auto_closed);

        // Add new price effective June 11
        $secondPrice = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            62.00,
            Carbon::parse('2025-06-11'),
            $this->user->id
        );

        // Verify first price was auto-closed
        $firstPrice->refresh();
        $this->assertEquals('2025-06-10', $firstPrice->effective_to->toDateString());
        $this->assertTrue($firstPrice->auto_closed);
        $this->assertEquals($this->user->id, $firstPrice->closed_by);

        // Verify second price is open-ended
        $this->assertEquals('2025-06-11', $secondPrice->effective_from->toDateString());
        $this->assertNull($secondPrice->effective_to);
        $this->assertFalse($secondPrice->auto_closed);

        // Verify no gap: June 10 is last day of first price, June 11 is first day of second
    }

    #[Test]
    public function get_price_for_date_returns_correct_price()
    {
        // Add price history
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            Carbon::parse('2025-06-01'),
            $this->user->id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            62.00,
            Carbon::parse('2025-06-11'),
            $this->user->id
        );

        // Test prices on different dates
        $priceOn5th = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            Carbon::parse('2025-06-05')
        );
        $this->assertEquals(60.00, $priceOn5th);

        $priceOn10th = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            Carbon::parse('2025-06-10')
        );
        $this->assertEquals(60.00, $priceOn10th);

        $priceOn11th = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            Carbon::parse('2025-06-11')
        );
        $this->assertEquals(62.00, $priceOn11th);

        $priceOn20th = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            Carbon::parse('2025-06-20')
        );
        $this->assertEquals(62.00, $priceOn20th);
    }

    #[Test]
    public function wholesale_and_retail_prices_are_independent()
    {
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            Carbon::parse('2025-06-01'),
            $this->user->id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'wholesale',
            55.00,
            Carbon::parse('2025-06-01'),
            $this->user->id
        );

        $retailPrice = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            Carbon::parse('2025-06-05')
        );

        $wholesalePrice = $this->priceService->getPriceForDate(
            $this->product->id,
            'wholesale',
            Carbon::parse('2025-06-05')
        );

        $this->assertEquals(60.00, $retailPrice);
        $this->assertEquals(55.00, $wholesalePrice);
    }

    #[Test]
    public function price_history_shows_all_prices_including_auto_closed()
    {
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            Carbon::parse('2025-06-01'),
            $this->user->id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            62.00,
            Carbon::parse('2025-06-11'),
            $this->user->id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            65.00,
            Carbon::parse('2025-07-01'),
            $this->user->id
        );

        $history = $this->priceService->getPriceHistory($this->product->id, 'retail');

        $this->assertCount(3, $history);

        // Most recent first
        $this->assertEquals(65.00, $history[0]['price']);
        $this->assertEquals(62.00, $history[1]['price']);
        $this->assertEquals(60.00, $history[2]['price']);

        // Check auto_closed flags
        $this->assertTrue($history[1]['auto_closed']);
        $this->assertTrue($history[2]['auto_closed']);
        $this->assertFalse($history[0]['auto_closed']);
    }

    #[Test]
    public function purchase_price_is_supported_and_independent()
    {
        // Decision 2: purchase price is a first-class price type, persisted through
        // the same immutable price-history engine as retail/wholesale.
        $today = Carbon::today();

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $today,
            $this->user->id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'purchase',
            45.00,
            $today,
            $this->user->id
        );

        $currentRetail = $this->priceService->getCurrentPrice($this->product->id, 'retail');
        $currentPurchase = $this->priceService->getCurrentPrice($this->product->id, 'purchase');
        $currentWholesale = $this->priceService->getCurrentPrice($this->product->id, 'wholesale');

        $this->assertNotNull($currentPurchase);
        $this->assertEquals(45.00, (float) $currentPurchase->price);
        $this->assertEquals('purchase', $currentPurchase->price_type);

        // Purchase is independent of retail (and wholesale remains absent).
        $this->assertNotNull($currentRetail);
        $this->assertEquals(60.00, (float) $currentRetail->price);
        $this->assertNull($currentWholesale);

        // Purchase price is queryable through the history endpoint logic.
        $history = $this->priceService->getPriceHistory($this->product->id, 'purchase');
        $this->assertCount(1, $history);
        $this->assertEquals(45.00, $history[0]['price']);
    }
}
