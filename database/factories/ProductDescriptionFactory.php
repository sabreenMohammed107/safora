<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClientBranch;
use App\Models\Product;
use App\Models\ProductDescription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductDescription>
 */
class ProductDescriptionFactory extends Factory
{
    /**
     * Define the model's default state: a chilled product in a new branch.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::findOrFail($attributes['branch_id'])->client_id,
            'product_id' => Product::factory(),
            'ph' => 6.6,
            'shelf_life' => '7 days',
            'storage_conditions' => '0–4 °C',
            'version' => 1,
        ];
    }

    public function forBranch(ClientBranch $branch): static
    {
        return $this->state(fn (): array => ['client_id' => $branch->client_id, 'branch_id' => $branch->id]);
    }
}
