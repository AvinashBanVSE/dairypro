<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'package_quantity' => 1,
            'billing_type' => 'postpaid',
            'delivery_schedule_type' => 'custom',
            'delivery_base_type' => null,
            'interval_days' => null,
            'last_delivery_date' => null,
            'next_delivery_date' => null,
            'price_type' => 'retail',
            'delivery_slot' => 'morning',
            'delivery_days' => ['mon' => true, 'tue' => true, 'wed' => true, 'thu' => true, 'fri' => true, 'sat' => true, 'sun' => false],
            'excluded_dates' => [],
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'auto_renew' => true,
            'is_active' => true,
            'is_paused' => false,
            'pause_start_date' => null,
            'pause_end_date' => null,
            'branch_id' => function (array $attributes) {
                $customer = \App\Models\Customer::find($attributes['customer_id']);

                return $customer?->branch_id ?? \App\Models\Branch::factory()->create()->id;
            },
            'business_id' => function (array $attributes) {
                $customer = \App\Models\Customer::find($attributes['customer_id']);

                return $customer?->business_id;
            },
        ];
    }
}
