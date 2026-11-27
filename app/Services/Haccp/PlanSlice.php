<?php

declare(strict_types=1);

namespace App\Services\Haccp;

/**
 * One product's HACCP plan as plain data: its stages (the flow diagram), the general hazards expected at
 * each stage (S, L, class, control measure) and their critical limits (alternatives share a card). It is
 * either built from the SAFORA plan (product_stages → stage_hazards → stage_critical_limits) or read from
 * a branch copy, and is the only shape the portal plan screens use (docs/html-assets/11_ClientCenter.html).
 *
 * Rows are keyed by codes, so a copy keeps the SAFORA codes: a stage by its code (P001-S03), a hazard by
 * its stage + general hazard code (LH-05), a limit by its code (001-LC-0045-1). Texts are {ar, en} arrays.
 *
 * @phpstan-type Texts array<string, string>
 * @phpstan-type Stage array{code: string, seq: int, name: Texts, cond: bool}
 * @phpstan-type Hazard array{stage: string, hazard: string, s: ?int, l: ?int, cls: ?string, measure: Texts, just: Texts, cand: bool}
 * @phpstan-type Limit array{code: string, card: string, opt: int, stage: string, hazard: string, cls: ?string, label: Texts, op: ?string, v1: ?float, v2: ?float, unit: ?string, top: ?string, tv: ?float, tu: ?string, text: Texts, mon: Texts, resp: Texts, corr: Texts, ver: Texts, def: bool}
 */
final class PlanSlice
{
    /** Fields of a limit that the plan-row dialog edits together with its hazard. */
    public const array ROW_LIMIT_FIELDS = ['op', 'v1', 'v2', 'unit', 'top', 'tv', 'tu', 'text', 'mon'];

    /** Bilingual limit fields. */
    public const array LIMIT_TEXTS = ['label', 'text', 'mon', 'resp', 'corr', 'ver'];

    /**
     * @param  array{stages?: list<Stage>, hazards?: list<Hazard>, limits?: list<Limit>}  $data
     */
    public function __construct(private array $data = [])
    {
        $this->data = [
            'stages' => array_values($data['stages'] ?? []),
            'hazards' => array_values($data['hazards'] ?? []),
            'limits' => array_values($data['limits'] ?? []),
        ];
    }

