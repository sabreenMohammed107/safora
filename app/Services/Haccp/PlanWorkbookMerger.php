<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use RuntimeException;

/**
 * Appends a "new plans" seed workbook (products N001…, stages PN001-S01…, hazards LH-047…, limits N001-L01-1)
 * to the reference data exported from the main workbook, in the main workbook's code scheme, so the same
 * seeders load both. Review decisions (renames, skipped products, junk stages, hazard merges, wrong limits)
 * come from a JSON file kept next to the reference data.
 *
 * Rows added by an earlier run of the same source are replaced, keeping their product codes.
 */
final class PlanWorkbookMerger
{
    /** @var list<string> */
    public const array FILES = ['products.json', 'stages.json', 'general_hazards.json', 'stage_hazards.json', 'critical_limits.json'];

    private const array CLASS_RANK = ['CCP' => 3, 'OPRP' => 2, 'PRP' => 1];

    /** stage_critical_limits.record_code_pattern is varchar(64): longer record names go to the reference note. */
    private const int RECORD_CODE_LENGTH = 64;

    private const string STATUS_NUMERIC = 'مرجع رقمي — يختار المصنع ويعتمد';

    private const string STATUS_TEXT = 'مرجع نصي — المصنع يحدد الرقم';

    private const string STATUS_NONE = 'لا يوجد رقم مرجعي — المصنع يحدده بدراسة';

    /** @var array<string, string> hazard code → code it is merged into */
    private array $hazardAliases = [];

    /** @var array<string, string> */
    private array $canonicalHazards = [];

    /** @var array<string, int> */
    private array $counts = [];

