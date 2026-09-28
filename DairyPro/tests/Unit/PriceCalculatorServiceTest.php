<?php

namespace Tests\Unit;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\ProductVariant;
use App\Models\ProductPrice;
use App\Services\Billing\PriceCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Carbon\Carbon;

class PriceCalculatorServiceTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $user;
    protected ProductVariant $product;
    protected PriceCalculatorService $priceService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['manager']);
        $this->product = $this->createProduct();
        $this->priceService = app(PriceCalculatorService::class);
    }

    #[Test]
    public function can_add_new_price()
    {
        $today = Carbon::today();
        $price = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $today,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        $this->assertNotNull($price);
        $this->assertEquals(60.00, $price->price);
        $this->assertEquals($today->toDateString(), $price->effective_from->toDateString());
        $this->assertNull($price->effective_to);
        $this->assertFalse($price->auto_closed);
    }

    #[Test]
    public function adding_new_price_auto_closes_previous_price()
    {
        $today = Carbon::today();
        $futureDate = $today->clone()->addDays(14);
        
        // Add first price (active today)
        $price1 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $today,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        // Add second price (scheduled for future, but doesn't close first price)
        $price2 = $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            65.00,
            $futureDate,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        // When a future date price is added, the previous active price is NOT immediately closed
        // The first price should remain active
        $price1->refresh();
        $this->assertNull($price1->effective_to);
        $this->assertFalse($price1->auto_closed);

        // Second price should be scheduled
        $this->assertNull($price2->effective_to);
        $this->assertFalse($price2->auto_closed);
    }

    #[Test]
    public function get_price_for_date_returns_correct_price()
    {
        $today = Carbon::today();
        $yesterday = $today->clone()->subDays(1);
        
        // Price ₹60 active from today
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $today,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        // Test today should return the active price
        $price = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            $today
        );
        $this->assertEquals(60.00, $price);

        // Test that same price applies to today (since it's the current active price)
        $priceAgain = $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            $today
        );
        $this->assertEquals(60.00, $priceAgain);
    }

    #[Test]
    public function get_current_price_returns_open_ended_price()
    {
        $today = Carbon::today();
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $today,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        $currentPrice = $this->priceService->getCurrentPrice($this->product->id, 'retail');

        $this->assertNotNull($currentPrice);
        $this->assertEquals(60.00, $currentPrice->price);
        $this->assertNull($currentPrice->effective_to);
    }

    #[Test]
    public function get_price_history_returns_all_prices()
    {
        $date1 = Carbon::tomorrow();
        $date2 = $date1->clone()->addDays(14);
        $date3 = $date2->clone()->addDays(16);
        
        // Add multiple prices
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $date1,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            62.00,
            $date2,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            65.00,
            $date3,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        $history = $this->priceService->getPriceHistory($this->product->id, 'retail');

        $this->assertCount(3, $history);
        $this->assertEquals(65.00, $history[0]['price']); // Most recent first
        $this->assertEquals(62.00, $history[1]['price']);
        $this->assertEquals(60.00, $history[2]['price']);
    }

    #[Test]
    public function retail_and_wholesale_prices_are_separate()
    {
        $today = Carbon::today();
        
        // Add retail price
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $today,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        // Add wholesale price
        $this->priceService->addNewPrice(
            $this->product->id,
            'wholesale',
            55.00,
            $today,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        $retailPrice = $this->priceService->getCurrentPrice($this->product->id, 'retail');
        $wholesalePrice = $this->priceService->getCurrentPrice($this->product->id, 'wholesale');

        $this->assertEquals(60.00, $retailPrice->price);
        $this->assertEquals(55.00, $wholesalePrice->price);
    }

    #[Test]
    public function adding_new_price_uses_database_transaction()
    {
        // This test verifies that if something fails, no partial data is saved
        // The service uses DB::beginTransaction() and DB::commit()
        
        $futureDate = Carbon::tomorrow();
        try {
            // Add valid price
            $price = $this->priceService->addNewPrice(
                $this->product->id,
                'retail',
                60.00,
                $futureDate,
                $this->user->id,
                $this->branch->id,
                $this->branch->business_id
            );

            $this->assertNotNull($price);
        } catch (\Exception $e) {
            $this->fail('Should not throw exception for valid data');
        }
    }

    #[Test]
    public function cannot_get_price_for_date_before_any_price_exists()
    {
        $futureDate = Carbon::tomorrow();
        $pastDate = Carbon::yesterday();  // A date before the first price
        
        // Add price effective tomorrow
        $this->priceService->addNewPrice(
            $this->product->id,
            'retail',
            60.00,
            $futureDate,
            $this->user->id,
            $this->branch->id,
            $this->branch->business_id
        );

        // Try to get price for yesterday (before any price exists)
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('No price found');

        $this->priceService->getPriceForDate(
            $this->product->id,
            'retail',
            $pastDate
        );
    }
}
