<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StageHazardClass;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StageCriticalLimit>
 */
class StageCriticalLimitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $card = 'LC-'.fake()->unique()->numerify('9###');

        return [
            'stage_hazard_id' => StageHazard::factory(),
            'code' => $card.'-1',
            'card' => $card,
            'option_no' => 1,
            'control_class' => StageHazardClass::Ccp,
            'option_label' => ['ar' => 'البسترة'],
            'parameter' => ['ar' => 'درجة الحرارة'],
            'operator' => '>=',
            'target_value' => 72,
            'unit' => '°C',
            'time_operator' => '>=',
            'time_value' => 15,
            'time_unit' => 's',
            'is_default' => true,
            'monitoring' => ['ar' => 'قياس لكل دفعة'],
        ];
    }
}
