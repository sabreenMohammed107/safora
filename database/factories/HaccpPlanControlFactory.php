<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\HaccpPlan;
use App\Models\HaccpPlanControl;
use App\Models\HazardAnalysis;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HaccpPlanControl>
 */
class HaccpPlanControlFactory extends Factory
{
    /**
     * Define the model's default state: a complete control plan with a typed limit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'haccp_plan_id' => HaccpPlan::factory(),
            'hazard_analysis_id' => HazardAnalysis::factory(),
            'limit_text' => '≥ 72 °C for 15 s',
            'monitoring_what' => 'Core temperature',
            'monitoring_how' => 'Calibrated probe',
            'monitoring_frequency' => 'Every batch',
            'corrective_action' => 'Hold the batch and re-process',
            'verification' => 'Daily record review',
            'records' => 'CCP-1 log',
        ];
    }
}
