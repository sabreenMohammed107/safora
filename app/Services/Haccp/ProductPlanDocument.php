<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\StageHazardClass;
use App\Models\GeneralHazard;
use App\Models\Product;
use App\Models\ProductPlanDetail;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A product's HACCP plan as one document (5_HACCPPlans.html): the fixed 14-section template filled from
 * the product, its stages, the hazards at each stage and their limits, plus the plan-only fields
 * (document control, description items, raw materials). Saving writes the stages, hazards and limits
 * back to the product — the same data the product page edits.
 */
final class ProductPlanDocument
{
    /** Product-description items of the template; the first two are computed from the raw materials. */
    public const array DESCRIPTION_ITEMS = ['ingredients', 'allergens', 'safety_properties', 'packaging', 'shelf_life', 'intended_use', 'consumers', 'distribution', 'labelling', 'statement'];

    /** @var list<string> */
    private const array DERIVED_ITEMS = ['ingredients', 'allergens'];

    /** Font Awesome icon of each sector (SEC-01 … SEC-17). */
    public const array SECTOR_ICONS = [
        'SEC-01' => 'fa-bottle-water', 'SEC-02' => 'fa-cow', 'SEC-03' => 'fa-ice-cream', 'SEC-04' => 'fa-wheat-awn',
        'SEC-05' => 'fa-bread-slice', 'SEC-06' => 'fa-candy-cane', 'SEC-07' => 'fa-drumstick-bite', 'SEC-08' => 'fa-fish',
        'SEC-09' => 'fa-apple-whole', 'SEC-10' => 'fa-jar', 'SEC-11' => 'fa-bowl-food', 'SEC-12' => 'fa-oil-can',
        'SEC-13' => 'fa-egg', 'SEC-14' => 'fa-flask', 'SEC-15' => 'fa-mug-hot', 'SEC-16' => 'fa-baby', 'SEC-17' => 'fa-seedling',
    ];

    public function __construct(
        private readonly ProductPlans $plans,
        private readonly RawMaterialLibrary $raw,
        private readonly RiskClassifier $classifier,
        private readonly StageLimits $limits,
    ) {}

    /**
     * Every SAFORA product for the picker, with its document number (HACCP-… or TR-…).
     *
     * @return list<array{code: string, name: string, en: string, batch: string, sector: ?int, storage: ?int, doc: string, icon: string}>
     */
    public function picker(string $prefix = 'HACCP'): array
    {
        $products = Product::query()->whereNull('client_id')->with('sector:id,key')->orderBy('code')->get(['id', 'code', 'name', 'batch_code', 'sector_id', 'storage_type_id']);
        $numbers = $this->plans->documentNumbers($products);

        return $products->map(fn (Product $product): array => [
            'code' => $product->code,
            'name' => $product->name,
            'en' => (string) $product->getTranslation('name', 'en', false),
            'batch' => (string) $product->batch_code,
            'sector' => $product->sector_id,
            'storage' => $product->storage_type_id,
            'doc' => $prefix.substr($numbers[$product->code], 5),
            'icon' => self::SECTOR_ICONS[$product->sector?->key] ?? 'fa-box',
        ])->all();
    }

    /**
     * @return Collection<int, StorageType>
     */
    public function storageTypes(): Collection
    {
        return StorageType::query()->orderBy('sort_order')->orderBy('code')->get();
    }

