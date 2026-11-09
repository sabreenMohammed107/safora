<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Hazard;
use App\Models\HazardAssociation;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Models\Sector;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HazardAssociation>
 */
class HazardAssociationFactory extends Factory
{
    /**
     * Define the model's default state: a hazard for every product of a sector, over the whole process.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hazard_id' => Hazard::factory(),
            'sector_id' => Sector::factory(),
            'default_severity' => 4,
            'default_likelihood' => 2,
            'typical_controls' => ['ar' => 'مورد معتمد', 'en' => 'Approved supplier'],
            'reference' => 'Codex CXC 1-1969',
        ];
    }

    /**
     * Only for one product (in that product's sector).
     */
    public function forProduct(Product $product): static
    {
        return $this->state(fn (): array => ['sector_id' => $product->sector_id, 'product_id' => $product->id]);
    }

    public function atStep(ProcessStepType $stepType): static
    {
        return $this->state(fn (): array => ['step_type_id' => $stepType->id]);
    }
}
