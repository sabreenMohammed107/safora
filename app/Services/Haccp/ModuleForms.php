<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\HaccpModule;
use App\Models\ClientBranch;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use App\Models\HaccpPlanTemplate;
use App\Services\Forms\FormText;
use App\Services\Forms\LayoutConverter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;

/**
 * Record tables of the linked HACCP modules (Sprint 8, prototype moduleForm()): every section of a
 * linked plan, control point, critical limit or traceability product is a table of records, described
 * with the same field shape as form records (LayoutConverter), so RecordValidator and the record views
 * are shared. Plan sections also carry template rows that fill the branch's copy once (ModuleSeeder).
 *
 * @phpstan-import-type Field from LayoutConverter
 * @phpstan-import-type Option from LayoutConverter
 */
class ModuleForms
{
    /**
     * Product dispositions after a deviation.
     *
     * @var list<string>
     */
    public const array DISPOSITIONS = ['hold', 'rework', 'destroy', 'release_after_evaluation'];

    /**
     * Plan sections without template rows: they are logs the branch fills from scratch.
     *
     * @var list<string>
     */
    public const array PLAN_LOG_SECTIONS = ['monitor', 'deviation'];

    public function title(HaccpModule $module, Model $item): string
    {
        return match ($module) {
            HaccpModule::Plan, HaccpModule::Trace => (string) $item->name,
            HaccpModule::ControlPoint => $item->criticalLimit->product.' · '.$item->step,
            HaccpModule::CriticalLimit => $item->product.' · '.$item->step,
        };
    }

    /**
     * The item's code as clients see it (also its route key).
     */
    public function code(HaccpModule $module, Model $item): string
    {
        return match ($module) {
            HaccpModule::Plan => $item->doc_no,
            default => $item->code,
        };
    }

    public function sectionLabel(HaccpModule $module, string $section): string
    {
        return match ($module) {
            HaccpModule::Plan => __('library.plans.sections.'.$section),
            HaccpModule::Trace => LibrarySchema::traceTabs()[$section]['code'].' '.__('library.trace.tabs.'.$section),
            default => __('modules.sections.'.$section),
        };
    }

    public function sectionIcon(HaccpModule $module, string $section): string
    {
        return match ($module) {
            HaccpModule::Plan => LibrarySchema::PLAN_SECTIONS[$section]['icon'],
            HaccpModule::Trace => LibrarySchema::traceTabs()[$section]['icon'],
            default => $section === 'deviation' ? 'fa-triangle-exclamation' : 'fa-clipboard-list',
        };
    }

    /**
     * The critical limit readings of this item are checked against, if any.
     */
    public function limitOf(HaccpModule $module, Model $item): ?HaccpCriticalLimit
    {
        return match ($module) {
            HaccpModule::ControlPoint => $item->criticalLimit,
            HaccpModule::CriticalLimit => $item,
            default => null,
        };
    }

    /**
     * @return list<Field>
     */
    public function fields(HaccpModule $module, Model $item, string $section): array
    {
        return match ($module) {
            HaccpModule::Plan => $this->planFields($item, $section),
            HaccpModule::ControlPoint => $section === 'deviation' ? $this->deviationFields() : $this->readingFields($item->criticalLimit, 'batch', withVerifier: true),
            HaccpModule::CriticalLimit => $this->readingFields($item, 'where', withVerifier: false),
            HaccpModule::Trace => $this->traceFields($section),
        };
    }

