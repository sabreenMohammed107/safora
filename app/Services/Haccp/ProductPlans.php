<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\BranchProductPlan;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\GeneralHazard;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Services\Translation\NameText;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The HACCP plan of each product a branch makes (docs/html-assets/11_ClientCenter.html): a branch reads
 * the SAFORA plan as the admin keeps it, until its first edit copies the plan into branch_product_plans.
 * From then on the branch edits its own copy; when the admin later changes the SAFORA plan the copy is
 * flagged as outdated, and restoring drops the copy so the branch follows SAFORA again.
 */
class ProductPlans
{
    /** @var array<int, PlanSlice> SAFORA plans built in this request, by product id */
    private array $safora = [];

    /** @var Collection<string, GeneralHazard>|null */
    private ?Collection $generalHazards = null;

    /** The request the caches above belong to (controllers, and so this service, outlive a request). */
    private ?int $cachedFor = null;

    /**
     * The SAFORA plan of a product.
     */
    public function safora(Product $product): PlanSlice
    {
        return $this->saforaPlans([$product->id])[$product->id];
    }

    /**
     * The SAFORA plans of several products, by product id (built with a few queries).
     *
     * @param  iterable<int>  $productIds
     * @return array<int, PlanSlice>
     */
    public function saforaPlans(iterable $productIds): array
    {
        $this->forgetOtherRequests();
        $ids = collect($productIds)->map(fn (mixed $id): int => (int) $id)->unique();
        $missing = $ids->reject(fn (int $id): bool => isset($this->safora[$id]))->values();

        if ($missing->isNotEmpty()) {
            $stages = ProductStage::query()
                ->whereIn('product_id', $missing)
                ->with(['hazards' => fn ($query) => $query->orderBy('id'), 'hazards.generalHazard:id,code', 'hazards.criticalLimits'])
                ->orderBy('sequence')->orderBy('id')
                ->get()
                ->groupBy('product_id');

            foreach ($missing as $id) {
                $this->safora[$id] = $this->build($stages->get($id, collect()));
            }
        }

        return $ids->mapWithKeys(fn (int $id): array => [$id => $this->safora[$id]])->all();
    }

    /**
     * The branch's copy of a product's plan, if it made one.
     */
    public function copy(ClientBranch $branch, Product $product): ?BranchProductPlan
    {
        return BranchProductPlan::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first();
    }

    /**
     * Copies of the given branches, grouped by branch id then product id.
     *
     * @param  iterable<int>  $branchIds
     * @return Collection<int, Collection<int, BranchProductPlan>>
     */
    public function copies(iterable $branchIds): Collection
    {
        return BranchProductPlan::query()
            ->whereIn('branch_id', collect($branchIds)->all())
            ->with('editor:id,name,name_en')
            ->get()
            ->groupBy('branch_id')
            ->map(fn (Collection $plans): Collection => $plans->keyBy('product_id'));
    }

    /**
     * The plan a branch works with: its copy, else the SAFORA plan. With no branch (all branches), SAFORA's.
     */
    public function plan(?ClientBranch $branch, Product $product, ?BranchProductPlan $copy = null): PlanSlice
    {
        $copy ??= $branch ? $this->copy($branch, $product) : null;

        return $copy !== null ? new PlanSlice($copy->data) : $this->safora($product);
    }

    /**
     * The plans a branch works with for several products, by product id: its copies, else SAFORA's.
     * With no branch ("all branches"), SAFORA's plans.
     *
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, BranchProductPlan>|null  $copies  the branch's copies by product id, if already loaded
     * @return array<int, PlanSlice>
     */
    public function plansFor(?ClientBranch $branch, Collection $products, ?Collection $copies = null): array
    {
        $copies ??= $branch === null ? collect() : BranchProductPlan::query()
            ->where('branch_id', $branch->id)
            ->whereIn('product_id', $products->pluck('id'))
            ->get()
            ->keyBy('product_id');

        $safora = $this->saforaPlans($products->pluck('id')->reject(fn (int $id): bool => $copies->has($id)));

        return $products->mapWithKeys(fn (Product $product): array => [
            $product->id => $copies->has($product->id) ? new PlanSlice($copies->get($product->id)->data) : $safora[$product->id],
        ])->all();
    }

    /**
     * The plan document numbers of the products, by code: HACCP-{batch code}-{nnn}, nnn counting the
     * products that share the batch code in code order (as in the mockup).
     *
     * @param  Collection<int, Product>  $products
     * @return array<string, string>
     */
    public function documentNumbers(Collection $products): array
    {
        $batches = $products->pluck('batch_code')->map(fn (?string $batch): string => $batch ?: 'PRD')->unique()->values();

        $order = Product::query()
            ->whereNull('client_id')
            ->where(fn ($query) => $query->whereIn('batch_code', $batches)->when($batches->contains('PRD'), fn ($query) => $query->orWhereNull('batch_code')))
            ->orderBy('code')
            ->get(['code', 'batch_code'])
            ->groupBy(fn (Product $product): string => $product->batch_code ?: 'PRD')
            ->map(fn (Collection $group): array => array_flip($group->pluck('code')->all()));

        return $products->mapWithKeys(function (Product $product) use ($order): array {
            $batch = $product->batch_code ?: 'PRD';
            $position = $order->get($batch, [])[$product->code] ?? null;

            return [$product->code => $position === null ? 'HACCP-'.$batch : sprintf('HACCP-%s-%03d', $batch, $position + 1)];
        })->all();
    }

