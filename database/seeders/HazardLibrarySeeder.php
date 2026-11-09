<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\HazardGroup;
use App\Models\HaccpPlanRef;
use App\Models\Hazard;
use App\Services\Haccp\HazardAssociationImporter;
use Illuminate\Database\Seeder;

/**
 * Moves the hazard register from haccp_plan_refs (key `hazards`, written by HaccpLibrarySeeder) into the
 * relational `hazards` table, then builds the standard step types and initial hazard associations.
 * Requires SectorSeeder, SectorCategorySeeder and HaccpLibrarySeeder. Existing hazards — including
 * ones an admin deleted — are left as they are, so running it again changes nothing.
 */
class HazardLibrarySeeder extends Seeder
{
    public function run(HazardAssociationImporter $importer): void
    {
        foreach (HaccpPlanRef::rows('hazards') as $row) {
            $group = HazardGroup::tryFrom((string) ($row['group'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));

            if ($group === null || $code === '') {
                continue;
            }

            Hazard::withTrashed()->firstOrCreate(['code' => $code], [
                'group' => $group,
                'name' => $this->translations($row['name'] ?? null),
                'sub_type' => $this->translations($row['subtype'] ?? null),
            ]);
        }

        $importer->import();
    }

    /**
     * A register cell as a translation array, without blank locales.
     *
     * @return array<string, string>
     */
    private function translations(mixed $value): array
    {
        $value = is_array($value) ? $value : ['ar' => (string) $value];

        return array_filter(array_map(fn (mixed $text): string => trim((string) $text), $value), fn (string $text): bool => $text !== '');
    }
}
