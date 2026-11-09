<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Models\ProcessStepType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProcessStep>
 */
class ProcessStepFactory extends Factory
{
    /**
     * Define the model's default state: a free step (no standard type).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'process_flow_id' => ProcessFlow::factory(),
            'sequence' => fake()->numberBetween(1, 50),
            'name' => ['ar' => 'خطوة '.fake()->word(), 'en' => fake()->words(2, true)],
        ];
    }

    public function ofType(ProcessStepType $stepType): static
    {
        return $this->state(fn (): array => ['step_type_id' => $stepType->id, 'name' => $stepType->getTranslations('name')]);
    }
}