    /**
     * @param  array<string, list<array<string, string>>>  $sheets  the workbook sheets keyed by name (01_products …)
     * @param  array<string, list<array<string, mixed>>>  $reference  the current reference files keyed by file name
     * @param  array<string, mixed>  $decisions
     * @return array{files: array<string, list<array<string, mixed>>>, glossary: array<string, string>, report: list<string>}
     */
    public function merge(string $source, array $sheets, array $reference, array $decisions): array
    {
        $this->counts = [];
        $warnings = [];
        $glossary = [];

        [$products, $previousCodes] = $this->withoutSource($reference['products.json'], $source, 'products');
        $removedProducts = array_flip($previousCodes);
        $stages = array_values(array_filter($reference['stages.json'], fn (array $row): bool => ! isset($removedProducts[$row['product']])));
        $keptStages = array_flip(array_column($stages, 'code'));
        $stageHazards = array_values(array_filter($reference['stage_hazards.json'], fn (array $row): bool => isset($keptStages[$row['stage']])));
        $limits = array_values(array_filter($reference['critical_limits.json'], fn (array $row): bool => isset($keptStages[$row['stage']])));
        $hazards = array_values(array_filter($reference['general_hazards.json'], fn (array $row): bool => ($row['source'] ?? null) !== $source));

        // Products
        $productsByCode = array_column($products, null, 'code');
        $existingNames = [];
        foreach ($products as $row) {
            $existingNames[$this->fold($row['name_ar'])] = $row['code'];
        }

        // Numbering starts at first_product_number (room for products added in the admin, which take max + 1);
        // when an earlier run started lower, every product is numbered again.
        $first = (int) ($decisions['first_product_number'] ?? 1);
        if ($previousCodes !== [] && min(array_map(fn (string $code): int => (int) substr($code, 4), $previousCodes)) < $first) {
            $previousCodes = [];
        }
        $next = max([$first - 1, ...array_map(fn (string $code): int => (int) substr($code, 4), [...array_keys($productsByCode), ...array_values($previousCodes)])]);
        $productCodes = [];
        $skipProducts = $decisions['skip_products'] ?? [];

        foreach ($sheets['01_products'] ?? [] as $row) {
            $id = $row['product_id'];

            if (isset($skipProducts[$id])) {
                $this->count('products skipped');

                continue;
            }

            $override = $decisions['products'][$id] ?? [];
            $related = $this->relatedProduct($row['old_seed_product_ids'] ?? '', $productsByCode);
            $sector = $override['sector'] ?? $row['sector_id'];

            if ($sector === '') {
                throw new RuntimeException("Product {$id} has no sector: set products.{$id}.sector in the decisions file.");
            }

            $code = $previousCodes[$id] ?? sprintf('PRD-%04d', ++$next);
            $productCodes[$id] = $code;
            $name = trim((string) ($override['name_ar'] ?? $row['product_name']));

            if (isset($existingNames[$this->fold($name)])) {
                $warnings[] = "{$id} «{$name}» has the same name as {$existingNames[$this->fold($name)]}.";
            }

            $existingNames[$this->fold($name)] = $code;

            if (isset($override['name_en'])) {
                $glossary[$name] = $override['name_en'];
            }

            $products[] = [
                'code' => $code,
                'batch_code' => $override['batch_code'] ?? ($related['batch_code'] ?? ''),
                'name_ar' => $name,
                'sector' => $sector,
                'activity' => $override['activity'] ?? ($related['activity'] ?? ''),
                'storage' => $override['storage'] ?? (($row['storage_type'] ?? '') !== '' ? $row['storage_type'] : 'UNSPECIFIED'),
                'recall_example' => $override['recall_example'] ?? ($related['recall_example'] ?? ''),
                'source' => $source,
                'source_id' => $id,
            ];
            $this->count('products added');
        }

        // Stages, renumbered per product after dropping column headers and placeholders read as stages.
        $dropNames = array_flip(array_map('trim', $decisions['drop_stage_names'] ?? []));
        $dropCodes = $decisions['drop_stages'] ?? [];
        $byProduct = [];
        $nextOf = [];
        foreach ($sheets['02_stages'] ?? [] as $row) {
            $byProduct[$row['product_id']][] = $row;
            $nextOf[$row['stage_id']] = $row['next_stage_id'] ?? '';
        }

        $stageMap = [];
        $newStages = [];
        foreach ($productCodes as $id => $code) {
            $rows = $byProduct[$id] ?? [];
            usort($rows, fn (array $a, array $b): int => (int) $a['seq'] <=> (int) $b['seq']);
            $sequence = 0;

            foreach ($rows as $row) {
                if (isset($dropNames[trim($row['stage_name'])]) || isset($dropCodes[$row['stage_id']])) {
                    $this->count('stages dropped');

                    continue;
                }

                $stageMap[$row['stage_id']] = sprintf('P%03d-S%02d', (int) substr($code, 4), ++$sequence);
                $newStages[] = [...$row, 'sequence' => $sequence];
            }

            if ($sequence === 0) {
                throw new RuntimeException("Product {$id} has no stages left.");
            }
        }

        foreach ($newStages as $row) {
            // A link to a dropped stage moves on to the stage after it.
            $following = $nextOf[$row['stage_id']];
            $guard = 0;
            while ($following !== '' && ! isset($stageMap[$following]) && isset($nextOf[$following]) && $guard++ < 100) {
                $following = $nextOf[$following];
            }

            $stages[] = [
                'code' => $stageMap[$row['stage_id']],
                'product' => $productCodes[$row['product_id']],
                'sequence' => $row['sequence'],
                'name_ar' => trim($row['stage_name']),
                'next' => $stageMap[$following] ?? null,
                'conditional' => $this->yes($row['is_conditional'] ?? ''),
            ];
            $this->count('stages added');
        }

        // Hazards: decisions first, then identical wording (also with the existing library).
        $existingHazards = array_column($hazards, null, 'code');
        $this->prepareHazards($sheets['03_hazard_library'] ?? [], $existingHazards, $decisions['hazard_aliases'] ?? []);

        // Stage hazards, one row per stage and hazard (the stronger class wins).
        $added = [];
        foreach ($sheets['04_stage_hazards'] ?? [] as $row) {
            $stage = $stageMap[$row['stage_id']] ?? null;

            if ($stage === null) {
                continue;
            }

            $hazard = $this->hazard($row['hazard_id']);
            $key = $stage.'|'.$hazard;
            $candidate = [
                'stage' => $stage,
                'hazard' => $hazard,
                'severity' => is_numeric($row['S'] ?? '') ? (int) $row['S'] : null,
                'likelihood' => is_numeric($row['L'] ?? '') ? (int) $row['L'] : null,
                'control_measure' => trim($row['control_measure'] ?? ''),
                'plan_class' => $this->planClass($row['control_class'] ?? ''),
                'justification' => trim($row['justification'] ?? ''),
                'ccp_candidate' => $this->yes($row['ccp_candidate'] ?? ''),
            ];

            if (isset($added[$key])) {
                $this->count('duplicate stage hazards merged');
                $added[$key] = $this->stronger($added[$key], $candidate);

                continue;
            }

            $added[$key] = $candidate;
        }

        // Critical limits: one card per stage hazard; several limits on one hazard become alternatives.
        $card = max([0, ...array_map(fn (array $row): int => (int) substr((string) strrchr($row['card'], '-'), 1), $limits)]);
        $skipLimits = $decisions['skip_limits'] ?? [];
        $clear = $decisions['clear_limit_values'] ?? [];
        $emptyTexts = array_flip($decisions['empty_limit_texts'] ?? []);
        $dropLabels = array_flip($decisions['drop_option_labels'] ?? []);
        $grouped = [];

        foreach ($sheets['06_critical_limits'] ?? [] as $row) {
            if (isset($skipLimits[$row['limit_id']])) {
                $this->count('limits skipped');

                continue;
            }

            $stage = $stageMap[$row['stage_id']] ?? null;

            if ($stage === null) {
                continue;
            }

            $hazard = $this->hazard($row['hazard_id']);
            $key = $stage.'|'.$hazard;
            $class = $this->planClass($row['control_class'] ?? '');

            if (! isset($added[$key])) {
                $added[$key] = [
                    'stage' => $stage, 'hazard' => $hazard, 'severity' => null, 'likelihood' => null,
                    'control_measure' => '', 'plan_class' => $class,
                    'justification' => (string) ($decisions['attached_justification'] ?? ''), 'ccp_candidate' => $class === 'CCP',
                ];
                $this->count('stage hazards added from the control plan');
            }

            $cleared = isset($clear[$row['limit_id']]);
            $text = trim($row['limit_text_ar'] ?? '');
            $text = $cleared || isset($emptyTexts[$text]) ? '' : $text;
            $operator = $cleared ? '' : trim($row['operator'] ?? '');

            if ($cleared) {
                $this->count('wrong limit values cleared');
            }

            $grouped[$key][] = $this->limitRow($row, $stage, $hazard, $class ?? '', $text, $operator, $cleared, $dropLabels);
        }

        foreach ($grouped as $key => $options) {
            $valued = array_values(array_filter($options, fn (array $option): bool => $option['operator'] !== '' || $option['limit_text'] !== ''));
            $cardCode = sprintf('%03d-LC-%04d', $this->productNumber($options[0]['stage']), ++$card);

            if ($valued === []) {
                $limits[] = $this->placeholder($options[0], $cardCode);
                $this->count('limit cards without a value');

                continue;
            }

            foreach ($valued as $index => $option) {
                $limits[] = [...$option, 'code' => $cardCode.'-'.($index + 1), 'card' => $cardCode, 'option' => $index + 1,
                    'is_default' => $index === 0, 'status' => $option['operator'] !== '' ? self::STATUS_NUMERIC : self::STATUS_TEXT];
            }

            $this->count($valued[0]['operator'] !== '' ? 'limit cards with a number' : 'limit cards with text only');
            $this->count('limits added as alternatives on a shared card', count($valued) - 1);
        }

        // Every CCP / OPRP hazard gets a card, as in the main workbook.
        foreach ($added as $key => $row) {
            if (! isset($grouped[$key]) && in_array($row['plan_class'], ['CCP', 'OPRP'], true)) {
                $limits[] = $this->placeholder($this->limitRow([], $row['stage'], $row['hazard'], $row['plan_class'], '', '', false, []), sprintf('%03d-LC-%04d', $this->productNumber($row['stage']), ++$card));
                $this->count('empty cards for CCP/OPRP hazards');
            }
        }

        array_push($stageHazards, ...array_values($added));
        $this->count('stage hazards added', count($added));

        // Library rows for the hazards the new plans use.
        $used = array_flip(array_column($added, 'hazard'));
        $types = $decisions['hazard_types'] ?? [];
        foreach ($sheets['03_hazard_library'] ?? [] as $row) {
            $code = $row['hazard_id'];

            if (! isset($used[$code]) || isset($existingHazards[$code])) {
                continue;
            }

            $type = $types[$code] ?? $row['type_code'];
            $hazards[] = [
                'code' => $code,
                'type' => $type === '?' ? '' : $type,
                'name_ar' => trim($row['hazard_ar']),
                'saudi_codes' => array_values(array_filter(array_map('trim', explode(';', $row['saudi_hazard_codes_suggested'] ?? '')))),
                'source' => $source,
            ];
            unset($used[$code]);
            $this->count('hazards added to the library');
        }

        foreach (array_keys($used) as $code) {
            if (! isset($existingHazards[$code])) {
                throw new RuntimeException("Hazard {$code} is used but is not in the library.");
            }
        }

        $this->count('hazard codes merged into another', count(array_filter($this->canonicalHazards, fn (string $to, string $from): bool => $to !== $from, ARRAY_FILTER_USE_BOTH)) + count($this->hazardAliases));

        ksort($this->counts);
        $report = [];
        foreach ($this->counts as $label => $count) {
            $report[] = sprintf('%-45s %5d', $label, $count);
        }

        return [
            'files' => [
                'products.json' => $products,
                'stages.json' => $stages,
                'general_hazards.json' => $hazards,
                'stage_hazards.json' => $stageHazards,
                'critical_limits.json' => $limits,
            ],
            'glossary' => $glossary,
            'report' => [...$report, ...array_map(fn (string $warning): string => 'Warning: '.$warning, $warnings)],
        ];
    }

