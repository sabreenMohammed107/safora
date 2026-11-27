<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductPlanDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductPlanDetail>
 */
class ProductPlanDetailFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'version' => '01',
            'issue_date' => '01/01/2026',
            'review_cycle' => 'سنوياً وعند أي تغيير',
            'scope' => null,
            'doc_status' => null,
            'description' => [],
            'extra_rows' => [],
            'raw_materials' => null,
        ];
    }
}