    /**
     * Whether SAFORA changed the plan after the branch copied it.
     */
    public function isOutdated(BranchProductPlan $copy): bool
    {
        return $copy->base_signature !== $this->saforaPlans([$copy->product_id])[$copy->product_id]->signature();
    }

    /**
     * Applies $change to the branch's copy, copying the SAFORA plan first if the branch has no copy yet.
     *
     * @param  Closure(PlanSlice): mixed  $change
     */
    public function edit(ClientBranch $branch, Product $product, ClientUser $user, Closure $change): mixed
    {
        return DB::transaction(function () use ($branch, $product, $user, $change): mixed {
            $copy = BranchProductPlan::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->lockForUpdate()->first();
            $created = $copy === null;

            if ($created) {
                $base = $this->safora($product);
                $copy = new BranchProductPlan([
                    'client_id' => $branch->client_id,
                    'branch_id' => $branch->id,
                    'product_id' => $product->id,
                    'data' => $base->toArray(),
                    'base_signature' => $base->signature(),
                ]);
            }

            $plan = new PlanSlice($copy->data);
            $result = $change($plan);

            $copy->data = $plan->toArray();
            $copy->updated_by = $user->id;
            $copy->save();

            if ($created) {
                $branch->client->logActivity('plan_copied', ['code' => $product->code, 'branch' => NameText::of($branch)], $user);
            }

            return $result;
        });
    }

    /**
     * Drops the branch's copy so it follows the SAFORA plan again. Filled records are kept.
     */
    public function restore(ClientBranch $branch, Product $product, ClientUser $user): bool
    {
        $deleted = BranchProductPlan::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->delete() > 0;

        if ($deleted) {
            $branch->client->logActivity('plan_restored', ['code' => $product->code, 'branch' => NameText::of($branch)], $user);
        }

        return $deleted;
    }

    /**
     * Active general hazards (LH-…) by code, for names and the "add hazard" list.
     *
     * @return Collection<string, GeneralHazard>
     */
    public function generalHazards(): Collection
    {
        $this->forgetOtherRequests();

        return $this->generalHazards ??= GeneralHazard::query()->with('saudiHazards:id,code,name,group')->orderBy('code')->get()->keyBy('code');
    }

    /**
     * Drops the caches when they were filled for another request, so a copy is always made from,
     * and compared with, the SAFORA plan as it is now.
     */
    private function forgetOtherRequests(): void
    {
        $request = spl_object_id(request());

        if ($this->cachedFor !== $request) {
            $this->safora = [];
            $this->generalHazards = null;
            $this->cachedFor = $request;
        }
    }

    /**
     * @param  Collection<int, ProductStage>  $stages
     */
    private function build(Collection $stages): PlanSlice
    {
        $data = ['stages' => [], 'hazards' => [], 'limits' => []];

        foreach ($stages->values() as $index => $stage) {
            $data['stages'][] = [
                'code' => $stage->code,
                'seq' => $index + 1,
                'name' => $stage->getTranslations('name'),
                'cond' => $stage->is_conditional,
            ];

            foreach ($stage->hazards as $stageHazard) {
                $data['hazards'][] = $this->hazardRow($stage, $stageHazard);

                foreach ($stageHazard->criticalLimits as $limit) {
                    $data['limits'][] = $this->limitRow($stage, $stageHazard, $limit);
                }
            }
        }

        return new PlanSlice($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function hazardRow(ProductStage $stage, StageHazard $stageHazard): array
    {
        return [
            'stage' => $stage->code,
            'hazard' => $stageHazard->generalHazard->code,
            's' => $stageHazard->severity,
            'l' => $stageHazard->likelihood,
            'cls' => $stageHazard->plan_class?->value,
            'measure' => $stageHazard->getTranslations('control_measure'),
            'just' => $stageHazard->getTranslations('justification'),
            'cand' => $stageHazard->ccp_candidate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function limitRow(ProductStage $stage, StageHazard $stageHazard, StageCriticalLimit $limit): array
    {
        return [
            'code' => $limit->code,
            'card' => $limit->card,
            'opt' => $limit->option_no,
            'stage' => $stage->code,
            'hazard' => $stageHazard->generalHazard->code,
            'cls' => $limit->control_class?->value,
            'label' => $limit->getTranslations('option_label'),
            'op' => $limit->operator,
            'v1' => $limit->target_value,
            'v2' => $limit->value2,
            'unit' => $limit->unit,
            'top' => $limit->time_operator,
            'tv' => $limit->time_value,
            'tu' => $limit->time_unit,
            'text' => $limit->getTranslations('limit_text'),
            'mon' => $limit->getTranslations('monitoring'),
            'resp' => $limit->getTranslations('responsible'),
            'corr' => $limit->getTranslations('correction'),
            'ver' => $limit->getTranslations('verification'),
            'def' => $limit->is_default,
        ];
    }
}
