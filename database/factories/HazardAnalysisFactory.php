<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Hazard;
use App\Models\HazardAnalysis;
use App\Models\ProcessFlow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HazardAnalysis>
 */
class HazardAnalysisFactory extends Factory
{
    /**
     * Define the model's default state: a whole-process row of a new flow, rated 4 × 2.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'process_flow_id' => ProcessFlow::factory(),
            'client_id' => fn (array $attributes): int => ProcessFlow::findOrFail($attributes['process_flow_id'])->client_id,
            'branch_id' => fn (array $attributes): int => ProcessFlow::findOrFail($attributes['process_flow_id'])->branch_id,            'hazard_id' => Hazard::factory(),
            'severity' => 4,
            'likelihood' => 2,
            'control_measures' => 'Approved supplier',
        ];
    }
}