    /**
     * Template rows of a plan section in the current language (choices as values), ready to become the
     * branch's records. Logs and the other modules have none.
     *
     * @return list<array<string, string|int|float|null>>
     */
    public function seedRows(HaccpModule $module, Model $item, string $section, ClientBranch $branch): array
    {
        if ($module !== HaccpModule::Plan || in_array($section, self::PLAN_LOG_SECTIONS, true)) {
            return [];
        }

        /** @var HaccpPlanTemplate $item */
        $text = fn (mixed $cell): string => is_array($cell) ? FormText::in($cell) : (string) ($cell ?? '');
        $refs = fn (string $key): array => HaccpPlanRef::rows($key);

        return match ($section) {
            'doc' => $this->docRows($item, $branch),
            'team' => array_map(fn (array $row): array => [
                'role' => $text($row['role'] ?? ''), 'name' => null, 'title' => $text($row['title'] ?? ''),
                'qualification' => $text($row['qualification'] ?? ''), 'responsibilities' => $text($row['responsibilities'] ?? ''),
                'backup' => $text($row['backup'] ?? ''), 'evidence' => $text($row['evidence'] ?? ''),
            ], $refs('team')),
            'product' => array_map(fn (array $row): array => ['item' => $text($row['item'] ?? ''), 'value' => $text($row['value'] ?? '')], $item->table('product')),
            'flow' => $this->flowRows($item),
            'method' => array_map(fn (array $row): array => [
                'el' => $text($row['el'] ?? ''), 'def' => $text($row['def'] ?? ''), 'scale' => $text($row['scale'] ?? ''), 'rule' => $text($row['rule'] ?? ''),
            ], $refs('method')),
            'hazards' => array_map(fn (array $row): array => [
                'step' => $text($row['step'] ?? ''), 'type' => $row['type'] ?? null, 'hazard' => $text($row['hazard'] ?? ''),
                's' => is_numeric($row['s'] ?? null) ? $row['s'] + 0 : null, 'l' => is_numeric($row['l'] ?? null) ? $row['l'] + 0 : null,
                'score' => is_numeric($row['s'] ?? null) && is_numeric($row['l'] ?? null) ? $row['s'] * $row['l'] : null,
                'control' => $text($row['controls'] ?? ''), 'decision' => $row['cls'] ?? null, 'justification' => $text($row['justification'] ?? ''),
            ], $item->table('hazards')),
            'decision' => array_map(fn (array $row): array => [
                'state' => $text($row['state'] ?? ''), 'control' => $text($row['control'] ?? ''), 'next' => $text($row['next'] ?? ''), 'outcome' => $text($row['outcome'] ?? ''),
            ], $refs('decision')),
            'ccp' => array_map(fn (array $row): array => collect(['id', 'step', 'hazard', 'limit', 'monitoring', 'responsible', 'correction', 'verification', 'record', 'revalidation'])
                ->mapWithKeys(fn (string $key): array => [$key => $text($row[$key] ?? '')])->all(), $item->table('ccps')),
            'oprp' => array_map(fn (array $row): array => collect(['id', 'step', 'hazard', 'criteria', 'monitoring', 'responsible', 'action', 'verification', 'record'])
                ->mapWithKeys(fn (string $key): array => [$key => $text($row[$key] ?? '')])->all(), $item->table('oprps')),
            'prp' => array_values(array_map(fn (int $index, array $row): array => [
                'no' => $index + 1, 'name' => $text($row['name'] ?? ''), 'controls' => $text($row['controls'] ?? ''),
                'freq' => $text($row['frequency'] ?? ''), 'owner' => null, 'record' => null,
            ], array_keys($refs('prp')), $refs('prp'))),
            'verify' => array_map(fn (array $row): array => [
                'type' => $text($row['type'] ?? ''), 'activity' => $text($row['activity'] ?? ''), 'criterion' => $text($row['criterion'] ?? ''),
                'freq' => $text($row['freq'] ?? ''), 'owner' => $text($row['owner'] ?? ''), 'record' => $text($row['record'] ?? ''), 'onFail' => $text($row['onFail'] ?? ''),
            ], $refs('verify')),
            default => [],
        };
    }

