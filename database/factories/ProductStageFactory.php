<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductStage>
 */
class ProductStageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'code' => 'P'.fake()->unique()->numberBetween(5000, 9999).'-S01',
            'sequence' => 1,
            'name' => ['ar' => 'مرحلة '.fake()->word(), 'en' => fake()->words(2, true)],
            'next_stage_id' => null,
            'is_conditional' => false,
        ];
    }
}
