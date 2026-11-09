<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\HazardAnalysis;
use App\Models\HazardAssociation;
use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Models\ProcessStepType;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A branch's hazard analysis: its process flow per product, and pre-filling the checklist from the
 * hazard library. Pre-filling only adds what is missing, so the team's ratings and decisions survive
 * running it again (after adding steps, or after the library grew).
 */
class HazardAnalysisService
{
    /**
     * The branch's flow for a product (created when missing), with the given step types appended in
     * order when the flow does not have them yet.
     *
     * @param  list<int>  $stepTypeIds
     */
    public function flowFor(ClientBranch $branch, Product $product, array $stepTypeIds = []): ProcessFlow
    {
        return DB::transaction(function () use ($branch, $product, $stepTypeIds): ProcessFlow {
            $flow = ProcessFlow::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'product_id' => $product->id],
                ['client_id' => $branch->client_id],
            );

            $flow = ProcessFlow::query()->lockForUpdate()->findOrFail($flow->id);
            $present = $flow->steps()->whereNotNull('step_type_id')->pluck('step_type_id')->all();
            $sequence = (int) $flow->steps()->max('sequence');
            $types = ProcessStepType::query()->findMany($stepTypeIds)->keyBy('id');
            $added = false;

            foreach (array_unique($stepTypeIds) as $stepTypeId) {
                if (! $types->has($stepTypeId) || in_array($stepTypeId, $present, true)) {
                    continue;
                }

                $flow->steps()->create([
                    'step_type_id' => $stepTypeId,
                    'sequence' => ++$sequence,
                    'name' => $types[$stepTypeId]->getTranslations('name'),
                ]);
                $added = true;
            }

            if ($added) {
                $flow->clearVerification();
            }

            return $flow;
        });
    }

    /**
     * Adds a checklist row for every hazard the library expects for the product: its sector's
     * associations, a product-specific one taking precedence over the sector-wide one for the same
     * hazard and step. A step-type association lands on each flow step of that type (none: skipped);
     * a whole-process association lands on the flow itself. Returns the number of rows created.
     */
    public function prefillForBranchProduct(ClientBranch $branch, Product $product, ProcessFlow $flow, ?ClientUser $user = null): int
    {
        if ((int) $flow->branch_id !== (int) $branch->id || (int) $flow->product_id !== (int) $product->id) {
            throw new InvalidArgumentException("Process flow {$flow->id} does not belong to branch {$branch->id} and product {$product->id}.");
        }

        $targets = $this->targets($product, $flow->steps()->get());

        return DB::transaction(function () use ($branch, $flow, $user, $targets): int {
            ProcessFlow::query()->lockForUpdate()->findOrFail($flow->id);

            $existing = HazardAnalysis::query()
                ->where('process_flow_id', $flow->id)
                ->get(['hazard_id', 'process_step_id'])
                ->mapWithKeys(fn (HazardAnalysis $row): array => [self::key($row->hazard_id, $row->process_step_id) => true]);

            $created = 0;

            foreach ($targets as $key => [$association, $stepId]) {
                if ($existing->has($key)) {
                    continue;
                }

                HazardAnalysis::create([
                    'client_id' => $branch->client_id,
                    'branch_id' => $branch->id,
                    'process_flow_id' => $flow->id,
                    'process_step_id' => $stepId,
                    'hazard_id' => $association->hazard_id,
                    'hazard_association_id' => $association->id,
                    'severity' => $association->default_severity ?? $association->hazard->typical_severity,
                    'likelihood' => $association->default_likelihood,
                    'control_measures' => $association->getTranslation('typical_controls', app()->getLocale()) ?: null,
                    'created_by' => $user?->id,
                    'updated_by' => $user?->id,
                ]);

                $created++;
            }

            return $created;
        });
    }

    /**
     * The association to use for each (hazard, step) of the flow, keyed by self::key().
     *
     * @param  Collection<int, ProcessStep>  $steps
     * @return array<string, array{0: HazardAssociation, 1: ?int}>
     */
    private function targets(Product $product, Collection $steps): array
    {
        $associations = HazardAssociation::query()
            ->applicableTo($product)
            ->whereHas('hazard')
            ->with('hazard')
            ->orderByRaw('product_id is null')
            ->orderBy('id')
            ->get();

        $targets = [];

        foreach ($associations as $association) {
            $stepIds = $association->step_type_id === null
                ? [null]
                : $steps->where('step_type_id', $association->step_type_id)->pluck('id')->all();

            foreach ($stepIds as $stepId) {
                $targets[self::key($association->hazard_id, $stepId)] ??= [$association, $stepId];
            }
        }

        return $targets;
    }

    private static function key(int $hazardId, ?int $stepId): string
    {
        return $hazardId.':'.($stepId ?? 'flow');
    }
}
