<?php

namespace Database\Factories;

use App\Enums\ActiveStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('PR-###'),
            'name' => fake()->words(3, true),
            'category_id' => Category::factory(),
            'description' => fake()->sentence(),
            'short_description' => fake()->sentence(),
            'catalog_price' => fake()->numberBetween(100000, 2000000),
            'specifications' => [],
            'status' => ActiveStatus::Active->value,
            'is_featured' => false,
            'sort_order' => 0,
        ];
    }
}
