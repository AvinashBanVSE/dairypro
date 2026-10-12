<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

class DeliveryFactory extends Factory
{
    protected $model = Delivery::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'subscription_id' => null,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'assigned_to' => null,
            'status' => 'pending',
            'completed_at' => null,
            'gps_latitude' => null,
            'gps_longitude' => null,
            'gps_captured' => false,
            'delivery_note' => null,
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
