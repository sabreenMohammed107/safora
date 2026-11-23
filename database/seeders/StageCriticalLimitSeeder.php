<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\StageHazardClass;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use Database\Seeders\Concerns\ReadsReferenceData;
use Illuminate\Database\Seeder;

/**
 * Seeds the critical limits of the seed workbook (sheet 06_critical_limits), each linked to its stage
 * hazard (the general hazard at that product stage). Requires GeneralHazardSeeder. Upserts by code.
 */
class StageCriticalLimitSeeder extends Seeder
{
    use ReadsReferenceData;

    public function run(): void
    {
        $stageHazards = StageHazard::query()
            ->join('product_stages', 'product_stages.id', '=', 'stage_hazards.stage_id')
            ->join('general_hazards', 'general_hazards.id', '=', 'stage_hazards.general_hazard_id')
            ->get(['stage_hazards.id', 'product_stages.code as stage_code', 'general_hazards.code as hazard_code'])
            ->mapWithKeys(fn (StageHazard $row): array => [$row->stage_code.'|'.$row->hazard_code => $row->id]);

        $now = now();
        $rows = [];

        foreach ($this->referenceRows('critical_limits.json') as $row) {
            $stageHazardId = $stageHazards[$row['stage'].'|'.$row['hazard']] ?? null;

            if ($stageHazardId === null) {
                continue;
            }

            $rows[] = [
                'stage_hazard_id' => $stageHazardId,
                'code' => $row['code'],
                'card' => $row['card'],
                'option_no' => $row['option'],
                'control_class' => StageHazardClass::tryFrom($row['control_class'])?->value,
                'option_label' => $this->translatedJson($row['option_label']),
                'parameter' => $this->translatedJson($row['parameter']),
                'operator' => $this->nullable($row['operator']),
                'target_value' => $row['target_value'],
                'value2' => $row['value2'],
                'unit' => $this->nullable($row['unit']),
                'time_operator' => $this->nullable($row['time_operator']),
                'time_value' => $row['time_value'],
                'time_unit' => $this->nullable($row['time_unit']),
                'deviation_rule' => $this->nullable($row['deviation_rule']),
                'operating_limit' => $this->nullable($row['operating_limit']),
                'gauge_min' => $row['gauge_min'],
                'gauge_max' => $row['gauge_max'],
                'limit_text' => $this->translatedJson($row['limit_text']),
                'ref_code' => $this->nullable($row['ref_code']),
                'ref_product_scope' => $this->translatedJson($row['ref_product_scope']),
                'source' => $this->nullable($row['source']),
                'is_default' => $row['is_default'],
                'reference_note' => $this->translatedJson($row['reference_note']),
                'eib_reference' => $this->translatedJson($row['eib_reference']),
                'monitoring' => $this->translatedJson($row['monitoring']),
                'responsible' => $this->translatedJson($row['responsible']),
                'correction' => $this->translatedJson($row['correction']),
                'verification' => $this->translatedJson($row['verification']),
                'record_code_pattern' => $this->nullable($row['record_code_pattern']),
                'status' => $this->translatedJson($row['status']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $columns = array_values(array_diff(array_keys($rows[0] ?? []), ['code', 'created_at']));

        foreach (array_chunk($rows, 300) as $chunk) {
            StageCriticalLimit::query()->upsert($chunk, ['code'], $columns);
        }
    }
}
