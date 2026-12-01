<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Admin;
use App\Models\AssistantConversation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AssistantConversation>
 */
class AssistantConversationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token' => Str::random(40),
            'admin_id' => Admin::factory(),
            'locale' => 'ar',
            'messages' => [],
        ];
    }
}
