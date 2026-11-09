<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClientBranch;
use App\Models\ProcessFlow;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProcessFlow>
 */
class ProcessFlowFactory extends Factory
{
    /**
     * Define the model's default state: a flow in a new branch, for a new product.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::findOrFail($attributes['branch_id'])->client_id,
            'product_id' => Product::factory(),
        ];
    }

    /**
     * The flow of a branch (and of that branch's company).
     */
    public function forBranch(ClientBranch $branch): static
    {
        return $this->state(fn (): array => ['client_id' => $branch->client_id, 'branch_id' => $branch->id]);
    }
}
