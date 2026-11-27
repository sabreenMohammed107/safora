<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\BranchProductPlan;
use App\Models\ClientBranch;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BranchProductPlan>
 */
class BranchProductPlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::query()->findOrFail($attributes['branch_id'])->client_id,
            'product_id' => Product::factory(),
            'data' => ['stages' => [], 'hazards' => [], 'limits' => []],
            'base_signature' => sha1('[]'),
        ];
    }
}
