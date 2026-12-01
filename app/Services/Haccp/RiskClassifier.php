<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\StageHazardClass;
use App\Models\RiskClassRule;
use App\Models\StageHazard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Classifies a stage hazard from its S×L using the admin's score bands (risk_class_rules). A score in a
 * band gets that band's class (or none); a score no band covers, or a hazard not yet rated, keeps the
 * class chosen by hand.
 */
class RiskClassifier
{
    /** @var Collection<int, RiskClassRule>|null */
    private ?Collection $rules = null;

    /**
     * @return Collection<int, RiskClassRule>
     */
    public function rules(): Collection
    {
        return $this->rules ??= RiskClassRule::query()->orderBy('min_score')->get();
    }

    /**
     * The band covering this score, or null when none does.
     */
    public function ruleFor(?int $score): ?RiskClassRule
    {
        return $score === null ? null : $this->rules()->first(fn (RiskClassRule $rule): bool => $rule->covers($score));
    }

    /**
     * The class for this S and L: the covering band's, else $manual.
     */
    public function resolve(?int $severity, ?int $likelihood, ?StageHazardClass $manual): ?StageHazardClass
    {
        $score = $severity !== null && $likelihood !== null ? $severity * $likelihood : null;
        $rule = $this->ruleFor($score);

        return $rule === null ? $manual : $rule->plan_class;
    }

    /**
     * Each covered score → class value, or RiskClassRule::NONE. For the live preview in the plan editors.
     *
     * @return array<int, string>
     */
    public function map(): array
    {
        $map = [];

        foreach ($this->rules() as $rule) {
            foreach (range($rule->min_score, $rule->max_score) as $score) {
                $map[$score] ??= $rule->plan_class->value ?? RiskClassRule::NONE;
            }
        }

        return $map;
    }

    /**
     * Every class a band can give (the three classes and "None"), with its label and badge classes.
     *
     * @return array<string, array{label: string, style: string}>
     */
    public function options(): array
    {
        $options = [];

        foreach (StageHazardClass::cases() as $class) {
            $options[$class->value] = ['label' => $class->label(), 'style' => $class->badgeClasses()];
        }

        $options[RiskClassRule::NONE] = ['label' => __('reference.risk_classes.none'), 'style' => 'bg-canvas text-ink/55'];

        return $options;
    }

    /**
     * Replace every band, optionally re-classifying every rated stage hazard of every product. A hazard that
     * ends up CCP / OPRP without a limit gets an empty card.
     *
     * @param  list<array{min_score: int, max_score: int, plan_class: ?StageHazardClass}>  $bands
     * @return array{reclassified: int, cards: int} hazards whose class changed, empty cards added
     */
    public function replaceRules(array $bands, bool $reclassify): array
    {
        $result = DB::transaction(function () use ($bands, $reclassify): array {
            RiskClassRule::query()->delete();

            foreach ($bands as $band) {
                RiskClassRule::create($band);
            }

            if (! $reclassify) {
                return ['reclassified' => 0, 'cards' => 0];
            }

            $changed = 0;

            foreach ($bands as $band) {
                $class = $band['plan_class']?->value;

                $changed += StageHazard::query()
                    ->whereNotNull('severity')->whereNotNull('likelihood')
                    ->whereRaw('severity * likelihood between ? and ?', [$band['min_score'], $band['max_score']])
                    ->where(fn (Builder $query) => $class === null
                        ? $query->whereNotNull('plan_class')
                        : $query->whereNull('plan_class')->orWhere('plan_class', '!=', $class))
                    ->update(['plan_class' => $class]);
            }

            return ['reclassified' => $changed, 'cards' => app(StageLimits::class)->addMissingCards()];
        });

        $this->rules = null;

        return $result;
    }
}
