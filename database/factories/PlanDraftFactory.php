<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Admin;
use App\Models\PlanDraft;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlanDraft>
 */
class PlanDraftFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'DRF-'.fake()->unique()->numerify('9###'),
            'admin_id' => Admin::factory(),
            'status' => PlanDraft::STATUS_DRAFT,
            'source' => PlanDraft::SOURCE_CHAT,
            'data' => PlanDraftBuilder::emptyData(['ar' => 'منتج '.fake()->word()]),
        ];
    }
}