    /**
     * @return list<Field>
     */
    private function planFields(HaccpPlanTemplate $plan, string $section): array
    {
        $outcomes = $this->options(LibrarySchema::CONTROL_OUTCOMES, 'library.options.');
        $points = $this->planPoints($plan);

        return match ($section) {
            'doc' => [$this->field('item', 'text', true), $this->field('value', 'textarea')],
            'team' => [
                $this->field('role', 'text', true), $this->field('name', 'text', true), $this->field('title'), $this->field('qualification'),
                $this->field('responsibilities', 'textarea'), $this->field('backup'), $this->field('evidence'),
            ],
            'product' => [$this->field('item', 'text', true), $this->field('value', 'textarea', true)],
            'flow' => [
                $this->field('no', 'number', true), $this->field('step', 'text', true), $this->field('inputs', 'textarea'),
                $this->field('control', 'select', false, $outcomes), $this->field('verified'),
            ],
            'method' => [$this->field('el', 'text', true), $this->field('def', 'textarea'), $this->field('scale'), $this->field('rule', 'textarea')],
            'hazards' => [
                $this->field('step', 'text', true), $this->field('type', 'select', true, $this->options(['biological', 'chemical', 'physical', 'allergen'], 'library.options.')),
                $this->field('hazard', 'text', true), $this->field('s', 'number'), $this->field('l', 'number'), $this->field('score', 'number'),
                $this->field('control', 'textarea'), $this->field('decision', 'select', false, $outcomes), $this->field('justification', 'textarea'),
            ],
            'decision' => [$this->field('state', 'text', true), $this->field('control'), $this->field('next'), $this->field('outcome')],
            'ccp' => [
                $this->field('id', 'text', true), $this->field('step'), $this->field('hazard'), $this->field('limit', 'textarea', true),
                $this->field('monitoring', 'textarea'), $this->field('responsible'), $this->field('correction', 'textarea'),
                $this->field('verification', 'textarea'), $this->field('record'), $this->field('revalidation'),
            ],
            'oprp' => [
                $this->field('id', 'text', true), $this->field('step'), $this->field('hazard'), $this->field('criteria', 'textarea', true),
                $this->field('monitoring', 'textarea'), $this->field('responsible'), $this->field('action', 'textarea'),
                $this->field('verification', 'textarea'), $this->field('record'),
            ],
            'prp' => [
                $this->field('no', 'number', true), $this->field('name', 'text', true), $this->field('controls', 'textarea'),
                $this->field('freq'), $this->field('owner'), $this->field('record'),
            ],
            'monitor' => [
                $this->field('date', 'date', true), $this->field('time', 'time'), $this->field('batch'),
                $this->field('point', 'select', true, $points), $this->field('measured'), $this->field('value', 'text', true),
                $this->field('limit'), $this->field('ok', 'passfail', true, LayoutConverter::passFailOptions()),
                $this->field('action', 'textarea'), $this->field('by', 'sign', true), $this->field('verifier', 'sign'),
            ],
            'verify' => [
                $this->field('type', 'text', true), $this->field('activity', 'text', true), $this->field('criterion', 'textarea'),
                $this->field('freq'), $this->field('owner'), $this->field('record'), $this->field('onFail', 'textarea'),
                $this->field('date', 'date'), $this->field('result', 'passfail', false, LayoutConverter::passFailOptions()), $this->field('findings', 'textarea'),
            ],
            'deviation' => [
                $this->field('date', 'date', true), $this->field('point', 'select', true, $points), $this->field('deviation', 'textarea', true),
                $this->field('batch'), $this->field('correction', 'textarea'), $this->field('rootCause', 'textarea'),
                $this->field('corrective', 'textarea'), $this->field('owner'),
                $this->field('effective', 'passfail', false, LayoutConverter::passFailOptions()),
                $this->dispositionField(), $this->statusField(), $this->field('by', 'sign'),
            ],
            default => abort(404),
        };
    }

    /**
     * Monitoring (control point) or readings (critical limit): the "within limit" field is computed from
     * the reading when the limit is one-sided (ModuleRecordController).
     *
     * @return list<Field>
     */
    private function readingFields(HaccpCriticalLimit $limit, string $whereKey, bool $withVerifier): array
    {
        return [
            $this->field('date', 'date', true), $this->field('time', 'time', true), $this->field($whereKey),
            [...$this->field('value', 'number', true), ...(filled($limit->unit) ? ['unit' => $limit->unit] : [])],
            $this->field('ok', 'passfail', true, LayoutConverter::passFailOptions()),
            $this->field('action', 'textarea'), $this->field('by', 'sign', true),
            ...($withVerifier ? [$this->field('verifier', 'sign')] : []),
        ];
    }

    /**
     * @return list<Field>
     */
    private function deviationFields(): array
    {
        return [
            $this->field('date', 'date', true), $this->field('deviation', 'textarea', true), $this->field('batch'),
            $this->field('correction', 'textarea'), $this->field('corrective', 'textarea'),
            $this->dispositionField(), $this->statusField(),
        ];
    }

    /**
     * @return Field
     */
    private function dispositionField(): array
    {
        return $this->field('disposition', 'select', false, $this->options(self::DISPOSITIONS, 'modules.dispositions.'));
    }

