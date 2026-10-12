<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'customer_code' => strtoupper($this->faker->bothify('CUST####')),
            'name' => $this->faker->name(),
            'phone' => $this->faker->unique()->numerify('9#########'),
            'alternate_phone' => null,
            'address' => $this->faker->address(),
            'latitude' => null,
            'longitude' => null,
            'customer_type' => 'retail',
            'current_balance' => 0,
            'is_active' => true,
            'join_date' => now()->toDateString(),
            'business_id' => function (array $attributes) {
                $branch = \App\Models\Branch::find($attributes['branch_id']);

                return $branch?->business_id;
            },
        ];
    }
}
