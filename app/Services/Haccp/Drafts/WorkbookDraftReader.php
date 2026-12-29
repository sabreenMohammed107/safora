<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Enums\HazardGroup;
use App\Models\GeneralHazard;
use App\Models\Sector;
use App\Models\StorageType;
use App\Services\Spreadsheet\WorkbookReader;

/**
 * Reads an uploaded seed workbook (the shape of SAFORA_Seed_v7.xlsx / the new-plans workbooks: 01_products,
 * 02_stages, 03_hazard_library, 04_stage_hazards, 06_critical_limits) into one draft per product, without AI.
 * Every item points at its sheet and row. A workbook hazard is matched to the general hazard with the same wording;
 * one with no match becomes a proposed new hazard. Limits keep the workbook's own operator, values and units.
 */
final class WorkbookDraftReader
{
    /** The sheets a workbook needs. */
    public const array REQUIRED_SHEETS = ['01_products', '02_stages'];

    /** Yes in the workbook's yes/no columns. */
    private const array YES = ['نعم', 'yes', 'true', '1'];

    /** Operators as written in workbooks → the ones a limit uses. */
    private const array OPERATORS = ['>=' => '>=', '≥' => '>=', '=>' => '>=', '<=' => '<=', '≤' => '<=', '=<' => '<=', 'range' => 'range', 'between' => 'range', 'validated' => 'Validated'];

    /** @var array<string, string>|null folded Arabic name → general hazard code */
    private ?array $hazardNames = null;

    public function __construct(private WorkbookReader $reader) {}

    /**
     * @return array{recognized: bool, sheets: list<string>, drafts: list<array<string, mixed>>, problems: list<string>}
     */
    public function read(string $path): array
    {
        $sheets = $this->reader->read($path, true);
        $names = array_keys($sheets);

        if (array_diff(self::REQUIRED_SHEETS, $names) !== []) {
            return ['recognized' => false, 'sheets' => $names, 'drafts' => [], 'problems' => []];
        }

        return ['recognized' => true, 'sheets' => $names] + $this->fromSheets($sheets);
    }

    /**
     * @param  array<string, list<array<string, string|int>>>  $sheets  rows with WorkbookReader::ROW
     * @return array{drafts: list<array<string, mixed>>, problems: list<string>}
     */
    public function fromSheets(array $sheets): array
    {
        $problems = [];
        $products = array_values(array_filter($sheets['01_products'] ?? [], fn (array $row): bool => $this->productId($row) !== ''));
        $max = (int) config('assistant.max_products_per_upload');

        if ($products === []) {
            return ['drafts' => [], 'problems' => [__('assistant.upload.no_products')]];
        }

        if (count($products) > $max) {
            return ['drafts' => [], 'problems' => [__('assistant.upload.too_many', ['count' => count($products), 'max' => $max])]];
        }

        $library = [];
        foreach ($sheets['03_hazard_library'] ?? [] as $row) {
            $library[trim((string) ($row['hazard_id'] ?? ''))] = $row;
        }

        $stageHazards = [];
        foreach ($sheets['04_stage_hazards'] ?? [] as $row) {
            $stageHazards[trim((string) ($row['stage_id'] ?? ''))][] = $row;
        }

        $limits = [];
        foreach ($sheets['06_critical_limits'] ?? [] as $row) {
            $limits[trim((string) ($row['stage_id'] ?? '')).'|'.trim((string) ($row['hazard_id'] ?? ''))][] = $row;
        }

        $dropNames = $this->junkStageNames();
        $drafts = [];

        foreach ($products as $row) {
            $id = $this->productId($row);
            $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(
                array_filter(['ar' => trim((string) ($row['product_name'] ?? '')), 'en' => trim((string) ($row['product_name_en'] ?? ''))]),
                PlanDraftBuilder::origin('excel', '01_products '.__('assistant.row').' '.$row[WorkbookReader::ROW]),
            ));

            $this->setProduct($builder, $row, $id);

            $stages = array_values(array_filter($sheets['02_stages'], fn (array $stage): bool => trim((string) ($stage['product_id'] ?? $stage['num'] ?? '')) === $id));
            usort($stages, fn (array $a, array $b): int => [(float) ($a['seq'] ?? 0), $a[WorkbookReader::ROW]] <=> [(float) ($b['seq'] ?? 0), $b[WorkbookReader::ROW]]);

            if ($stages === []) {
                $builder->note(PlanDraftBuilder::message('assistant.upload.no_stages', ['product' => $id]));
            }

            foreach ($stages as $stage) {
                $name = trim((string) ($stage['stage_name'] ?? ''));

                if ($name === '' || isset($dropNames[$name])) {
                    $builder->note(PlanDraftBuilder::message('assistant.upload.stage_dropped', ['stage' => $name !== '' ? $name : '—', 'row' => $stage[WorkbookReader::ROW]]));

                    continue;
                }

                $stageId = trim((string) ($stage['stage_id'] ?? ''));
                $stageKey = $builder->addStage(
                    ['ar' => $name, 'en' => trim((string) ($stage['stage_name_en'] ?? ''))],
                    in_array(mb_strtolower(trim((string) ($stage['is_conditional'] ?? ''))), self::YES, true),
                    PlanDraftBuilder::origin('excel', '02_stages '.__('assistant.row').' '.$stage[WorkbookReader::ROW]),
                );

                $this->addHazards($builder, $stageKey, $stageId, $stageHazards[$stageId] ?? [], $limits, $library);
            }

            $drafts[] = $builder->data();
        }

