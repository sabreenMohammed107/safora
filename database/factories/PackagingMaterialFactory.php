<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PackagingType;
use App\Models\Client;
use App\Models\PackagingMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackagingMaterial>
 */
class PackagingMaterialFactory extends Factory
{
    /**
     * Define the model's default state: a food-contact plastic pack.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'code' => 'PK-'.fake()->unique()->numerify('9##'),
            'name' => fake()->words(2, true),
            'material_type' => PackagingType::Plastic,
            'food_contact' => true,
            'closure_system' => 'Heat seal',
            'active' => true,
        ];
    }
}
