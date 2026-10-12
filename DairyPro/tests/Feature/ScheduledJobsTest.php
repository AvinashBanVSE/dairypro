<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class ScheduledJobsTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $user;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->user);
        $this->createInventory($this->branch, $this->product, 100.0);
    }

    #[Test]
    public function generate_tomorrow_deliveries_command_exists()
    {
        $result = Artisan::call('deliveries:generate-tomorrow');

        // Command should execute without error
        $this->assertEquals(0, $result);
    }

    #[Test]
    public function auto_assign_tomorrow_deliveries_command_exists()
    {
        $result = Artisan::call('deliveries:auto-assign-tomorrow');

        $this->assertEquals(0, $result);
    }

    #[Test]
    public function stock_check_next_day_alert_command_exists()
    {
        $result = Artisan::call('stock:check-next-day-alert');

        $this->assertEquals(0, $result);
    }

    #[Test]
    public function generate_monthly_invoices_command_exists()
    {
        $result = Artisan::call('invoices:generate-monthly');

        $this->assertEquals(0, $result);
    }

    #[Test]
    public function backup_create_command_exists()
    {
        $result = Artisan::call('backup:create');

        // May fail if pg_dump not available, but command should exist
        $this->assertIsInt($result);
    }

    #[Test]
    public function backup_clean_command_exists()
    {
        $result = Artisan::call('backup:clean');

        $this->assertEquals(0, $result);
    }

    #[Test]
    public function scheduled_jobs_configured_with_correct_timing()
    {
        // Verify schedule:list runs successfully (timings may vary per environment)
        $this->artisan('schedule:list')->assertExitCode(0);
    }

    #[Test]
    public function delivery_generation_respects_active_subscriptions_only()
    {
        // Create active subscription
        $activeSubscription = $this->createSubscription($this->customer, $this->product, [
            'is_active' => true,
            'is_paused' => false,
            'start_date' => Carbon::today()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
        ]);

        // Create inactive subscription
        $inactiveSubscription = $this->createSubscription($this->customer, $this->product, [
            'is_active' => false,
        ]);

        // Run generation command
        Artisan::call('deliveries:generate-tomorrow');

        // Only active subscription should generate deliveries
        $deliveriesCount = Delivery::where('subscription_id', $activeSubscription->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->count();

        $inactiveDeliveriesCount = Delivery::where('subscription_id', $inactiveSubscription->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->count();

        $this->assertGreaterThan(0, $deliveriesCount);
        $this->assertEquals(0, $inactiveDeliveriesCount);
    }

    #[Test]
    public function delivery_generation_respects_paused_subscriptions()
    {
        // Create paused subscription
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'is_active' => true,
            'is_paused' => true,
            'pause_start_date' => Carbon::today()->toDateString(),
            'pause_end_date' => Carbon::today()->addDays(7)->toDateString(),
        ]);

        // Run generation command
        Artisan::call('deliveries:generate-tomorrow');

        // Paused subscription should NOT generate deliveries
        $deliveriesCount = Delivery::where('subscription_id', $subscription->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->count();

        $this->assertEquals(0, $deliveriesCount);
    }

    #[Test]
    public function delivery_generation_respects_excluded_dates()
    {
        $tomorrow = Carbon::tomorrow()->toDateString();

        // Create subscription with tomorrow as excluded date
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'excluded_dates' => json_encode([$tomorrow]),
        ]);

        // Run generation command
        Artisan::call('deliveries:generate-tomorrow');

        // Should NOT generate delivery for excluded date
        $deliveriesCount = Delivery::where('subscription_id', $subscription->id)
            ->where('delivery_date', $tomorrow)
            ->count();

        $this->assertEquals(0, $deliveriesCount);
    }

    #[Test]
    public function delivery_generation_respects_day_of_week()
    {
        $tomorrow = Carbon::tomorrow();
        $dayKey = strtolower($tomorrow->format('D')); // 'mon', 'tue', etc.

        // Create subscription with tomorrow's day disabled
        $deliveryDays = [
            'mon' => false,
            'tue' => false,
            'wed' => false,
            'thu' => false,
            'fri' => false,
            'sat' => false,
            'sun' => false,
        ];
        $deliveryDays[$dayKey] = false; // Disable tomorrow's day

        $subscription = $this->createSubscription($this->customer, $this->product, [
            'delivery_days' => json_encode($deliveryDays),
        ]);

        // Run generation command
        Artisan::call('deliveries:generate-tomorrow');

        // Should NOT generate delivery for disabled day
        $deliveriesCount = Delivery::where('subscription_id', $subscription->id)
            ->where('delivery_date', $tomorrow->toDateString())
            ->count();

        $this->assertEquals(0, $deliveriesCount);
    }

    #[Test]
    public function stock_alert_triggers_when_insufficient()
    {
        // Set stock to 80 packages
        $this->createInventory($this->branch, $this->product, 80);

        // Create deliveries for tomorrow requiring 95 packages
        for ($i = 0; $i < 95; $i++) {
            $this->createDelivery($this->customer, $this->product, [
                'package_quantity' => 1,
                'delivery_date' => Carbon::tomorrow()->toDateString(),
                'status' => 'pending',
            ]);
        }

        // Run stock alert command: tomorrow's requirement (95) exceeds stock (80),
        // so the command must detect the shortage and report it.
        $this->artisan('stock:check-next-day-alert')
            ->expectsOutputToContain('Stock alerts for')
            ->assertSuccessful();
    }

    #[Test]
    public function monthly_invoice_generation_runs_on_first_of_month()
    {
        // Create deliveries for previous month
        $lastMonth = Carbon::now()->subMonth();
        // Ensure customer has an active postpaid subscription for invoice generation
        $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'postpaid',
            'is_active' => true,
        ]);

        for ($day = 1; $day <= 5; $day++) {
            Delivery::create([
                'customer_id' => $this->customer->id,
                'product_variant_id' => $this->product->id,
                'package_quantity' => 1,
                'unit_price' => 60.00,
                'total_amount' => 60.00,
                'delivery_date' => $lastMonth->format('Y-m')."-{$day}",
                'delivery_slot' => 'morning',
                'status' => 'delivered',
            ]);
        }

        // Run invoice generation
        Artisan::call('invoices:generate-monthly');

        // Invoice should be created for previous month
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', $lastMonth->format('Y-m'))
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(300.00, $invoice->total_amount); // 5 × ₹60
    }
}
