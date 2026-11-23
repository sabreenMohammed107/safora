<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HazardGroup;
use App\Models\GeneralHazard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeneralHazard>
 */
class GeneralHazardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'LH-'.fake()->unique()->numerify('9#'),
            'group' => HazardGroup::Biological,
            'name' => ['ar' => 'خطر '.fake()->word(), 'en' => fake()->words(3, true)],
            'active' => true,
        ];
    }
}
