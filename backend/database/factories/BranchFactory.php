<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Helpers\DateHelper;
use App\Models\Branch;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => $this->faker->company().' Branch',
            'code' => strtoupper($this->faker->bothify('BR####')),
            'address' => $this->faker->address(),
            'phone' => $this->faker->numerify('9#########'),
            'latitude' => null,
            'longitude' => null,
            'timezone' => DateHelper::TIMEZONE,
            'is_active' => true,
        ];
    }
}
