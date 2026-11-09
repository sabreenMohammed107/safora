<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CcpReading;
use App\Models\HaccpPlanControl;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CcpReading>
 */
class CcpReadingFactory extends Factory
{
    /**
     * Define the model's default state: a reading within the limit, taken now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'haccp_plan_control_id' => HaccpPlanControl::factory(),
            'client_id' => fn (array $attributes): int => HaccpPlanControl::findOrFail($attributes['haccp_plan_control_id'])->plan->client_id,
            'branch_id' => fn (array $attributes): int => HaccpPlanControl::findOrFail($attributes['haccp_plan_control_id'])->plan->branch_id,
            'value' => 74,
            'within_limit' => true,
            'recorded_at' => now(),
        ];
    }
}
