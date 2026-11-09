<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Allergen;
use App\Models\Client;
use App\Models\RawMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawMaterial>
 */
class RawMaterialFactory extends Factory
{
    /**
     * Define the model's default state: an allergen-free ingredient.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'code' => 'RM-'.fake()->unique()->numerify('9##'),
            'name' => fake()->words(2, true),
            'supplier' => fake()->company(),
            'origin' => fake()->country(),
            'allergens' => [],
            'active' => true,
        ];
    }

    public function withAllergens(Allergen ...$allergens): static
    {
        return $this->state(fn (): array => ['allergens' => $allergens]);
    }
}
