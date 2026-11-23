<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRowRequest;
use App\Models\Product;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Saves one row of a HACCP plan table in one go: the hazard's S, L, class and control measure, and its
 * default critical limit (created on a new card when the hazard has none yet), on one product.
 */
class PlanRowController extends Controller
{
    public function update(PlanRowRequest $request, Product $product, StageHazard $stageHazard): RedirectResponse
    {
        abort_unless($stageHazard->stage()->where('product_id', $product->id)->exists(), 404);

        DB::transaction(function () use ($request, $product, $stageHazard): void {
            $stageHazard->update($request->hazardData());

            $limitData = $request->limitData();
            $limit = $stageHazard->criticalLimits()->where('is_default', true)->first() ?? $stageHazard->criticalLimits()->first();

            if ($limit !== null) {
                $limit->update($limitData ?? array_fill_keys(['operator', 'target_value', 'value2', 'unit', 'time_operator', 'time_value', 'time_unit', 'limit_text', 'monitoring'], null));
            } elseif ($limitData !== null) {
                StageCriticalLimit::query()->lockForUpdate()->count();
                $card = StageCriticalLimit::nextCard($product);

                $stageHazard->criticalLimits()->create([
                    ...$limitData,
                    'card' => $card, 'option_no' => 1, 'code' => $card.'-1', 'is_default' => true,
                    'control_class' => $stageHazard->plan_class,
                ]);
            }
        });

        return back()
            ->withFragment('row-'.$stageHazard->id)
            ->with('status', __('reference.plan.saved', ['code' => $product->code]));
    }
}