    /**
     * Open / closed: an open deviation counts as an open nonconformity (RecordValidator).
     *
     * @return Field
     */
    private function statusField(): array
    {
        return $this->field('status', 'select', true, $this->options(['open', 'closed'], 'library.options.'));
    }

    /**
     * @return list<Field>
     */
    private function traceFields(string $tab): array
    {
        $definition = LibrarySchema::traceTabs()[$tab] ?? abort(404);

        return array_map(fn (int $index, array $column): array => $this->field(
            $column['key'],
            $column['type'],
            $index === 0,
            isset($column['options']) ? $this->options($column['options'], 'library.options.') : null,
        ), array_keys($definition['fields']), $definition['fields']);
    }

    /**
     * The plan's CCP and OPRP rows as choices ("CCP-1 — Cooking").
     *
     * @return list<Option>
     */
    private function planPoints(HaccpPlanTemplate $plan): array
    {
        $rows = [...$plan->table('ccps'), ...$plan->table('oprps')];

        return array_values(array_filter(array_map(function (array $row): ?array {
            $id = trim((string) ($row['id'] ?? ''));
            $step = is_array($row['step'] ?? null) ? $row['step'] : FormText::make((string) ($row['step'] ?? ''));

            return $id === '' ? null : [
                'value' => $id,
                'ar' => trim($id.' — '.$step['ar'], ' —'),
                'en' => filled($step['en'] ?? null) ? $id.' — '.$step['en'] : '',
            ];
        }, $rows)));
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function docRows(HaccpPlanTemplate $plan, ClientBranch $branch): array
    {
        $values = [
            'doc_no' => $plan->doc_no,
            'version' => $plan->version,
            'issue_date' => $plan->issue_date?->toDateString(),
            'review_cycle' => $plan->review_cycle,
            'scope' => $plan->scope,
            'doc_status' => $plan->doc_status,
            'site' => $branch->client->company.' — '.$branch->name,
            'prepared_by' => null,
            'reviewed_by' => null,
            'approved_by' => null,
        ];

        return array_map(fn (string $key, ?string $value): array => ['item' => __('modules.doc_items.'.$key), 'value' => filled($value) ? $value : null], array_keys($values), $values);
    }

    /**
     * Flow steps numbered, each classified CCP / OPRP / PRP from the plan's CCP and OPRP rows.
     *
     * @return list<array<string, string|int|null>>
     */
    private function flowRows(HaccpPlanTemplate $plan): array
    {
        $stepsOf = fn (string $table): array => array_map(fn (array $row): string => trim(FormText::in($row['step'] ?? '', 'ar')), $plan->table($table));
        $ccpSteps = $stepsOf('ccps');
        $oprpSteps = $stepsOf('oprps');

        return array_values(array_map(function (int $index, array $row) use ($ccpSteps, $oprpSteps): array {
            $arabic = trim(FormText::in($row['step'] ?? '', 'ar'));

            return [
                'no' => $index + 1,
                'step' => FormText::in($row['step'] ?? ''),
                'inputs' => null,
                'control' => in_array($arabic, $ccpSteps, true) ? 'CCP' : (in_array($arabic, $oprpSteps, true) ? 'OPRP' : 'PRP'),
                'verified' => null,
            ];
        }, array_keys($plan->table('flow')), $plan->table('flow')));
    }

    /**
     * A record field labelled from lang/{ar,en}/modules.php (fields), falling back to the library's
     * column labels.
     *
     * @param  list<Option>|null  $options
     * @return Field
     */
    private function field(string $key, string $type = 'text', bool $required = false, ?array $options = null): array
    {
        $labelKey = Lang::has('modules.fields.'.$key) ? 'modules.fields.'.$key : 'library.columns.'.$key;

        return [
            'key' => $key,
            'label' => FormText::trans($labelKey),
            'type' => $type,
            'required' => $required,
            ...($options !== null ? ['options' => $options] : []),
        ];
    }

    /**
     * @param  list<string>  $values
     * @return list<Option>
     */
    private function options(array $values, string $prefix): array
    {
        return array_map(fn (string $value): array => ['value' => $value, ...FormText::trans($prefix.$value)], $values);
    }
}