    /**
     * The rows that do not come from the source, and the product codes the source used before (source id → code).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>}
     */
    private function withoutSource(array $rows, string $source, string $label): array
    {
        $kept = [];
        $previous = [];

        foreach ($rows as $row) {
            if (($row['source'] ?? null) === $source) {
                $previous[$row['source_id']] = $row['code'];

                continue;
            }

            $kept[] = $row;
        }

        $this->count("{$label} replaced from an earlier run", count($previous));

        return [$kept, $previous];
    }

    /**
     * The first existing product the workbook names as the same or a close product ("297;033" → PRD-0297).
     *
     * @param  array<string, array<string, mixed>>  $products
     * @return array<string, mixed>|null
     */
    private function relatedProduct(string $ids, array $products): ?array
    {
        foreach (preg_split('/[;،,]\s*/u', $ids) ?: [] as $id) {
            $id = trim($id);

            if ($id !== '' && ctype_digit($id) && isset($products[sprintf('PRD-%04d', (int) $id)])) {
                return $products[sprintf('PRD-%04d', (int) $id)];
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, string>>  $library
     * @param  array<string, array<string, mixed>>  $existing
     * @param  array<string, string>  $aliases
     */
    private function prepareHazards(array $library, array $existing, array $aliases): void
    {
        $this->hazardAliases = $aliases;
        $this->canonicalHazards = [];
        $byWording = [];

        foreach ($existing as $code => $row) {
            $byWording[$this->fold($row['name_ar'])] ??= $code;
        }

        foreach ($library as $row) {
            $code = $row['hazard_id'];
            $wording = $this->fold($row['hazard_ar']);

            if (isset($existing[$code])) {
                if ($this->fold($existing[$code]['name_ar']) !== $wording) {
                    throw new RuntimeException("Hazard {$code} has another wording in the reference library.");
                }

                $this->canonicalHazards[$code] = $code;

                continue;
            }

            if (isset($aliases[$code]) || $wording === '') {
                $this->canonicalHazards[$code] = $code;

                continue;
            }

            $this->canonicalHazards[$code] = $byWording[$wording] ??= $code;
        }
    }

    private function hazard(string $code): string
    {
        $guard = 0;
        while (isset($this->hazardAliases[$code]) && $guard++ < 10) {
            $code = $this->hazardAliases[$code];
        }

        return $this->canonicalHazards[$code] ?? $code;
    }

    /**
     * @param  array<string, mixed>  $kept
     * @param  array<string, mixed>  $candidate
     * @return array<string, mixed>
     */
    private function stronger(array $kept, array $candidate): array
    {
        $rank = fn (array $row): array => [self::CLASS_RANK[$row['plan_class']] ?? 0, (int) $row['severity'] * (int) $row['likelihood']];
        [$winner, $other] = $rank($candidate) > $rank($kept) ? [$candidate, $kept] : [$kept, $candidate];

        foreach (['control_measure', 'justification'] as $field) {
            if ($winner[$field] === '') {
                $winner[$field] = $other[$field];
            }
        }

        $winner['ccp_candidate'] = $winner['ccp_candidate'] || $other['ccp_candidate'];

        return $winner;
    }

    /**
     * A limit row in the reference format, before its card, option and status are known.
     *
     * @param  array<string, string>  $row
     * @param  array<string, int>  $dropLabels
     * @return array<string, mixed>
     */
    private function limitRow(array $row, string $stage, string $hazard, string $class, string $text, string $operator, bool $cleared, array $dropLabels): array
    {
        $number = fn (string $field): int|float|null => ! $cleared && is_numeric($row[$field] ?? '') ? $row[$field] + 0 : null;
        $value = fn (string $field): string => $cleared ? '' : trim($row[$field] ?? '');
        $record = trim($row['record_code'] ?? '');
        $isReference = mb_strlen($record) > self::RECORD_CODE_LENGTH || preg_match('/\b(FDA|Codex|SFDA|GSO|SASO|ISO)\b/i', $record) === 1;
        $label = trim($row['option_label'] ?? '');

        return [
            'code' => '', 'card' => '', 'option' => 0,
            'stage' => $stage,
            'hazard' => $hazard,
            'control_class' => $class,
            'option_label' => isset($dropLabels[$label]) ? '' : $label,
            'parameter' => trim($row['parameter'] ?? ''),
            'operator' => $operator,
            'target_value' => $number('target_value'),
            'value2' => $number('value2'),
            'unit' => $value('unit'),
            'time_operator' => $value('time_operator'),
            'time_value' => $number('time_value'),
            'time_unit' => $value('time_unit'),
            'deviation_rule' => $value('deviation_rule'),
            'operating_limit' => $value('operating_limit'),
            'gauge_min' => null,
            'gauge_max' => null,
            'limit_text' => $text,
            'ref_code' => '',
            'ref_product_scope' => '',
            'source' => trim($row['source'] ?? ''),
            'is_default' => false,
            'reference_note' => $isReference ? $record : '',
            'eib_reference' => '',
            'monitoring' => trim($row['monitoring'] ?? ''),
            'responsible' => trim($row['responsible'] ?? ''),
            'correction' => trim($row['correction'] ?? ''),
            'verification' => trim($row['verification'] ?? ''),
            'record_code_pattern' => $isReference ? '' : $record,
            'status' => '',
        ];
    }

    /**
     * Option 0: the card exists but the factory still has to set the limit by a study.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function placeholder(array $row, string $card): array
    {
        return [...$row, 'code' => $card.'-0', 'card' => $card, 'option' => 0, 'option_label' => '', 'parameter' => '',
            'operator' => '', 'limit_text' => '', 'is_default' => false, 'status' => self::STATUS_NONE];
    }

    private function productNumber(string $stage): int
    {
        return (int) substr($stage, 1, (int) strpos($stage, '-') - 1);
    }

    private function planClass(string $value): ?string
    {
        $value = strtoupper(trim($value));

        return isset(self::CLASS_RANK[$value]) ? $value : null;
    }

    private function yes(string $value): bool
    {
        return in_array(mb_strtolower(trim($value)), ['نعم', 'yes', 'true', '1'], true);
    }

    /**
     * Arabic text folded for comparing wording: no harakat or tatweel, one alef / ha / ya, no punctuation.
     */
    private function fold(string $text): string
    {
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text);
        $text = strtr(mb_strtolower($text), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    private function count(string $label, int $by = 1): void
    {
        $this->counts[$label] = ($this->counts[$label] ?? 0) + $by;
    }
}
