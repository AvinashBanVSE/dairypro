<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class BusinessFactory extends Factory
{
    protected $model = Business::class;

    public function definition(): array
    {
        return [
            'business_name' => $this->faker->company().' '.strtoupper(Str::random(4)),
            'business_code' => 'BUS'.strtoupper(Str::random(6)),
            'contact_person' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->numerify('9#########'),
            'address' => $this->faker->address(),
            'business_type' => 'dairy',
            'subscription_plan' => 'basic',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
            'is_active' => true,
            'settings' => [],
        ];
    }
}
