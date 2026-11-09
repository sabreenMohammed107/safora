<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HaccpTeamRole;
use App\Models\ClientBranch;
use App\Models\HaccpTeamMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HaccpTeamMember>
 */
class HaccpTeamMemberFactory extends Factory
{
    /**
     * Define the model's default state: a quality member of a new branch, not linked to an account.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => ClientBranch::factory(),
            'client_id' => fn (array $attributes): int => ClientBranch::findOrFail($attributes['branch_id'])->client_id,
            'name' => fake()->name(),
            'role' => HaccpTeamRole::Quality,
            'job_title' => 'Quality manager',
            'qualification' => 'HACCP level 3',
            'training_expires_on' => now()->addYear()->toDateString(),
        ];
    }

    public function forBranch(ClientBranch $branch): static
    {
        return $this->state(fn (): array => ['client_id' => $branch->client_id, 'branch_id' => $branch->id]);
    }

    public function leader(): static
    {
        return $this->state(fn (): array => ['role' => HaccpTeamRole::Leader]);
    }
}