    /**
     * The editable plan of one product.
     *
     * @return array<string, mixed>
     */
    public function build(Product $product): array
    {
        $product->loadMissing(['sector', 'storageType', 'planDetail', 'stages.hazards.generalHazard', 'stages.hazards.criticalLimits']);
        $detail = $product->planDetail;
        $description = $detail?->description ?? [];

        $flow = [];
        $hazards = [];
        $limits = [];

        foreach ($product->stages as $stage) {
            $flow[] = ['code' => $stage->code, 'name' => self::text($stage, 'name'), 'cond' => $stage->is_conditional];

            foreach ($stage->hazards as $hazard) {
                $hazards[] = [
                    'id' => $hazard->id, 'stage' => $stage->code, 'hazard' => $hazard->generalHazard->code,
                    's' => $hazard->severity, 'l' => $hazard->likelihood, 'cls' => $hazard->plan_class?->value ?? '',
                    'measure' => self::text($hazard, 'control_measure'),
                    'just' => self::text($hazard, 'justification'),
                    'cand' => $hazard->ccp_candidate,
                ];

                foreach ($hazard->criticalLimits as $limit) {
                    $limits[] = [
                        'code' => $limit->code, 'card' => $limit->card, 'opt' => $limit->option_no, 'stage' => $stage->code, 'hazard' => $hazard->generalHazard->code,
                        'label' => self::text($limit, 'option_label'), 'summary' => $limit->hasValue() ? $limit->summary() : '',
                        'text' => self::text($limit, 'limit_text'),
                        'mon' => self::text($limit, 'monitoring'), 'resp' => self::text($limit, 'responsible'),
                        'corr' => self::text($limit, 'correction'), 'ver' => self::text($limit, 'verification'),
                        'def' => $limit->is_default,
                    ];
                }
            }
        }

        return [
            'id' => $product->code,
            'batch' => (string) $product->batch_code,
            'nameAr' => self::text($product, 'name'),
            'nameEn' => app()->getLocale() === 'en' ? '' : (string) $product->getTranslation('name', 'en', false),
            'activity' => self::text($product, 'activity'),
            'recall' => self::text($product, 'recall_example'),
            'sectorName' => (string) $product->sector?->name,
            'storageName' => (string) $product->storageType?->name,
            'storageCode' => (string) $product->storageType?->code,
            'icon' => self::SECTOR_ICONS[$product->sector?->key] ?? 'fa-box',
            'version' => (string) $detail?->version,
            'issueDate' => (string) $detail?->issue_date,
            'reviewCycle' => (string) $detail?->review_cycle,
            'scope' => $detail?->scope ?? implode(' – ', array_filter([self::text($product, 'activity'), self::text($product, 'name')])),
            'docStatus' => $detail?->doc_status ?? __('plans.doc.default_status'),
            'product' => self::descriptionRows($description, $detail?->extra_rows ?? []),
            'flow' => $flow,
            'hazards' => $hazards,
            'limits' => $limits,
            'raw' => $detail?->raw_materials ?? $this->raw->suggested($product->code),
            'rawEdited' => $detail?->raw_materials !== null,
        ];
    }

    /**
     * The general hazards a stage can list (code, Arabic name, group).
     *
     * @return list<array{code: string, ar: string, type: string}>
     */
    public function generalHazards(): array
    {
        return GeneralHazard::query()->orderBy('code')->get(['code', 'name', 'group'])
            ->map(fn (GeneralHazard $hazard): array => [
                'code' => $hazard->code,
                'ar' => self::text($hazard, 'name'),
                'type' => $hazard->groupLabel(),
            ])->all();
    }

    /**
     * Writes a plan edited on the page: stages (renamed, added, moved, removed), the hazards at each stage,
     * the texts of their limits (and new limit cards for CCP / OPRP rows given a text), and the plan-only fields.
     *
     * @param  array<string, mixed>  $plan  validated by ProductPlanDocumentRequest
     */
    public function save(Product $product, array $plan): void
    {
        DB::transaction(function () use ($product, $plan): void {
            Product::query()->whereKey($product->id)->lockForUpdate()->first();

            $stageIds = $this->saveStages($product, $plan['flow']);
            $hazardIds = $this->saveHazards($product, $stageIds, $plan['hazards']);
            $this->saveLimits($hazardIds, $plan['limits']);
            $this->saveDetails($product, $plan);
        });
    }

    /**
     * @param  list<array{code: string, name: string, cond: bool}>  $flow
     * @return array<string, int> stage code → id
     */
    private function saveStages(Product $product, array $flow): array
    {
        $existing = $product->stages()->get()->keyBy('code');
        $prefix = sprintf('P%03d-S', (int) substr($product->code, 4));
        $ids = [];

        foreach ($flow as $index => $step) {
            $stage = $existing->get($step['code']);

            if ($stage === null) {
                if (! str_starts_with($step['code'], $prefix) || ProductStage::query()->where('code', $step['code'])->exists()) {
                    throw ValidationException::withMessages(['flow' => __('plans.errors.stage_code', ['code' => $step['code']])]);
                }

                $stage = $product->stages()->make(['code' => $step['code'], 'sequence' => $index + 1]);
            }

            self::putText($stage, 'name', $step['name']);
            $stage->is_conditional = (bool) $step['cond'];
            $stage->save();
            $ids[$stage->code] = $stage->id;
        }

        $existing->reject(fn (ProductStage $stage): bool => isset($ids[$stage->code]))->each->delete();
        $product->resequenceStages(array_values($ids));

        return $ids;
    }

