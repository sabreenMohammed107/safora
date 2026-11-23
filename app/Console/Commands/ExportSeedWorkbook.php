<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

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
    public const string OUTPUT_DIRECTORY = 'database/seeders/data/reference';

    private const string MAIN_NAMESPACE = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @var list<string> */
    private array $sharedStrings = [];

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

    /**
     * Every sheet as a list of rows keyed by the sheet's header row.
     *
     * @return array<string, list<array<string, string>>>
     */
    private function readWorkbook(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open workbook {$path}");
        }

        $this->sharedStrings = $this->readSharedStrings($zip);

        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $relations = $this->xml($zip, 'xl/_rels/workbook.xml.rels');

        $targets = [];
        foreach ($relations->children('http://schemas.openxmlformats.org/package/2006/relationships') as $relation) {
            $attributes = $relation->attributes();
            $targets[(string) $attributes['Id']] = ltrim((string) $attributes['Target'], '/');
        }

        $sheets = [];
        foreach ($workbook->children(self::MAIN_NAMESPACE)->sheets->sheet as $sheet) {
            $relationId = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $target = $targets[$relationId];
            $sheets[(string) $sheet->attributes()['name']] = $this->readSheet($zip, str_starts_with($target, 'xl/') ? $target : 'xl/'.$target);
        }

        $zip->close();

        return $sheets;
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->children(self::MAIN_NAMESPACE)->si as $item) {
            $item->registerXPathNamespace('m', self::MAIN_NAMESPACE);
            $strings[] = implode('', array_map('strval', $item->xpath('.//m:t') ?: []));
        }

        return $strings;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readSheet(ZipArchive $zip, string $entry): array
    {
        $header = null;
        $rows = [];

        foreach ($this->xml($zip, $entry)->children(self::MAIN_NAMESPACE)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $column = preg_replace('/\d+/', '', (string) $cell->attributes()['r']);
                $cells[$this->columnIndex($column)] = $this->cellValue($cell);
            }

            if ($cells === [] || implode('', $cells) === '') {
                continue;
            }

            if ($header === null) {
                $header = array_map('trim', $cells);

                continue;
            }

            $record = [];
            foreach ($header as $index => $name) {
                if ($name !== '') {
                    $record[$name] = trim($cells[$index] ?? '');
                }
            }
            $rows[] = $record;
        }

        return $rows;
    }

    private function cellValue(SimpleXMLElement $cell): string
    {
        $type = (string) $cell->attributes()['t'];

        if ($type === 'inlineStr') {
            $cell->registerXPathNamespace('m', self::MAIN_NAMESPACE);

            return implode('', array_map('strval', $cell->xpath('.//m:t') ?: []));
        }

        $value = (string) $cell->v;

        return $type === 's' ? ($this->sharedStrings[(int) $value] ?? '') : $value;
    }

    private function columnIndex(string $column): int
    {
        $index = 0;
        foreach (str_split($column) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $contents = $zip->getFromName($entry);

        if ($contents === false) {
            throw new RuntimeException("Missing {$entry} in workbook");
        }

        return new SimpleXMLElement($contents);
    }
}
