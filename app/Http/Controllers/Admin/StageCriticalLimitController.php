<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StageCriticalLimitRequest;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * The critical limit options of a hazard at a product stage. A hazard keeps one card (LC-…); each new
 * option is an alternative on that card, and marking one as default unmarks the others.
 */
class StageCriticalLimitController extends Controller
{
    public function store(StageCriticalLimitRequest $request, Product $product, ProductStage $stage, StageHazard $hazard): RedirectResponse
    {
        $limit = DB::transaction(function () use ($request, $product, $hazard): StageCriticalLimit {
            StageCriticalLimit::query()->lockForUpdate()->count();

            $card = $hazard->criticalLimits()->value('card') ?? StageCriticalLimit::nextCard($product);
            $option = (int) StageCriticalLimit::query()->where('card', $card)->max('option_no') + 1;

            $limit = $hazard->criticalLimits()->create([...$request->limitData(), 'card' => $card, 'option_no' => $option, 'code' => $card.'-'.$option]);
            $this->keepOneDefault($limit);

            return $limit;
        });

        return $this->back($product, $stage, __('reference.flash.created', ['code' => $limit->code]));
    }

    public function update(StageCriticalLimitRequest $request, Product $product, ProductStage $stage, StageHazard $hazard, StageCriticalLimit $criticalLimit): RedirectResponse
    {
        DB::transaction(function () use ($request, $criticalLimit): void {
            $criticalLimit->update($request->limitData());
            $this->keepOneDefault($criticalLimit);
        });

        return $this->back($product, $stage, __('reference.flash.saved', ['code' => $criticalLimit->code]));
    }

    public function destroy(Product $product, ProductStage $stage, StageHazard $hazard, StageCriticalLimit $criticalLimit): RedirectResponse
    {
        $criticalLimit->delete();

        return $this->back($product, $stage, __('reference.flash.deleted', ['code' => $criticalLimit->code]));
    }

    /**
     * Only one option of a card is the default.
     */
    private function keepOneDefault(StageCriticalLimit $limit): void
    {
        if ($limit->is_default) {
            StageCriticalLimit::query()->where('card', $limit->card)->whereKeyNot($limit->id)->update(['is_default' => false]);
        }
    }

    private function back(Product $product, ProductStage $stage, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.reference.products.show', $product).'#stage-card-'.$stage->id)->with('status', $message);
    }
}
