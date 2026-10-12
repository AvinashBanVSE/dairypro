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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ActivateScheduledPricesTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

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
    public function command_exists()
    {
        $result = Artisan::call('prices:activate-scheduled');

        $this->assertEquals(0, $result);
    }

    #[Test]
    public function activates_scheduled_price_effective_today()
    {
        $today = Carbon::today();

        // Create active price
        $activePrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 50.00,
            'effective_from' => $today->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Create scheduled price for today
        $scheduledPrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => $today->toDateString(),
            'effective_to' => null,
            'status' => 'Scheduled',
            'created_by' => $this->user->id,
        ]);

        // Run command
        Artisan::call('prices:activate-scheduled');

        // Refresh models
        $activePrice->refresh();
        $scheduledPrice->refresh();

        // Old active price should be closed
        $this->assertEquals('Closed', $activePrice->status);
        $this->assertNotNull($activePrice->effective_to);
        $this->assertTrue($activePrice->auto_closed);

        // Scheduled price should now be active
        $this->assertEquals('Active', $scheduledPrice->status);
        $this->assertNull($scheduledPrice->effective_to);
    }

    #[Test]
    public function activates_scheduled_price_effective_in_the_past()
    {
        $today = Carbon::today();
        $yesterday = $today->copy()->subDay();

        // Create active price
        $activePrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 50.00,
            'effective_from' => $today->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Create scheduled price for yesterday (missed activation)
        $scheduledPrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => $yesterday->toDateString(),
            'effective_to' => null,
            'status' => 'Scheduled',
            'created_by' => $this->user->id,
        ]);

        // Run command
        Artisan::call('prices:activate-scheduled');

        // Refresh models
        $activePrice->refresh();
        $scheduledPrice->refresh();

        // Old active price should be closed
        $this->assertEquals('Closed', $activePrice->status);

        // Scheduled price should now be active (even though it was yesterday)
        $this->assertEquals('Active', $scheduledPrice->status);
    }

    #[Test]
    public function does_not_activate_future_scheduled_prices()
    {
        $today = Carbon::today();
        $tomorrow = $today->copy()->addDay();

        // Create active price
        $activePrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 50.00,
            'effective_from' => $today->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Create scheduled price for tomorrow
        $scheduledPrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => $tomorrow->toDateString(),
            'effective_to' => null,
            'status' => 'Scheduled',
            'created_by' => $this->user->id,
        ]);

        // Run command
        Artisan::call('prices:activate-scheduled');

        // Refresh models
        $activePrice->refresh();
        $scheduledPrice->refresh();

        // Old active price should remain active
        $this->assertEquals('Active', $activePrice->status);
        $this->assertNull($activePrice->effective_to);

        // Scheduled price should remain scheduled
        $this->assertEquals('Scheduled', $scheduledPrice->status);
    }

    #[Test]
    public function handles_retail_and_wholesale_independently()
    {
        $today = Carbon::today();

        // Create active retail price
        $activeRetail = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 50.00,
            'effective_from' => $today->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Create active wholesale price
        $activeWholesale = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'wholesale',
            'price' => 45.00,
            'effective_from' => $today->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Create scheduled retail price for today
        $scheduledRetail = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => $today->toDateString(),
            'effective_to' => null,
            'status' => 'Scheduled',
            'created_by' => $this->user->id,
        ]);

        // Run command
        Artisan::call('prices:activate-scheduled');

        // Refresh models
        $activeRetail->refresh();
        $activeWholesale->refresh();
        $scheduledRetail->refresh();

        // Retail price should be closed
        $this->assertEquals('Closed', $activeRetail->status);

        // Wholesale price should remain active (no scheduled wholesale price)
        $this->assertEquals('Active', $activeWholesale->status);

        // Scheduled retail price should be active
        $this->assertEquals('Active', $scheduledRetail->status);
    }

    #[Test]
    public function sets_correct_effective_to_date_for_closed_price()
    {
        $today = Carbon::today();

        // Create active price
        $activePrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 50.00,
            'effective_from' => $today->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Create scheduled price for today
        $scheduledPrice = ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => $today->toDateString(),
            'effective_to' => null,
            'status' => 'Scheduled',
            'created_by' => $this->user->id,
        ]);

        // Run command
        Artisan::call('prices:activate-scheduled');

        // Refresh models
        $activePrice->refresh();

        // Old active price should have effective_to = yesterday
        $expectedEffectiveTo = $today->copy()->subDay()->toDateString();
        $this->assertEquals($expectedEffectiveTo, $activePrice->effective_to->toDateString());
    }

    #[Test]
    public function handles_no_scheduled_prices_gracefully()
    {
        // Create only active price, no scheduled prices
        ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 50.00,
            'effective_from' => Carbon::today()->copy()->subDays(5)->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'created_by' => $this->user->id,
        ]);

        // Run command
        $result = Artisan::call('prices:activate-scheduled');

        // Should complete successfully
        $this->assertEquals(0, $result);
    }
}
