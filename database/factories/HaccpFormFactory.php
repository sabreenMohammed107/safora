<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Services\Forms\FormConfigNormalizer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HaccpForm>
 */
class HaccpFormFactory extends Factory
{
    /**
     * Define the model's default state: an active EIB log with one specialist column.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'PRP-'.fake()->unique()->numerify('9#-F##'),
            'program_id' => HaccpProgram::factory(),
            'title' => ['ar' => 'سجل '.fake()->word(), 'en' => fake()->words(2, true)],
            'frequency' => ['ar' => 'يومي', 'en' => 'Daily'],
            'status' => ProgramStatus::Active,
            'layout_type' => FormLayout::EibLog,
            'config' => FormConfigNormalizer::blank(FormLayout::EibLog),
            'sort_order' => 0,
        ];
    }

    public function layout(FormLayout $layout): static
    {
        return $this->state(fn (): array => ['layout_type' => $layout, 'config' => FormConfigNormalizer::blank($layout)]);
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => ProgramStatus::Draft]);
    }
}
