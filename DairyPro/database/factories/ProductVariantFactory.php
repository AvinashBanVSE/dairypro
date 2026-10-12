<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\Subcategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'subcategory_id' => function (array $attributes) {
                $branch = Branch::find($attributes['branch_id']);

                $category = Category::create([
                    'name' => 'Factory Category '.strtoupper(Str::random(4)),
                    'branch_id' => $branch->id,
                    'business_id' => $branch->business_id,
                ]);

                $subcategory = Subcategory::create([
                    'category_id' => $category->id,
                    'name' => 'Factory Subcategory '.strtoupper(Str::random(4)),
                    'branch_id' => $branch->id,
                    'business_id' => $branch->business_id,
                ]);

                return $subcategory->id;
            },
            'sku' => 'SKU'.strtoupper(Str::random(6)),
            'name' => $this->faker->words(3, true),
            'packaging_type' => 'Poly Pack',
            'content_quantity' => 1.0,
            'content_unit' => 'L',
            'hsn_code' => '0401',
            'reorder_level' => 10,
            'is_active' => true,
            'business_id' => function (array $attributes) {
                $branch = \App\Models\Branch::find($attributes['branch_id']);

                return $branch?->business_id;
            },
        ];
    }
}
