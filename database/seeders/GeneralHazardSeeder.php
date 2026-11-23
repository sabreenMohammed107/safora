<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use App\Models\GeneralHazard;
use App\Models\Hazard;
use App\Models\ProductStage;
use App\Models\StageHazard;
use Database\Seeders\Concerns\ReadsReferenceData;
use Illuminate\Database\Seeder;

/**
 * Seeds the general hazard library (LH-01…, sheet 03_hazard_library) with its links to the Saudi hazard
 * register, and the hazards expected at each product stage (sheet 04_stage_hazards) with S, L and class.
 * Requires HazardLibrarySeeder (HZ-… codes) and ProductStageSeeder.
 */
class GeneralHazardSeeder extends Seeder
{
    use ReadsReferenceData;

    private const array GROUPS = [
        'B' => HazardGroup::Biological,
        'C' => HazardGroup::Chemical,
        'P' => HazardGroup::Physical,
        'A' => HazardGroup::Allergen,
    ];

    public function run(): void
    {
        $saudiHazards = Hazard::query()->pluck('id', 'code');
        $hazardIds = [];

        foreach ($this->referenceRows('general_hazards.json') as $row) {
            $hazard = GeneralHazard::updateOrCreate(['code' => $row['code']], [
                'group' => self::GROUPS[$row['type']] ?? null,
                'name' => $this->translated($row['name_ar']),
                'active' => true,
            ]);

            $hazard->saudiHazards()->sync($saudiHazards->only($row['saudi_codes'])->values());
            $hazardIds[$row['code']] = $hazard->id;
        }

        $stageIds = ProductStage::query()->pluck('id', 'code');
        $now = now();
        $rows = [];

        foreach ($this->referenceRows('stage_hazards.json') as $row) {
            if (! isset($stageIds[$row['stage']], $hazardIds[$row['hazard']])) {
                continue;
            }

            $rows[] = [
                'stage_id' => $stageIds[$row['stage']],
                'general_hazard_id' => $hazardIds[$row['hazard']],
                'severity' => $row['severity'],
                'likelihood' => $row['likelihood'],
                'control_measure' => $this->translatedJson($row['control_measure']),
                'plan_class' => StageHazardClass::tryFrom((string) $row['plan_class'])?->value,
                'justification' => $this->translatedJson($row['justification']),
                'ccp_candidate' => $row['ccp_candidate'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            StageHazard::query()->upsert($chunk, ['stage_id', 'general_hazard_id'], ['severity', 'likelihood', 'control_measure', 'plan_class', 'justification', 'ccp_candidate', 'updated_at']);
        }
    }
}
