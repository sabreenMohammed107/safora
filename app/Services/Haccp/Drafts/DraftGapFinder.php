<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Enums\StageHazardClass;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageHazard;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Compares a draft with the library products closest to it and adds what they have and the draft lacks, as
 * suggestions the admin accepts or rejects (no AI: counts over the library):
 *
 * - a stage more than half of the similar products have, at least two (with its hazards and limits copied
 *   from one of them);
 * - a hazard more than half of the matching stages of at least two similar products have;
 * - an S×L for an unrated hazard (the median of the same hazard at the similar stages);
 * - a limit to copy for a CCP / OPRP hazard without one (the same hazard at a similar stage).
 *
 * A suggestion is made once: rejecting it does not bring it back.
 */
final class DraftGapFinder
{
    /** Stages whose names are at least this similar are the same stage. */
    private const float STAGE_MATCH = 0.5;

    public function __construct(
        private SimilarProducts $similarProducts,
        private RiskClassifier $classifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{data: array<string, mixed>, added: list<string>, compared: list<string>} the draft with the new
     *                                                                                        suggestions, what was
     *                                                                                        added, and the products
     *                                                                                        compared
     */
    public function find(array $data, ?string $excludeProductCode = null): array
    {
        $builder = new PlanDraftBuilder($data);
        $product = $data['product'];
        $similar = (new EloquentCollection(array_column($this->similarProducts->find((string) ($product['name']['ar'] ?? ''), $product['sector'], $product['storage'], 6), 'product')))
            ->reject(fn (Product $candidate): bool => $candidate->code === $excludeProductCode)
            ->take(5)
            ->values();

        if ($similar->isEmpty()) {
            return ['data' => $builder->data(), 'added' => [], 'compared' => []];
        }

        $similar->load(['stages.hazards' => fn ($query) => $query->with(['generalHazard', 'criticalLimits'])->orderBy('id')]);
        $added = [];

        $this->suggestStages($builder, $data, $similar, $added);
        $data = $builder->data();

        foreach ($data['stages'] as $stage) {
            if ($stage['status'] === PlanDraftBuilder::REJECTED) {
                continue;
            }

            $matched = $this->matchingStages((string) ($stage['name']['ar'] ?? ''), $similar);

            if ($matched->isEmpty()) {
                continue;
            }

            $this->suggestHazards($builder, $stage, $matched, $added);

            foreach ($stage['hazards'] as $hazard) {
                if ($hazard['status'] === PlanDraftBuilder::REJECTED || ($hazard['hazard'] ?? null) === null) {
                    continue;
                }

                $same = $matched->flatMap(fn (ProductStage $similarStage) => $similarStage->hazards)
                    ->filter(fn (StageHazard $candidate): bool => $candidate->generalHazard->code === $hazard['hazard']);

                $this->suggestRating($builder, $hazard, $same, $added);
                $this->suggestLimit($builder, $hazard, $same, $added);
            }
        }

        return [
            'data' => $builder->data(),
            'added' => $added,
            'compared' => $similar->map(fn (Product $candidate): string => $candidate->code.' '.$candidate->name)->all(),
        ];
    }

    /**
     * Stages at least half of the similar products (and at least two) have and the draft does not.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Product>  $similar
     * @param  list<string>  $added
     */
    private function suggestStages(PlanDraftBuilder $builder, array $data, Collection $similar, array &$added): void
    {
        $needed = max(2, self::majority($similar->count()));
        $draftStages = array_filter($data['stages'], fn (array $stage): bool => $stage['status'] !== PlanDraftBuilder::REJECTED);
        $draftNames = array_values(array_map(fn (array $stage): string => (string) ($stage['name']['ar'] ?? ''), $draftStages));
        $draftKeys = array_values(array_column($draftStages, 'key'));

        foreach ($similar as $product) {
            $previousKey = null;

            foreach ($product->stages as $stage) {
                $name = (string) $stage->getTranslation('name', 'ar', false);
                $inDraft = $this->bestMatch($name, $draftNames);

                if ($inDraft !== null) {
                    $previousKey = $draftKeys[$inDraft];

                    continue;
                }

                $signature = 'stage|'.TextMatch::fold($name);
                $having = $similar->filter(fn (Product $other): bool => $other->stages->contains(fn (ProductStage $otherStage): bool => TextMatch::similarity($name, (string) $otherStage->getTranslation('name', 'ar', false)) >= self::STAGE_MATCH));

                if ($having->count() < $needed || $builder->wasChecked($signature)) {
                    continue;
                }

                $codes = $having->pluck('code')->implode(__('common.list_separator'));
                [$previousKey] = $builder->copyStagesFrom($product->code, [$stage->code], $previousKey ?? 'start', PlanDraftBuilder::SUGGESTED, PlanDraftBuilder::message('assistant.gaps.stage_reason', ['count' => $having->count(), 'total' => $similar->count(), 'products' => $codes]));
                $builder->markChecked($signature);
                $draftNames[] = $name;
                $draftKeys[] = $previousKey;
                $added[] = __('assistant.gaps.stage', ['stage' => $name, 'count' => $having->count(), 'total' => $similar->count()]);
            }
        }
    }

    /**
     * Hazards most of the matching stages have and this draft stage does not.
     *
     * @param  array<string, mixed>  $stage
     * @param  Collection<int, ProductStage>  $matched
     * @param  list<string>  $added
     */
    private function suggestHazards(PlanDraftBuilder $builder, array $stage, Collection $matched, array &$added): void
    {
        if ($matched->count() < 2) {
            return;
        }

        $present = array_filter(array_column($stage['hazards'], 'hazard'));
        $byHazard = $matched->flatMap(fn (ProductStage $similarStage) => $similarStage->hazards)->groupBy(fn (StageHazard $hazard): string => $hazard->generalHazard->code);

        foreach ($byHazard as $code => $hazards) {
            $stagesWithIt = $hazards->pluck('stage_id')->unique()->count();
            $signature = "hazard|{$stage['key']}|{$code}";

            if (in_array($code, $present, true) || $stagesWithIt < self::majority($matched->count()) || $builder->wasChecked($signature)) {
                continue;
            }

            /** @var StageHazard $example */
            $example = $hazards->first();
            $reason = PlanDraftBuilder::message('assistant.gaps.hazard_reason', ['count' => $stagesWithIt, 'total' => $matched->count()]);
            $refs = $hazards->map(fn (StageHazard $hazard): string => $hazard->stage->product->code ?? '')->unique()->implode(__('common.list_separator'));
            $key = $builder->addHazard(
                $stage['key'], (string) $code, null,
                $this->median($hazards->pluck('severity')), $this->median($hazards->pluck('likelihood')),
                $this->mostCommonClass($hazards), (string) $example->getTranslation('control_measure', 'ar', false),
                PlanDraftBuilder::origin('similar', $refs, $reason), PlanDraftBuilder::SUGGESTED,
            );
            $builder->markChecked($signature);
            $added[] = __('assistant.gaps.hazard', ['hazard' => $code.' '.$example->generalHazard->name, 'stage' => $stage['name']['ar'] ?? $stage['key'], 'key' => $key]);
        }
    }

    /**
     * @param  array<string, mixed>  $hazard
     * @param  Collection<int, StageHazard>  $same
     * @param  list<string>  $added
     */
    private function suggestRating(PlanDraftBuilder $builder, array $hazard, Collection $same, array &$added): void
    {
        [$severity, $likelihood] = DraftSummary::rating($hazard);
        $rated = $same->filter(fn (StageHazard $candidate): bool => $candidate->severity !== null && $candidate->likelihood !== null);
        $signature = "rating|{$hazard['key']}";

        if (($severity !== null && $likelihood !== null) || ($hazard['sl_status'] ?? null) !== null || $rated->isEmpty() || $builder->wasChecked($signature)) {
            return;
        }

        $s = (int) $this->median($rated->pluck('severity'));
        $l = (int) $this->median($rated->pluck('likelihood'));
        $refs = $rated->map(fn (StageHazard $candidate): string => $candidate->stage->product->code.' · '.$candidate->stage->code)->unique()->take(3)->implode(__('common.list_separator'));
        $builder->suggestRating($hazard['key'], $s, $l, PlanDraftBuilder::origin('similar', $refs, PlanDraftBuilder::message('assistant.gaps.rating_reason', ['count' => $rated->count()])));
        $builder->markChecked($signature);
        $added[] = __('assistant.gaps.rating', ['hazard' => $hazard['hazard'], 'severity' => $s, 'likelihood' => $l]);
    }

    /**
     * @param  array<string, mixed>  $hazard
     * @param  Collection<int, StageHazard>  $same
     * @param  list<string>  $added
     */
    private function suggestLimit(PlanDraftBuilder $builder, array $hazard, Collection $same, array &$added): void
    {
        $class = DraftSummary::suggestedClass($hazard, $this->classifier);
        $signature = "limit|{$hazard['key']}";

        if (! in_array($class, [StageHazardClass::Ccp, StageHazardClass::Oprp], true)
            || array_filter($hazard['limits'], fn (array $limit): bool => $limit['status'] !== PlanDraftBuilder::REJECTED && PlanDraftBuilder::limitHasValue($limit['fields'])) !== []
            || $builder->wasChecked($signature)) {
            return;
        }

        $limit = $same->flatMap(fn (StageHazard $candidate) => $candidate->criticalLimits)
            ->sortByDesc(fn ($limit): int => (int) $limit->is_default)
            ->first(fn ($limit): bool => PlanDraftBuilder::limitHasValue(PlanDraftBuilder::limitFields($limit)));

        if ($limit === null) {
            return;
        }

        $builder->copyLimit($hazard['key'], $limit->code, PlanDraftBuilder::SUGGESTED, PlanDraftBuilder::message('assistant.gaps.limit_reason'));
        $builder->markChecked($signature);
        $added[] = __('assistant.gaps.limit', ['hazard' => $hazard['hazard'], 'limit' => $limit->code, 'summary' => $limit->summary()]);
    }

    /**
     * More than half of $total: 2 of 2, 2 of 3, 3 of 5.
     */
    private static function majority(int $total): int
    {
        return intdiv($total, 2) + 1;
    }

    /**
     * For each similar product, its stage closest to this name (when close enough).
     *
     * @param  Collection<int, Product>  $similar
     * @return Collection<int, ProductStage>
     */
    private function matchingStages(string $name, Collection $similar): Collection
    {
        return $similar->map(function (Product $product) use ($name): ?ProductStage {
            $best = null;
            $bestScore = self::STAGE_MATCH;

            foreach ($product->stages as $stage) {
                $score = TextMatch::similarity($name, (string) $stage->getTranslation('name', 'ar', false));

                if ($score >= $bestScore) {
                    [$best, $bestScore] = [$stage, $score];
                }
            }

            return $best;
        })->filter()->values();
    }

    /**
     * @param  list<string>  $names
     */
    private function bestMatch(string $name, array $names): ?int
    {
        $best = null;
        $bestScore = self::STAGE_MATCH;

        foreach ($names as $index => $candidate) {
            $score = TextMatch::similarity($name, $candidate);

            if ($score >= $bestScore) {
                [$best, $bestScore] = [$index, $score];
            }
        }

        return $best;
    }

    /**
     * @param  Collection<int, mixed>  $values
     */
    private function median(Collection $values): ?int
    {
        $sorted = $values->filter(fn (mixed $value): bool => $value !== null)->map(fn (mixed $value): int => (int) $value)->sort()->values();

        return $sorted->isEmpty() ? null : $sorted[intdiv($sorted->count() - 1, 2)];
    }

    /**
     * @param  Collection<int, StageHazard>  $hazards
     */
    private function mostCommonClass(Collection $hazards): ?string
    {
        $classes = $hazards->map(fn (StageHazard $hazard): ?string => $hazard->plan_class?->value)->filter()->countBy()->sortDesc();

        return $classes->keys()->first();
    }
}
