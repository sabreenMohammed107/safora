<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TrainingAudience;
use App\Models\Client;
use App\Models\TrainingCourse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingCourse>
 */
class TrainingCourseFactory extends Factory
{
    /**
     * A SAFORA library course; use `forClient()` for a company's own.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => null,
            'code' => 'TRN-'.fake()->unique()->numerify('9##'),
            'name' => ['ar' => 'دورة '.fake()->word(), 'en' => 'Course '.fake()->word()],
            'validity_months' => 12,
            'audience' => TrainingAudience::Everyone,
            'sort_order' => 50,
            'active' => true,
        ];
    }

    public function forClient(Client $client): static
    {
        return $this->state(fn (): array => [
            'client_id' => $client->getKey(),
            'code' => 'CT-'.fake()->unique()->numerify('##'),
            'audience' => TrainingAudience::Optional,
        ]);
    }
}
