<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use App\Models\GeneralHazard;
use App\Models\PlanDraft;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use App\Services\Haccp\RiskClassifier;
use App\Services\Haccp\StageLimits;
use Illuminate\Support\Facades\DB;

/**
 * Creates the library product from a draft, on the admin's click: the product (PRD-nnnn), its accepted stages in
 * order, the accepted hazards of those stages (a proposed new hazard becomes a general hazard LH-xx), their S×L and
 * class (through the S×L bands, like the product page), and their accepted limits. Every CCP / OPRP hazard left
 * without a limit gets an empty card «للمراجعة». Pending and rejected suggestions are left out. Everything is
 * written through Eloquent, so the audit trail records it under the admin.
 */
final class PlanDraftCommitter
{
    public function __construct(
        private RiskClassifier $classifier,
        private StageLimits $limits,
    ) {}

    public function commit(PlanDraft $draft): Product
    {
        return DB::transaction(function () use ($draft): Product {
            $draft = PlanDraft::query()->lockForUpdate()->findOrFail($draft->id);

            if (! $draft->isOpen()) {
                throw new DraftException(__('assistant.drafts.not_open'));
            }

            $data = (new PlanDraftBuilder($draft->data))->data();
            $problems = $this->problems($data);

            if ($problems !== []) {
                throw new DraftException(implode(' ', $problems));
            }

            Product::query()->lockForUpdate()->count();
            $item = $data['product'];
            $product = Product::create([
                'code' => Product::nextCatalogueCode(),
                'name' => $item['name'],
                'sector_id' => Sector::query()->where('key', $item['sector'])->value('id'),
                'storage_type_id' => StorageType::query()->where('code', $item['storage'])->value('id'),
                'batch_code' => $item['batch_code'] ?: null,
                'activity' => filled($item['activity'] ?? null) ? ['ar' => $item['activity']] : null,
                'recall_example' => filled($item['recall_example'] ?? null) ? ['ar' => $item['recall_example']] : null,
                'active' => true,
            ]);

            $newHazards = [];
            $sequence = 0;

            foreach ($data['stages'] as $stage) {
                if ($stage['status'] !== PlanDraftBuilder::ACCEPTED) {
                    continue;
                }

                $productStage = ProductStage::create([
                    'product_id' => $product->id,
                    'code' => $product->nextStageCode(),
                    'sequence' => ++$sequence,
                    'name' => $stage['name'],
                    'is_conditional' => (bool) $stage['is_conditional'],
                ]);

                foreach ($stage['hazards'] as $hazard) {
                    if ($hazard['status'] === PlanDraftBuilder::ACCEPTED) {
                        $this->createHazard($productStage, $hazard, $newHazards);
                    }
                }
            }

            $product->resequenceStages();

            $draft->forceFill(['status' => PlanDraft::STATUS_CREATED, 'product_id' => $product->id])->save();

            return $product;
        });
    }

