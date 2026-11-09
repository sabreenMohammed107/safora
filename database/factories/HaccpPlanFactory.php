<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HaccpPlanStatus;
use App\Models\ClientBranch;
use App\Models\HaccpPlan;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HaccpPlan>
 */
class HaccpPlanFactory extends Factory
{
    /**
     * Define the model's default state: a draft plan in a new branch.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::findOrFail($attributes['branch_id'])->client_id,
            'product_id' => Product::factory(),
            'status' => HaccpPlanStatus::Draft,
            'version' => 0,
        ];
    }

    public function forBranch(ClientBranch $branch): static
    {
        return $this->state(fn (): array => ['client_id' => $branch->client_id, 'branch_id' => $branch->id]);
    }
}
