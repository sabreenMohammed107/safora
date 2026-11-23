<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\StorageType;
use Database\Seeders\Concerns\ReadsReferenceData;
use Illuminate\Database\Seeder;

/**
 * Seeds the storage types (DRY, CHILLED, FROZEN…) of the seed workbook (sheet 10_storage_types).
 */
class StorageTypeSeeder extends Seeder
{
    use ReadsReferenceData;

    public function run(): void
    {
        foreach ($this->referenceRows('storage_types.json') as $index => $row) {
            StorageType::updateOrCreate(['code' => $row['code']], [
                'name' => $this->translated($row['name_ar']),
                'sort_order' => $index + 1,
                'active' => true,
            ]);
        }
    }
}