    /**
     * Why the draft cannot be created yet, as translated sentences (empty: it can).
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function problems(array $data): array
    {
        $problems = [];
        $product = $data['product'];

        if (trim($product['name']['ar'] ?? '') === '') {
            $problems[] = __('assistant.issues.name');
        }

        if ($product['sector'] === null || ! Sector::query()->where('key', $product['sector'])->exists()) {
            $problems[] = __('assistant.issues.sector');
        }

        if ($product['storage'] === null || ! StorageType::query()->where('code', $product['storage'])->exists()) {
            $problems[] = __('assistant.issues.storage');
        }

        if (array_filter($data['stages'], fn (array $stage): bool => $stage['status'] === PlanDraftBuilder::ACCEPTED) === []) {
            $problems[] = __('assistant.issues.no_stages');
        }

        foreach ($data['stages'] as $stage) {
            foreach ($stage['hazards'] as $hazard) {
                $group = $hazard['new_hazard']['group'] ?? null;

                if ($stage['status'] === PlanDraftBuilder::ACCEPTED && $hazard['status'] === PlanDraftBuilder::ACCEPTED
                    && ($hazard['hazard'] ?? null) === null && $group !== null && HazardGroup::tryFrom($group) === null) {
                    $problems[] = __('assistant.issues.new_hazard_group', ['hazard' => $hazard['new_hazard']['name']['ar'] ?? '']);
                }
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $hazard
     * @param  array<string, GeneralHazard>  $newHazards  proposed hazards already created, by folded name
     */
    private function createHazard(ProductStage $stage, array $hazard, array &$newHazards): void
    {
        $general = $hazard['hazard'] !== null
            ? GeneralHazard::query()->where('code', $hazard['hazard'])->firstOrFail()
            : $this->newHazard($hazard['new_hazard'], $newHazards);

        // A hazard listed twice at one stage (two workbook rows) is kept once.
        if (StageHazard::query()->where('stage_id', $stage->id)->where('general_hazard_id', $general->id)->exists()) {
            return;
        }

        [$severity, $likelihood] = DraftSummary::rating($hazard);
        $class = $this->classifier->resolve($severity, $likelihood, StageHazardClass::tryFrom((string) ($hazard['plan_class'] ?? '')));

        $stageHazard = StageHazard::create([
            'stage_id' => $stage->id,
            'general_hazard_id' => $general->id,
            'severity' => $severity,
            'likelihood' => $likelihood,
            'plan_class' => $class,
            'control_measure' => $hazard['control_measure'] ?: null,
            'justification' => $hazard['justification'] ?: null,
            'ccp_candidate' => $class === StageHazardClass::Ccp,
        ]);
        $stageHazard->setRelation('stage', $stage);

        foreach (DraftSummary::acceptedLimits($hazard) as $limit) {
            $this->limits->add($stageHazard, [...$this->limitAttributes($limit['fields']), 'control_class' => $class?->value]);
        }

        if (($class === StageHazardClass::Ccp || $class === StageHazardClass::Oprp) && ! $stageHazard->criticalLimits()->exists()) {
            $card = StageCriticalLimit::nextCard($stage->product);
            StageCriticalLimit::create([
                'stage_hazard_id' => $stageHazard->id, 'code' => $card.'-0', 'card' => $card, 'option_no' => 0,
                'control_class' => $class->value, 'is_default' => false, 'status' => ['ar' => StageLimits::EMPTY_CARD_STATUS, 'en' => StageLimits::EMPTY_CARD_STATUS_EN],
            ]);
        }
    }

    /**
     * @param  array{name: array<string, string>, group: ?string}  $proposal
     * @param  array<string, GeneralHazard>  $newHazards
     */
    private function newHazard(array $proposal, array &$newHazards): GeneralHazard
    {
        $folded = TextMatch::fold((string) ($proposal['name']['ar'] ?? ''));

        if (isset($newHazards[$folded])) {
            return $newHazards[$folded];
        }

        // The same wording may have reached the library meanwhile.
        $existing = GeneralHazard::query()->get()->first(fn (GeneralHazard $hazard): bool => TextMatch::fold((string) $hazard->getTranslation('name', 'ar', false)) === $folded);

        if ($existing === null) {
            GeneralHazard::query()->lockForUpdate()->count();
            $existing = GeneralHazard::create([
                'code' => GeneralHazard::nextCode(),
                'group' => HazardGroup::tryFrom((string) ($proposal['group'] ?? '')),
                'name' => $proposal['name'],
                'active' => true,
            ]);
        }

        return $newHazards[$folded] = $existing;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function limitAttributes(array $fields): array
    {
        $attributes = [];

        foreach (PlanDraftBuilder::LIMIT_FIELDS as $field) {
            $value = $fields[$field] ?? null;

            if (in_array($field, PlanDraftBuilder::LIMIT_TRANSLATABLE, true)) {
                $value = is_array($value) ? array_filter($value, fn (mixed $text): bool => trim((string) $text) !== '') : [];
                $attributes[$field] = $value === [] ? null : $value;

                continue;
            }

            $attributes[$field] = $field === 'is_default' ? (bool) $value : ($value === '' ? null : $value);
        }

        return $attributes;
    }
}
