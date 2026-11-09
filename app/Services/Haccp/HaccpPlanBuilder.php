<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\ProgramStatus;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlan;
use App\Models\HaccpPlanControl;
use App\Models\HaccpTeamMember;
use App\Models\HazardAnalysis;
use App\Models\ProcessFlow;
use App\Models\ProductDescription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Assembles a branch's HACCP plan from live data and tracks the 12 Codex steps:
 *
 *  1 team (a leader and at least one more member) · 2 product description · 3 intended use and
 *  consumers · 4 flow diagram with steps · 5 flow verified on site · 6 every hazard rated ·
 *  7 every hazard classified (CCP / OPRP / PRP) · 8–12 for every CCP / OPRP: limit, monitoring,
 *  corrective action, verification, records.
 *
 * Nothing is copied into the plan, so the plan always shows the current team, description, flow and
 * analysis; `changedSinceApproval()` compares their latest change with the approval time.
 */
class HaccpPlanBuilder
{
    /** @var list<string> */
    public const array STEPS = [
        'team', 'product', 'intended_use', 'flow', 'verify', 'hazards',
        'ccps', 'limits', 'monitoring', 'corrective', 'verification', 'records',
    ];

    /**
     * @return array{
     *     team: Collection<int, HaccpTeamMember>,
     *     description: ?ProductDescription,
     *     flow: ?ProcessFlow,
     *     analyses: Collection<int, HazardAnalysis>,
     *     controlRows: Collection<int, HazardAnalysis>,
     *     controls: Collection<int, HaccpPlanControl>,
     * }
     */
    public function context(HaccpPlan $plan): array
    {
        $flow = $plan->flow()?->load(['steps.stepType', 'steps.reworkTo', 'verifier']);
        $analyses = $flow
            ? $flow->analyses()->with(['hazard', 'step'])->get()
                ->sortBy(fn (HazardAnalysis $row): int => $row->step?->sequence ?? 0)->values()
            : collect();

        return [
            'team' => HaccpTeamMember::query()->where('branch_id', $plan->branch_id)->with('user')->orderBy('name')->get(),
            'description' => $plan->description()?->load(['rawMaterials', 'packagingMaterials']),
            'flow' => $flow,
            'analyses' => $analyses,
            'controlRows' => $analyses->filter(fn (HazardAnalysis $row): bool => $row->needsControl())->values(),
            'controls' => $plan->controls()->with(['criticalLimit', 'responsible', 'readings' => fn ($query) => $query->latest('recorded_at')])->get()->keyBy('hazard_analysis_id'),
        ];
    }

    /**
     * The 12 steps and whether each is done, in order.
     *
     * @param  array<string, mixed>  $context  from context()
     * @return array<string, bool>
     */
    public function steps(array $context): array
    {
        /** @var Collection<int, HazardAnalysis> $analyses */
        $analyses = $context['analyses'];
        /** @var Collection<int, HazardAnalysis> $controlRows */
        $controlRows = $context['controlRows'];
        /** @var Collection<int, HaccpPlanControl> $controls */
        $controls = $context['controls'];
        $description = $context['description'];
        $flow = $context['flow'];

        $classified = $analyses->isNotEmpty() && $analyses->every(fn (HazardAnalysis $row): bool => $row->effectiveDecision() !== null);
        $everyControl = fn (string $check): bool => $classified
            && $controlRows->every(fn (HazardAnalysis $row): bool => (bool) $controls->get($row->id)?->{$check}());

        return [
            'team' => $context['team']->count() >= 2 && $context['team']->contains(fn (HaccpTeamMember $member): bool => $member->isLeader()),
            'product' => $description !== null,
            'intended_use' => $description !== null && filled($description->intended_use) && filled($description->target_consumers),
            'flow' => $flow !== null && $flow->steps->isNotEmpty(),
            'verify' => $flow !== null && $flow->steps->isNotEmpty() && $flow->isVerified(),
            'hazards' => $analyses->isNotEmpty() && $analyses->every(fn (HazardAnalysis $row): bool => $row->score !== null),
            'ccps' => $classified,
            'limits' => $everyControl('hasLimit'),
            'monitoring' => $everyControl('hasMonitoring'),
            'corrective' => $everyControl('hasCorrectiveAction'),
            'verification' => $everyControl('hasVerification'),
            'records' => $everyControl('hasRecords'),
        ];
    }

    /**
     * @param  array<string, bool>  $steps  from steps()
     */
    public function isComplete(array $steps): bool
    {
        return ! in_array(false, $steps, true);
    }

    /**
     * When the plan's content last changed: team, description, flow and its steps, analysis, controls.
     *
     * @param  array<string, mixed>  $context  from context()
     */
    public function lastChangedAt(array $context): ?Carbon
    {
        $flow = $context['flow'];

        return collect([
            $context['team']->max('updated_at'),
            $context['description']?->updated_at,
            $flow?->steps->max('updated_at'),
            $context['analyses']->max('updated_at'),
            $context['controls']->max('updated_at'),
        ])->filter()->max();
    }

    /**
     * @param  array<string, mixed>  $context  from context()
     */
    public function changedSinceApproval(HaccpPlan $plan, array $context): bool
    {
        $changed = $this->lastChangedAt($context);

        return $plan->isApproved() && $plan->approved_at !== null && $changed !== null && $changed->greaterThan($plan->approved_at);
    }

    /**
     * Library limits for a hazard, the product's own sector first (at most five).
     *
     * @return Collection<int, HaccpCriticalLimit>
     */
    public function suggestLimits(HazardAnalysis $row, HaccpPlan $plan): Collection
    {
        $sectorKey = $plan->product->sector?->key;

        return HaccpCriticalLimit::query()
            ->where('status', ProgramStatus::Active)
            ->where('hazard_code', $row->hazard->code)
            ->orderBy('code')
            ->get()
            ->sortByDesc(fn (HaccpCriticalLimit $limit): int => (int) ($limit->sector === $sectorKey))
            ->take(5)
            ->values();
    }
}
