<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClientBranch;
use App\Models\Violation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Violation>
 */
class ViolationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::query()->findOrFail($attributes['branch_id'])->client_id,
            'code' => 'VIO-'.fake()->unique()->numerify('####'),
            'violator_number' => fake()->numerify('EMP-###'),
            'occurred_at' => now()->subHour(),
            'location' => 'منطقة التحضير',
            'description' => 'عدم ارتداء القفازات أثناء تحضير الطعام.',
            'status' => 'open',
        ];
    }
}
