<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StageHazardClass;
use App\Models\RiskClassRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RiskClassRule>
 */
class RiskClassRuleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'min_score' => 1,
            'max_score' => RiskClassRule::MAX_SCORE,
            'plan_class' => StageHazardClass::Prp,
        ];
    }

    /**
     * A band from $min to $max that gets $class (null = None).
     */
    public function band(int $min, int $max, ?StageHazardClass $class): static
    {
        return $this->state(['min_score' => $min, 'max_score' => $max, 'plan_class' => $class]);
    }
}