    /**
     * @param  array<string, int>  $stageIds
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, StageHazard> "stage|LH-xx" → saved stage hazard
     */
    private function saveHazards(Product $product, array $stageIds, array $rows): array
    {
        $generalIds = GeneralHazard::query()->pluck('id', 'code');
        $existing = StageHazard::query()->whereIn('stage_id', array_values($stageIds))->with('generalHazard:id,code')->get()
            ->keyBy(fn (StageHazard $hazard): string => $hazard->stage_id.'|'.$hazard->general_hazard_id);
        $saved = [];

        foreach ($rows as $row) {
            $stageId = $stageIds[$row['stage']] ?? null;
            $generalId = $generalIds[$row['hazard']] ?? null;

            if ($stageId === null || $generalId === null) {
                throw ValidationException::withMessages(['hazards' => __('plans.errors.hazard_row', ['stage' => $row['stage'], 'hazard' => $row['hazard']])]);
            }

            $hazard = $existing->get($stageId.'|'.$generalId) ?? new StageHazard(['stage_id' => $stageId, 'general_hazard_id' => $generalId]);
            $before = $hazard->exists ? $hazard->plan_class : null;
            $severity = $row['s'] === null ? null : (int) $row['s'];
            $likelihood = $row['l'] === null ? null : (int) $row['l'];

            $posted = StageHazardClass::tryFrom((string) $row['cls']);
            $untouched = $hazard->exists && $hazard->severity === $severity && $hazard->likelihood === $likelihood && $before === $posted;

            // Only rows whose S, L or class changed go through the S×L bands; the rest keep their class.
            $hazard->severity = $severity;
            $hazard->likelihood = $likelihood;
            $hazard->plan_class = $untouched ? $before : $this->classifier->resolve($severity, $likelihood, $posted);
            self::putText($hazard, 'control_measure', (string) $row['measure']);
            self::putText($hazard, 'justification', (string) $row['just']);
            $hazard->ccp_candidate = (bool) ($row['cand'] ?? false);
            $hazard->save();

            // A class changed on the plan carries over to the hazard's limit cards (as the mockup saves them).
            if ($hazard->wasRecentlyCreated === false && $before !== $hazard->plan_class) {
                StageCriticalLimit::query()->where('stage_hazard_id', $hazard->id)->update(['control_class' => $hazard->plan_class?->value]);
            }

            $saved[$row['stage'].'|'.$row['hazard']] = $hazard;
        }

        $keep = array_map(fn (StageHazard $hazard): int => $hazard->id, $saved);
        $existing->reject(fn (StageHazard $hazard): bool => in_array($hazard->id, $keep, true))->each->delete();

        return $saved;
    }

