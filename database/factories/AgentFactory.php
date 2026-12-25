<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Agent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Agent>
 */
class AgentFactory extends Factory
{
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('+966 5# ### ####'),
            'city' => fake()->city(),
            'password' => static::$password ??= Hash::make('password'),
            'locale' => 'ar',
            'active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * A team member of the given main account.
     */
    public function memberOf(Agent $agency): static
    {
        return $this->state(fn (): array => ['parent_id' => $agency->getKey()]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
