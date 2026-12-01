<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsWorkbook;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Converts the SAFORA seed workbook (docs/seed/SAFORA_Seed_v*.xlsx) into the JSON files the reference
 * seeders read (database/seeders/data/reference/). Run it again whenever a new workbook version arrives,
 * then re-seed. Only the Arabic source text is exported; English names come from translations_en.csv.
 *
 * Since v7 every product (HACCP plan) has its own stages (P001-S01…); there are no process templates.
 */
#[Signature('safora:seed:export {path=docs/seed/SAFORA_Seed_v7.xlsx : The workbook to read}')]
#[Description('Export the SAFORA seed workbook into database/seeders/data/reference/*.json')]
class ExportSeedWorkbook extends Command
{
    use ReadsWorkbook;

    public const string OUTPUT_DIRECTORY = 'database/seeders/data/reference';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = base_path($this->argument('path'));

        if (! is_file($path)) {
            $this->error("Workbook not found: {$path}");

            return self::FAILURE;
        }

        $sheets = $this->readWorkbook($path);

        $files = [
            'sectors.json' => $this->sectors($sheets['07_sectors'] ?? []),
            'storage_types.json' => $this->storageTypes($sheets['08_storage_types'] ?? []),
            'products.json' => $this->products($sheets['01_products'] ?? []),
            'stages.json' => $this->stages($sheets['02_stages'] ?? []),
            'general_hazards.json' => $this->hazards($sheets['03_hazard_library'] ?? []),
            'stage_hazards.json' => $this->stageHazards($sheets['04_stage_hazards'] ?? []),
            'critical_limits.json' => $this->criticalLimits($sheets['06_critical_limits'] ?? []),
        ];

        $directory = base_path(self::OUTPUT_DIRECTORY);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        foreach ($files as $name => $rows) {
            file_put_contents($directory.'/'.$name, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->line(sprintf('%-24s %4d rows', $name, count($rows)));
        }

        $this->info('Exported to '.self::OUTPUT_DIRECTORY.'. Re-seed to load the data.');

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, string>>
     */
    private function sectors(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'code' => $row['sector_id'],
            'name_ar' => $row['sector_name'],
            'merged_from' => $row['merged_from_raw'] ?? '',
        ], $rows);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, string>>
     */
    private function storageTypes(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'code' => $row['storage_type'],
            'name_ar' => $row['name_ar'],
        ], $rows);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function stages(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'code' => $row['stage_id'],
            'product' => $this->productCode($row['product_id'] ?? $row['num']),
            'sequence' => (int) $row['seq'],
            'name_ar' => $row['stage_name'],
            'next' => ($row['next_stage_id'] ?? '') !== '' ? $row['next_stage_id'] : null,
            'conditional' => $this->yes($row['is_conditional'] ?? ''),
        ], $rows);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function hazards(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'code' => $row['hazard_id'],
            'type' => $row['type_code'],
            'name_ar' => $row['hazard_ar'],
            'saudi_codes' => array_values(array_filter(array_map('trim', explode(';', $row['saudi_hazard_codes_suggested'] ?? '')))),
        ], $rows);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function stageHazards(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'stage' => $row['stage_id'],
            'hazard' => $row['hazard_id'],
            'severity' => is_numeric($row['S'] ?? '') ? (int) $row['S'] : null,
            'likelihood' => is_numeric($row['L'] ?? '') ? (int) $row['L'] : null,
            'control_measure' => $row['control_measure'] ?? '',
            'plan_class' => ($row['control_class'] ?? '') !== '' ? $row['control_class'] : null,
            'justification' => $row['justification'] ?? '',
            'ccp_candidate' => $this->yes($row['ccp_candidate'] ?? ''),
        ], $rows);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, string>>
     */
    private function products(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'code' => $this->productCode($row['product_id'] ?? $row['num']),
            'batch_code' => $row['batch_code'] ?? '',
            'name_ar' => $row['product_name'],
            'sector' => $row['sector_id'],
            'activity' => $row['activity_raw'] ?? '',
            'storage' => $row['storage_type'] ?? '',
            'recall_example' => $row['recall_example'] ?? '',
        ], $rows);
    }

    /**
     * Critical limit options per stage hazard (sheet 06). Rows sharing a card are alternatives for the
     * same limit; option 0 means there is no reference value yet.
     *
     * @param  list<array<string, string>>  $rows
     * @return list<array<string, mixed>>
     */
    private function criticalLimits(array $rows): array
    {
        $number = fn (?string $value): int|float|null => is_numeric($value ?? '') ? $value + 0 : null;

        return array_map(fn (array $row): array => [
            'code' => $row['limit_id'],
            'card' => $row['card_id'],
            'option' => (int) ($row['option_no'] ?? 0),
            'stage' => $row['stage_id'],
            'hazard' => $row['hazard_id'],
            'control_class' => $row['control_class'] ?? '',
            'option_label' => $row['option_label'] ?? '',
            'parameter' => $row['parameter'] ?? '',
            'operator' => $row['operator'] ?? '',
            'target_value' => $number($row['target_value'] ?? null),
            'value2' => $number($row['value2'] ?? null),
            'unit' => $row['unit'] ?? '',
            'time_operator' => $row['time_operator'] ?? '',
            'time_value' => $number($row['time_value'] ?? null),
            'time_unit' => $row['time_unit'] ?? '',
            'deviation_rule' => $row['deviation_rule'] ?? '',
            'operating_limit' => $row['operating_limit'] ?? '',
            'gauge_min' => $number($row['gauge_min'] ?? null),
            'gauge_max' => $number($row['gauge_max'] ?? null),
            'limit_text' => $row['limit_text_ar'] ?? '',
            'ref_code' => $row['ref_id'] ?? '',
            'ref_product_scope' => $row['ref_product_scope'] ?? '',
            'source' => $row['source'] ?? '',
            'is_default' => $this->yes($row['is_default'] ?? ''),
            'reference_note' => $row['reference_note'] ?? '',
            'eib_reference' => $row['eib_reference'] ?? '',
            'monitoring' => $row['monitoring'] ?? '',
            'responsible' => $row['responsible'] ?? '',
            'correction' => $row['correction'] ?? '',
            'verification' => $row['verification'] ?? '',
            'record_code_pattern' => $row['record_code'] ?? ($row['record_code_pattern'] ?? ''),
            'status' => $row['status'] ?? '',
        ], $rows);
    }

    /**
     * The catalog code of a workbook product number, e.g. "001" → PRD-0001.
     */
    private function productCode(string $number): string
    {
        return sprintf('PRD-%04d', (int) $number);
    }

    private function yes(string $value): bool
    {
        return in_array(mb_strtolower(trim($value)), ['نعم', 'yes', 'true', '1'], true);
    }
}
