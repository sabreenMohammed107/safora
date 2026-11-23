<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StorageType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StorageType>
 */
class StorageTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('STORE_####'),
            'name' => ['ar' => 'تخزين '.fake()->word(), 'en' => fake()->words(2, true)],
            'sort_order' => 0,
            'active' => true,
        ];
    }
}
