<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductStage;
use Database\Seeders\Concerns\ReadsReferenceData;
use Illuminate\Database\Seeder;

/**
 * Seeds each product's own stages (sheet 02_stages, P001-S01…) — the flow diagram of its HACCP plan —
 * with the link to the stage that follows. Requires ProductSeeder. Upserts by stage code.
 */
class ProductStageSeeder extends Seeder
{
    use ReadsReferenceData;

    public function run(): void
    {
        $products = Product::query()->pluck('id', 'code');
        $now = now();
        $rows = [];

        foreach ($this->referenceRows('stages.json') as $row) {
            if (! isset($products[$row['product']])) {
                continue;
            }

            $rows[] = [
                'product_id' => $products[$row['product']],
                'code' => $row['code'],
                'sequence' => $row['sequence'],
                'name' => $this->translatedJson($row['name_ar']),
                'is_conditional' => $row['conditional'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            ProductStage::query()->upsert($chunk, ['code'], ['product_id', 'sequence', 'name', 'is_conditional', 'updated_at']);
        }

        // Next-stage links once every stage exists.
        $ids = ProductStage::query()->pluck('id', 'code');
        $links = [];

        foreach ($this->referenceRows('stages.json') as $row) {
            if (isset($ids[$row['code']])) {
                $links[$row['next'] !== null ? ($ids[$row['next']] ?? 0) : 0][] = $ids[$row['code']];
            }
        }

        foreach ($links as $nextId => $stageIds) {
            foreach (array_chunk($stageIds, 500) as $chunk) {
                ProductStage::query()->whereKey($chunk)->update(['next_stage_id' => $nextId === 0 ? null : $nextId]);
            }
        }
    }
}