    /**
     * @param  array<string, StageHazard>  $hazards
     * @param  list<array<string, mixed>>  $rows
     */
    private function saveLimits(array $hazards, array $rows): void
    {
        $texts = ['text' => 'limit_text', 'mon' => 'monitoring', 'resp' => 'responsible', 'corr' => 'correction', 'ver' => 'verification'];

        foreach ($rows as $row) {
            $hazard = $hazards[$row['stage'].'|'.$row['hazard']] ?? null;

            if ($hazard === null) {
                continue;
            }

            if (filled($row['code'] ?? null)) {
                $limit = StageCriticalLimit::query()->where('code', $row['code'])->where('stage_hazard_id', $hazard->id)->first();

                if ($limit !== null) {
                    foreach ($texts as $key => $field) {
                        self::putText($limit, $field, (string) ($row[$key] ?? ''));
                    }
                    $limit->save();
                }

                continue;
            }

            // A new card for a CCP / OPRP row is kept only when something was written in it.
            $values = array_map(fn (string $key): string => trim((string) ($row[$key] ?? '')), array_keys($texts));

            if (array_filter($values) === []) {
                continue;
            }

            $this->limits->add($hazard, [
                ...array_combine(array_values($texts), array_map(fn (string $value): ?array => $value === '' ? null : [app()->getLocale() => $value], $values)),
                'control_class' => $hazard->plan_class?->value,
                'is_default' => true,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    /**
     * Raw materials as saved: named rows only, known roles and allergens, numbers as numbers.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function cleanRaw(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn (array $row): bool => trim((string) ($row['name'] ?? '')) !== ''));

        return array_map(fn (array $row): array => [
            'key' => (string) ($row['key'] ?? ''), 'name' => trim((string) $row['name']), 'role' => (string) ($row['role'] ?? ''),
            'pct' => ($row['pct'] ?? null) === null || $row['pct'] === '' ? null : (float) $row['pct'],
            'nature' => (string) ($row['nature'] ?? ''), 'allergens' => array_values(array_intersect(RawMaterialLibrary::ALLERGENS, $row['allergens'] ?? [])),
            'halal' => (bool) ($row['halal'] ?? false),
            'hazards' => (string) ($row['hazards'] ?? ''), 'storage' => (string) ($row['storage'] ?? ''), 'spec' => (string) ($row['spec'] ?? ''),
            'supplier' => (string) ($row['supplier'] ?? ''), 'origin' => (string) ($row['origin'] ?? ''),
        ], $rows);
    }

    /**
     * The product-description rows as saved: the template items with a value, and the custom rows.
     *
     * @param  list<array{item: string, value: string, custom: bool}>  $rows
     * @return array{description: array<string, string>, extra: list<array{item: string, value: string}>}
     */
    public static function cleanDescription(array $rows): array
    {
        return [
            'description' => collect($rows)->reject(fn (array $row): bool => $row['custom'])
                ->filter(fn (array $row): bool => in_array($row['item'], self::DESCRIPTION_ITEMS, true) && trim((string) $row['value']) !== '')
                ->mapWithKeys(fn (array $row): array => [$row['item'] => trim((string) $row['value'])])->all(),
            'extra' => collect($rows)->filter(fn (array $row): bool => $row['custom'] && (trim((string) $row['item']) !== '' || trim((string) $row['value']) !== ''))
                ->map(fn (array $row): array => ['item' => trim((string) $row['item']), 'value' => trim((string) $row['value'])])->values()->all(),
        ];
    }

    /**
     * The product-description rows of the page from saved description items and custom rows.
     *
     * @param  array<string, string>  $description
     * @param  list<array{item?: string, value?: string}>  $extra
     * @return list<array{item: string, value: string, custom: bool}>
     */
    public static function descriptionRows(array $description, array $extra): array
    {
        return [
            ...collect(self::DESCRIPTION_ITEMS)
                ->reject(fn (string $item): bool => in_array($item, self::DERIVED_ITEMS, true) && blank($description[$item] ?? null))
                ->map(fn (string $item): array => ['item' => $item, 'value' => (string) ($description[$item] ?? ''), 'custom' => false])
                ->values()->all(),
            ...array_map(fn (array $row): array => ['item' => (string) ($row['item'] ?? ''), 'value' => (string) ($row['value'] ?? ''), 'custom' => true], $extra),
        ];
    }

    /**
     * A translatable text in the current locale, falling back to Arabic.
     */
    private static function text(Model $model, string $field): string
    {
        return (string) $model->getTranslation($field, app()->getLocale());
    }

    /**
     * Writes a text edited on the page into the current locale. In English an untouched Arabic fallback is not
     * copied into the English text, so the glossary can still fill it.
     */
    private static function putText(Model $model, string $field, string $value): void
    {
        $value = trim($value);
        $locale = app()->getLocale();

        if ($locale !== 'ar' && $value === trim((string) $model->getTranslation($field, 'ar', false)) && blank($model->getTranslation($field, $locale, false))) {
            return;
        }

        $model->setTranslation($field, $locale, $value);
    }

    private function saveDetails(Product $product, array $plan): void
    {
        $raw = self::cleanRaw($plan['raw']);
        ['description' => $description, 'extra' => $extra] = self::cleanDescription($plan['product']);

        ProductPlanDetail::query()->updateOrCreate(['product_id' => $product->id], [
            'version' => $plan['version'] ?: null,
            'issue_date' => $plan['issueDate'] ?: null,
            'review_cycle' => $plan['reviewCycle'] ?: null,
            'scope' => $plan['scope'],
            'doc_status' => $plan['docStatus'],
            'description' => $description,
            'extra_rows' => $extra,
            'raw_materials' => RawMaterialLibrary::same($raw, $this->raw->suggested($product->code)) ? null : $raw,
        ]);
    }
}
