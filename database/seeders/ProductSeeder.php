<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Sector;
use App\Models\StorageType;
use Database\Seeders\Concerns\ReadsReferenceData;
use Illuminate\Database\Seeder;

/**
 * Seeds the 360-product library of the seed workbook (sheet 01_products), each linked to one sector and
 * one storage type. Its stages come from ProductStageSeeder. Requires SectorSeeder and StorageTypeSeeder.
 */
class ProductSeeder extends Seeder
{
    use ReadsReferenceData;

    public function run(): void
    {
        $sectors = Sector::query()->pluck('id', 'key');
        $storageTypes = StorageType::query()->pluck('id', 'code');

        foreach ($this->referenceRows('products.json') as $row) {
            Product::updateOrCreate(['code' => $row['code']], [
                'batch_code' => $row['batch_code'] !== '' ? $row['batch_code'] : null,
                'sector_id' => $sectors[$row['sector']],
                'storage_type_id' => $storageTypes[$row['storage']] ?? null,
                'name' => $this->translated($row['name_ar']),
                'activity' => $this->translated($row['activity']),
                'recall_example' => $this->translated($row['recall_example']),
                'active' => true,
            ]);
        }
    }
}
