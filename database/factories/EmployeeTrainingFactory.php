<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeTraining>
 */
class EmployeeTrainingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'client_id' => fn (array $attributes): int => Employee::query()->findOrFail($attributes['employee_id'])->client_id,
            'training_course_id' => TrainingCourse::factory(),
            'trained_on' => today()->subMonth(),
            'provider' => 'مركز تدريب معتمد',
            'result' => 'passed',
            'expires_on' => today()->addMonths(11),
        ];
    }
}