        return ['drafts' => $drafts, 'problems' => $problems];
    }

    /**
     * @param  array<string, string|int>  $row
     */
    private function setProduct(PlanDraftBuilder $builder, array $row, string $id): void
    {
        $sector = trim((string) ($row['sector_id'] ?? ''));
        $storage = trim((string) ($row['storage_type'] ?? ''));
        $batch = strtoupper(trim((string) ($row['batch_code'] ?? '')));

        $builder->setProduct([
            'sector' => Sector::query()->where('key', $sector)->exists() ? $sector : null,
            'storage' => StorageType::query()->where('code', $storage)->exists() ? $storage : null,
            'batch_code' => preg_match('/^[A-Z0-9]{2,8}$/', $batch) === 1 ? $batch : null,
            'activity' => trim((string) ($row['activity_raw'] ?? $row['activity'] ?? '')) ?: null,
            'recall_example' => trim((string) ($row['recall_example'] ?? '')) ?: null,
        ]);

        if ($sector !== '' && ! Sector::query()->where('key', $sector)->exists()) {
            $builder->note(PlanDraftBuilder::message('assistant.upload.unknown_sector', ['product' => $id, 'sector' => $sector]));
        }

        if ($storage !== '' && ! StorageType::query()->where('code', $storage)->exists()) {
            $builder->note(PlanDraftBuilder::message('assistant.upload.unknown_storage', ['product' => $id, 'storage' => $storage]));
        }
    }

    /**
     * @param  list<array<string, string|int>>  $rows
     * @param  array<string, list<array<string, string|int>>>  $limits
     * @param  array<string, array<string, string|int>>  $library
     */
    private function addHazards(PlanDraftBuilder $builder, string $stageKey, string $stageId, array $rows, array $limits, array $library): void
    {
        $seen = [];

        foreach ($rows as $row) {
            $hazardId = trim((string) ($row['hazard_id'] ?? ''));
            $entry = $library[$hazardId] ?? [];
            $wording = trim((string) ($entry['hazard_ar'] ?? $row['hazard_ar'] ?? ''));
            $code = $this->matchHazard($hazardId, $wording);
            $signature = $code ?? TextMatch::fold($wording);

            if ($signature === '' || isset($seen[$signature])) {
                continue;
            }

            $seen[$signature] = true;
            $ref = '04_stage_hazards '.__('assistant.row').' '.$row[WorkbookReader::ROW];
            $origin = PlanDraftBuilder::origin('excel', $ref);
            $key = $builder->addHazard(
                $stageKey,
                $code,
                $code === null ? ['name' => ['ar' => $wording], 'group' => $this->group((string) ($entry['type_code'] ?? ''))] : null,
                $this->rating($row['S'] ?? $row['severity'] ?? null),
                $this->rating($row['L'] ?? $row['likelihood'] ?? null),
                $this->planClass((string) ($row['control_class'] ?? '')),
                trim((string) ($row['control_measure'] ?? '')) ?: null,
                $origin,
            );

            if ($code === null) {
                $builder->note(PlanDraftBuilder::message('assistant.upload.new_hazard', ['hazard' => $wording, 'row' => $row[WorkbookReader::ROW]]));
            }

            foreach ($limits[$stageId.'|'.$hazardId] ?? [] as $limit) {
                $fields = $this->limitFields($limit);

                if (PlanDraftBuilder::limitHasValue($fields)) {
                    $builder->addWorkbookLimit($key, $fields, '06_critical_limits '.__('assistant.row').' '.$limit[WorkbookReader::ROW]);
                }
            }
        }
    }

    /**
     * The general hazard with this wording (the workbook code only counts when its wording matches too).
     */
    private function matchHazard(string $hazardId, string $wording): ?string
    {
        if ($wording === '') {
            return GeneralHazard::query()->where('code', $hazardId)->exists() ? $hazardId : null;
        }

        $this->hazardNames ??= GeneralHazard::query()->get(['code', 'name'])
            ->mapWithKeys(fn (GeneralHazard $hazard): array => [TextMatch::fold((string) $hazard->getTranslation('name', 'ar', false)) => $hazard->code])
            ->all();

        return $this->hazardNames[TextMatch::fold($wording)] ?? null;
    }

    /**
     * @param  array<string, string|int>  $row
     * @return array<string, mixed>
     */
    private function limitFields(array $row): array
    {
        $text = fn (string $field): string => trim((string) ($row[$field] ?? ''));
        $number = fn (string $field): ?float => is_numeric($text($field)) ? (float) $text($field) : null;
        $translated = fn (string $field): array => $text($field) === '' ? [] : ['ar' => $text($field)];
        $operator = self::OPERATORS[mb_strtolower($text('operator'))] ?? null;
        $record = $text('record_code') ?: $text('record_code_pattern');
        $isReference = mb_strlen($record) > 64 || preg_match('/\b(FDA|Codex|SFDA|GSO|SASO|ISO)\b/i', $record) === 1;
        $limitText = $text('limit_text_ar') ?: $text('limit_text');

        // An operator the library does not know stays readable in the limit text.
        if ($operator === null && $text('operator') !== '') {
            $limitText = trim($limitText.' ('.$text('operator').' '.$text('target_value').' '.$text('unit').')');
        }

        return [
            'option_label' => $translated('option_label'),
            'parameter' => $translated('parameter'),
            'operator' => $operator,
            'target_value' => $number('target_value'),
            'value2' => $number('value2'),
            'unit' => $text('unit') ?: null,
            'time_operator' => self::OPERATORS[mb_strtolower($text('time_operator'))] ?? ($text('time_operator') ?: null),
            'time_value' => $number('time_value'),
            'time_unit' => $text('time_unit') ?: null,
            'deviation_rule' => $text('deviation_rule') ?: null,
            'operating_limit' => $text('operating_limit') ?: null,
            'limit_text' => $limitText === '' ? [] : ['ar' => $limitText],
            'source' => mb_substr($text('source'), 0, 120) ?: null,
            'reference_note' => $isReference ? ['ar' => $record] : [],
            'monitoring' => $translated('monitoring'),
            'responsible' => $translated('responsible'),
            'correction' => $translated('correction'),
            'verification' => $translated('verification'),
            'record_code_pattern' => $isReference || $record === '' ? null : mb_substr($record, 0, 64),
            'is_default' => in_array(mb_strtolower($text('is_default')), self::YES, true),
        ];
    }

    /**
     * @param  array<string, string|int>  $row
     */
    private function productId(array $row): string
    {
        return trim((string) (($row['product_id'] ?? '') !== '' ? $row['product_id'] : ($row['num'] ?? '')));
    }

    private function rating(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value >= 1 && (int) $value <= 5 ? (int) $value : null;
    }

    private function planClass(string $class): ?string
    {
        $class = strtoupper(trim($class));

        return in_array($class, ['CCP', 'OPRP', 'PRP'], true) ? $class : null;
    }

    private function group(string $type): ?string
    {
        return match (strtoupper(trim($type))) {
            'B' => HazardGroup::Biological->value,
            'C' => HazardGroup::Chemical->value,
            'P' => HazardGroup::Physical->value,
            'A' => HazardGroup::Allergen->value,
            default => null,
        };
    }

    /**
     * Column headers and placeholders read as stages in earlier workbooks (the merge decisions files).
     *
     * @return array<string, true>
     */
    private function junkStageNames(): array
    {
        $names = ['stage_name' => true, 'اسم المرحلة' => true, 'المرحلة' => true];

        foreach (glob(database_path('seeders/data/reference/merges/*.json')) ?: [] as $file) {
            $decisions = json_decode((string) file_get_contents($file), true);

            foreach ($decisions['drop_stage_names'] ?? [] as $name) {
                $names[trim((string) $name)] = true;
            }
        }

        return $names;
    }
}
