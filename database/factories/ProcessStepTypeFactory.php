<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProcessStepType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProcessStepType>
 */
class ProcessStepTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('step_####'),
            'name' => ['ar' => 'خطوة '.fake()->word(), 'en' => fake()->words(2, true)],
            'sort_order' => 0,
        ];
    }
}
