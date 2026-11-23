<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sector;
use Database\Seeders\Concerns\ReadsReferenceData;
use Illuminate\Database\Seeder;

/**
 * Seeds the 17 food sectors (SEC-01…SEC-17) of the seed workbook (sheet 09_sectors). The sector code is
 * the sector key.
 *
 * Older library data (critical limits, plan and trace templates, sector categories) still names the 28
 * prototype sectors; LEGACY_KEYS maps each of them to the workbook sector it was merged into.
 */
class SectorSeeder extends Seeder
{
    use ReadsReferenceData;

    /** @var array<string, string> prototype sector key => workbook sector code */
    public const array LEGACY_KEYS = [
        'Water/Ice' => 'SEC-01',
        'Beverages' => 'SEC-01',
        'Dairy' => 'SEC-02',
        'Cereals' => 'SEC-04',
        'Nuts/Seeds' => 'SEC-04',
        'Spices/Herbs' => 'SEC-04',
        'Bakery/Pasta' => 'SEC-05',
        'Chocolate/Sweets' => 'SEC-06',
        'Sugars/Honey' => 'SEC-06',
        'Meat/Poultry' => 'SEC-07',
        'Fish/Seafood' => 'SEC-08',
        'Vegetables' => 'SEC-09',
        'Fruits' => 'SEC-09',
        'Legumes' => 'SEC-09',
        'Canned/Acidified' => 'SEC-10',
        'Canned/Low-acid' => 'SEC-10',
        'Sauces/Condiments' => 'SEC-10',
        'Fermented' => 'SEC-10',
        'RTE/Catering' => 'SEC-11',
        'Frozen/RTE' => 'SEC-11',
        'Traditional' => 'SEC-11',
        'Fats/Oils' => 'SEC-12',
        'Eggs' => 'SEC-13',
        'Ingredients' => 'SEC-14',
        'General Food' => 'SEC-14',
        'Dried Fruit' => 'SEC-15',
        'Infant/Dietetic' => 'SEC-16',
        'Plant Protein' => 'SEC-17',
    ];

    /**
     * The workbook sector key for a prototype sector key (or the key itself when it is already current).
     */
    public static function key(string $legacyKey): string
    {
        return self::LEGACY_KEYS[$legacyKey] ?? $legacyKey;
    }

    public function run(): void
    {
        foreach ($this->referenceRows('sectors.json') as $row) {
            Sector::updateOrCreate(['key' => $row['code']], ['name' => $this->translated($row['name_ar']), 'active' => true]);
        }
    }
}
