<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Inventory;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

class InventoryFactory extends Factory
{
    protected $model = Inventory::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'package_count' => 0,
            'business_id' => function (array $attributes) {
                $branch = \App\Models\Branch::find($attributes['branch_id']);

                return $branch?->business_id;
            },
            'last_updated_at' => now(),
        ];
    }
}
