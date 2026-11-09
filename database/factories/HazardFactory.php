<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HazardGroup;
use App\Models\Hazard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hazard>
 */
class HazardFactory extends Factory
{
    /**
     * Define the model's default state: a biological hazard.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'HZ-B-'.fake()->unique()->numerify('9##'),
            'group' => HazardGroup::Biological,
            'sub_type' => ['ar' => 'ممرض', 'en' => 'Pathogen'],
            'name' => ['ar' => 'خطر '.fake()->word(), 'en' => fake()->words(2, true)],
            'source' => 'Codex CXC 1-1969',
            'typical_severity' => 4,
        ];
    }

    public function inGroup(HazardGroup $group): static
    {
        return $this->state(fn (): array => [
            'code' => 'HZ-'.$group->codePrefix().'-'.fake()->unique()->numerify('9##'),
            'group' => $group,
        ]);
    }
}
