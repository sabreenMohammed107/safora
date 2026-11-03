<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProgramStatus;
use App\Models\HaccpCriticalLimit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HaccpCriticalLimit>
 */
class HaccpCriticalLimitFactory extends Factory
{
    /**
     * Define the model's default state: a chilled-storage temperature limit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'CL-'.fake()->unique()->numerify('9###'),
            'sector' => 'Dairy',
            'product' => ['ar' => 'حليب', 'en' => 'Milk'],
            'step' => ['ar' => 'التخزين المبرد', 'en' => 'Chilled storage'],
            'control_class' => 'CCP',
            'parameter' => ['ar' => 'درجة الحرارة', 'en' => 'Temperature'],
            'operator' => '<=',
            'value_min' => 4,
            'unit' => '°C',
            'critical_text' => ['ar' => 'درجة المنتج ≤4°C', 'en' => 'Product at ≤4°C'],
            'status' => ProgramStatus::Active,
        ];
    }
}