    /**
     * @return array{stages: list<Stage>, hazards: list<Hazard>, limits: list<Limit>}
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Fingerprint of the plan: changes whenever a stage, hazard or limit changes.
     */
    public function signature(): string
    {
        return sha1((string) json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /* ───────────── reading ───────────── */

    /**
     * Stages in flow order.
     *
     * @return list<Stage>
     */
    public function stages(): array
    {
        $stages = $this->data['stages'];
        usort($stages, fn (array $a, array $b): int => $a['seq'] <=> $b['seq'] ?: strcmp($a['code'], $b['code']));

        return $stages;
    }

    /**
     * @return Stage|null
     */
    public function stage(string $code): ?array
    {
        foreach ($this->data['stages'] as $stage) {
            if ($stage['code'] === $code) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * Hazards of one stage, or of the whole plan in flow order.
     *
     * @return list<Hazard>
     */
    public function hazards(?string $stage = null): array
    {
        if ($stage !== null) {
            return array_values(array_filter($this->data['hazards'], fn (array $hazard): bool => $hazard['stage'] === $stage));
        }

        $order = array_flip(array_column($this->stages(), 'code'));
        $hazards = array_values(array_filter($this->data['hazards'], fn (array $hazard): bool => isset($order[$hazard['stage']])));
        usort($hazards, fn (array $a, array $b): int => $order[$a['stage']] <=> $order[$b['stage']]);

        return $hazards;
    }

    /**
     * @return Hazard|null
     */
    public function hazard(string $stage, string $hazard): ?array
    {
        foreach ($this->data['hazards'] as $row) {
            if ($row['stage'] === $stage && $row['hazard'] === $hazard) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Limits of one hazard at one stage, by card and option.
     *
     * @return list<Limit>
     */
    public function limits(string $stage, string $hazard): array
    {
        $limits = array_values(array_filter($this->data['limits'], fn (array $limit): bool => $limit['stage'] === $stage && $limit['hazard'] === $hazard));
        usort($limits, fn (array $a, array $b): int => strcmp($a['card'], $b['card']) ?: $a['opt'] <=> $b['opt']);

        return $limits;
    }

    /**
     * Every limit of the plan whose stage still exists.
     *
     * @return list<Limit>
     */
    public function allLimits(): array
    {
        $stages = array_flip(array_column($this->data['stages'], 'code'));

        return array_values(array_filter($this->data['limits'], fn (array $limit): bool => isset($stages[$limit['stage']])));
    }

    /**
     * @return Limit|null
     */
    public function limit(string $code): ?array
    {
        foreach ($this->data['limits'] as $limit) {
            if ($limit['code'] === $code) {
                return $limit;
            }
        }

        return null;
    }

    /**
     * The limit the plan table shows for a hazard: the default option, else the first.
     *
     * @return Limit|null
     */
    public function defaultLimit(string $stage, string $hazard): ?array
    {
        $limits = $this->limits($stage, $hazard);

        foreach ($limits as $limit) {
            if ($limit['def']) {
                return $limit;
            }
        }

        return $limits[0] ?? null;
    }

    public function classCount(string $stage, string $class): int
    {
        return count(array_filter($this->hazards($stage), fn (array $hazard): bool => $hazard['cls'] === $class));
    }

    /**
     * The highest class among a stage's hazards (CCP, then OPRP, then PRP), or null.
     */
    public function topClass(string $stage): ?string
    {
        foreach (['CCP', 'OPRP', 'PRP'] as $class) {
            if ($this->classCount($stage, $class) > 0) {
                return $class;
            }
        }

        return null;
    }

    /**
     * @return array{stages: int, hazards: int, ccp: int, oprp: int}
     */
    public function summary(): array
    {
        $hazards = $this->hazards();

        return [
            'stages' => count($this->data['stages']),
            'hazards' => count($hazards),
            'ccp' => count(array_filter($hazards, fn (array $hazard): bool => $hazard['cls'] === 'CCP')),
            'oprp' => count(array_filter($hazards, fn (array $hazard): bool => $hazard['cls'] === 'OPRP')),
        ];
    }

    /* ───────────── changing (a branch copy) ───────────── */

    /**
     * Adds a stage after $after (null: first) and returns its code (P001-S12 for PRD-0001).
     *
     * @param  Texts  $name
     */
    public function addStage(string $productCode, array $name, bool $conditional, ?string $after): string
    {
        $prefix = 'P'.self::productNumber($productCode).'-S';
        $highest = 0;

        foreach ($this->data['stages'] as $stage) {
            if (str_starts_with($stage['code'], $prefix)) {
                $highest = max($highest, (int) substr($stage['code'], strlen($prefix)));
            }
        }

        $code = sprintf('%s%02d', $prefix, $highest + 1);
        $order = array_column($this->stages(), 'code');
        $position = $after !== null && ($index = array_search($after, $order, true)) !== false ? $index + 1 : 0;
        array_splice($order, $position, 0, [$code]);

        $this->data['stages'][] = ['code' => $code, 'seq' => 0, 'name' => $name, 'cond' => $conditional];
        $this->resequence($order);

        return $code;
    }

    /**
     * @param  Texts  $name
     */
    public function updateStage(string $code, array $name, bool $conditional): void
    {
        foreach ($this->data['stages'] as &$stage) {
            if ($stage['code'] === $code) {
                $stage['name'] = $name;
                $stage['cond'] = $conditional;
            }
        }
    }

    /**
     * Moves a stage one place up ($direction -1) or down (+1).
     */
    public function moveStage(string $code, int $direction): void
    {
        $order = array_column($this->stages(), 'code');
        $index = array_search($code, $order, true);
        $target = $index === false ? -1 : $index + $direction;

        if ($index === false || $target < 0 || $target >= count($order)) {
            return;
        }

        [$order[$index], $order[$target]] = [$order[$target], $order[$index]];
        $this->resequence($order);
    }

    /**
     * Removes a stage with its hazards and limits.
     */
    public function removeStage(string $code): void
    {
        $this->data['stages'] = array_values(array_filter($this->data['stages'], fn (array $stage): bool => $stage['code'] !== $code));
        $this->data['hazards'] = array_values(array_filter($this->data['hazards'], fn (array $hazard): bool => $hazard['stage'] !== $code));
        $this->data['limits'] = array_values(array_filter($this->data['limits'], fn (array $limit): bool => $limit['stage'] !== $code));
        $this->resequence();
    }

    /**
     * @param  array{hazard: string, s: ?int, l: ?int, cls: ?string, measure: Texts, just: Texts, cand: bool}  $values
     */
    public function addHazard(string $stage, array $values): void
    {
        $this->data['hazards'][] = ['stage' => $stage, ...$values];
    }

    /**
     * Updates a hazard at a stage; when its general hazard changes, its limits follow it.
     *
     * @param  array<string, mixed>  $values
     */
    public function updateHazard(string $stage, string $hazard, array $values): void
    {
        $newCode = $values['hazard'] ?? $hazard;

        foreach ($this->data['hazards'] as &$row) {
            if ($row['stage'] === $stage && $row['hazard'] === $hazard) {
                $row = [...$row, ...$values];
            }
        }
        unset($row);

        if ($newCode !== $hazard) {
            foreach ($this->data['limits'] as &$limit) {
                if ($limit['stage'] === $stage && $limit['hazard'] === $hazard) {
                    $limit['hazard'] = $newCode;
                }
            }
        }
    }

    /**
     * Removes a hazard from a stage with its limits.
     */
    public function removeHazard(string $stage, string $hazard): void
    {
        $this->data['hazards'] = array_values(array_filter($this->data['hazards'], fn (array $row): bool => ! ($row['stage'] === $stage && $row['hazard'] === $hazard)));
        $this->data['limits'] = array_values(array_filter($this->data['limits'], fn (array $limit): bool => ! ($limit['stage'] === $stage && $limit['hazard'] === $hazard)));
    }

    /**
     * Adds a limit to a hazard at a stage: a new option on the hazard's card, or a new card if it has none.
     * Returns the new limit's code.
     *
     * @param  array<string, mixed>  $values
     */
    public function addLimit(string $productCode, string $stage, string $hazard, array $values): string
    {
        $card = $this->limits($stage, $hazard)[0]['card'] ?? $this->nextCard($productCode);
        $option = 1 + max(0, ...array_map(fn (array $limit): int => $limit['opt'], array_filter($this->data['limits'], fn (array $limit): bool => $limit['card'] === $card)));
        $code = $card.'-'.$option;

        $this->data['limits'][] = [
            ...self::blankLimit(),
            ...$values,
            'code' => $code, 'card' => $card, 'opt' => $option, 'stage' => $stage, 'hazard' => $hazard,
        ];
        $this->keepOneDefault($code);

        return $code;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function updateLimit(string $code, array $values): void
    {
        foreach ($this->data['limits'] as &$limit) {
            if ($limit['code'] === $code) {
                $limit = [...$limit, ...$values];
            }
        }
        unset($limit);

        $this->keepOneDefault($code);
    }

    public function removeLimit(string $code): void
    {
        $this->data['limits'] = array_values(array_filter($this->data['limits'], fn (array $limit): bool => $limit['code'] !== $code));
    }

    /**
     * The plan-table dialog: the hazard's S, L, class and control measure, and its default limit's values.
     * A limit is created (as the default of a new card) only when the dialog filled one in.
     *
     * @param  array{s: ?int, l: ?int, cls: ?string, measure: Texts}  $hazardValues
     * @param  array<string, mixed>|null  $limitValues  null: the dialog left the limit empty
     */
    public function updateRow(string $productCode, string $stage, string $hazard, array $hazardValues, ?array $limitValues): void
    {
        $this->updateHazard($stage, $hazard, $hazardValues);
        $limit = $this->defaultLimit($stage, $hazard);

        if ($limit !== null) {
            $blank = array_intersect_key(self::blankLimit(), array_flip(self::ROW_LIMIT_FIELDS));
            $this->updateLimit($limit['code'], $limitValues ?? $blank);
        } elseif ($limitValues !== null) {
            $this->addLimit($productCode, $stage, $hazard, [...$limitValues, 'cls' => $hazardValues['cls'], 'def' => true]);
        }
    }

    /* ───────────── helpers ───────────── */

    /**
     * The text of a {ar, en} value in the current locale, falling back to Arabic.
     *
     * @param  Texts|null  $texts
     */
    public static function text(?array $texts): string
    {
        return (string) ($texts[app()->getLocale()] ?? $texts['ar'] ?? array_values($texts ?? [])[0] ?? '');
    }

    /**
     * A limit with no values.
     *
     * @return array<string, mixed>
     */
    public static function blankLimit(): array
    {
        return [
            'cls' => null, 'label' => [], 'op' => null, 'v1' => null, 'v2' => null, 'unit' => null,
            'top' => null, 'tv' => null, 'tu' => null, 'text' => [], 'mon' => [], 'resp' => [], 'corr' => [], 'ver' => [], 'def' => false,
        ];
    }

    /**
     * Whether a numeric limit is set (otherwise the factory still has to fix it by a study).
     *
     * @param  Limit|null  $limit
     */
    public static function hasValue(?array $limit): bool
    {
        return $limit !== null && ($limit['v1'] !== null || $limit['op'] === 'Validated');
    }

    /**
     * The limit as one short line, e.g. "≥ 72 °C · ≥ 15 s"; falls back to the written text.
     *
     * @param  Limit  $limit
     */
    public static function summarize(array $limit): string
    {
        $symbol = ['>=' => '≥', '<=' => '≤', '<' => '<', '>' => '>'];

        $main = match (true) {
            $limit['op'] === 'range' => self::number($limit['v1']).' – '.self::number($limit['v2']).' '.$limit['unit'],
            $limit['op'] === 'Validated' => __('reference.limits.validated'),
            $limit['v1'] !== null => ($symbol[$limit['op']] ?? $limit['op']).' '.self::number($limit['v1']).' '.$limit['unit'],
            default => '',
        };

        if ($limit['tv'] !== null) {
            $main .= ' · '.($symbol[$limit['top']] ?? $limit['top']).' '.self::number($limit['tv']).' '.$limit['tu'];
        }

        return trim($main) !== '' ? trim($main) : self::text($limit['text']);
    }

    /**
     * What a reading must show to conform, and what counts as a deviation (≥ 72 °C → < 72 °C).
     *
     * @param  Limit|null  $limit
     * @return array{standard: string, deviation: string}
     */
    public static function standardAndDeviation(?array $limit): array
    {
        if ($limit === null) {
            return ['standard' => '—', 'deviation' => '—'];
        }

        $unit = $limit['unit'] ? ' '.$limit['unit'] : '';
        $standard = self::hasValue($limit) ? self::summarize($limit) : (self::text($limit['text']) ?: __('reference.limits.no_value'));

        $deviation = match (true) {
            $limit['op'] === '>=' && $limit['v1'] !== null => '< '.self::number($limit['v1']).$unit,
            $limit['op'] === '<=' && $limit['v1'] !== null => '> '.self::number($limit['v1']).$unit,
            $limit['op'] === 'range' && $limit['v1'] !== null => '< '.self::number($limit['v1']).' | > '.self::number($limit['v2']).$unit,
            default => __('product_plans.limits.any_deviation'),
        };

        return ['standard' => $standard, 'deviation' => $deviation];
    }

    public static function number(?float $value): string
    {
        return $value === null ? '' : rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    /**
     * "001" for PRD-0001.
     */
    public static function productNumber(string $productCode): string
    {
        return str_pad((string) (int) substr($productCode, 4), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Renumbers the stages 1…n in the given order (default: their current order).
     *
     * @param  list<string>|null  $order
     */
    private function resequence(?array $order = null): void
    {
        $position = array_flip($order ?? array_column($this->stages(), 'code'));

        foreach ($this->data['stages'] as &$stage) {
            $stage['seq'] = ($position[$stage['code']] ?? count($position)) + 1;
        }
        unset($stage);

        $stages = $this->stages();

        foreach ($stages as $index => $stage) {
            $stages[$index]['seq'] = $index + 1;
        }

        $this->data['stages'] = $stages;
    }

    /**
     * The next free card of the copy, in the workbook's form: 001-LC-0046.
     */
    private function nextCard(string $productCode): string
    {
        $highest = 0;

        foreach ($this->data['limits'] as $limit) {
            $highest = max($highest, (int) substr((string) strrchr($limit['card'], '-'), 1));
        }

        return sprintf('%s-LC-%04d', self::productNumber($productCode), $highest + 1);
    }

    /**
     * When $code is a default option, the other options of its card stop being the default.
     */
    private function keepOneDefault(string $code): void
    {
        $chosen = $this->limit($code);

        if ($chosen === null || ! $chosen['def']) {
            return;
        }

        foreach ($this->data['limits'] as &$limit) {
            if ($limit['card'] === $chosen['card'] && $limit['code'] !== $code) {
                $limit['def'] = false;
            }
        }
    }
}
