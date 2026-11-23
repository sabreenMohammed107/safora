<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StageHazardClass;
use App\Models\GeneralHazard;
use App\Models\ProductStage;
use App\Models\StageHazard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StageHazard>
 */
class StageHazardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stage_id' => ProductStage::factory(),
            'general_hazard_id' => GeneralHazard::factory(),
            'severity' => 4,
            'likelihood' => 2,
            'control_measure' => ['ar' => 'إجراء تحكم'],
            'plan_class' => StageHazardClass::Oprp,
            'justification' => null,
            'ccp_candidate' => false,
        ];
    }
}
