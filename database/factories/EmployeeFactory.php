<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EmployeeCategory;
use App\Models\ClientBranch;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::query()->findOrFail($attributes['branch_id'])->client_id,
            'code' => 'EMP-'.fake()->unique()->numerify('###'),
            'name' => fake()->name(),
            'job_title' => 'طاهٍ',
            'category' => EmployeeCategory::FoodHandler,
            'handles_food' => true,
            'is_food_safety_officer' => false,
            'active' => true,
        ];
    }

    public function forBranch(ClientBranch $branch): static
    {
        return $this->state(fn (): array => ['branch_id' => $branch->getKey(), 'client_id' => $branch->client_id]);
    }
}
