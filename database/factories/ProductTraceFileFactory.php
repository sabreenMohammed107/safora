<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductTraceFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductTraceFile>
 */
class ProductTraceFileFactory extends Factory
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
            'notes' => 'ملف تتبع',
            'records' => array_fill_keys(['tr01', 'tr02', 'tr03', 'tr04', 'tr05', 'tr06', 'tr07', 'tr08', 'tr09', 'tr10', 'tr11'], []),
        ];
    }
}
