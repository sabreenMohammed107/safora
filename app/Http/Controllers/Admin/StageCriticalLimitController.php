<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StageCriticalLimitRequest;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Services\Haccp\StageLimits;
use Illuminate\Http\RedirectResponse;

/**
 * The critical limit options of a hazard at a product stage. A hazard keeps one card (LC-…); each new
 * option is an alternative on that card, and marking one as default unmarks the others.
 */
class StageCriticalLimitController extends Controller
{
    public function __construct(private readonly StageLimits $limits) {}

    public function store(StageCriticalLimitRequest $request, Product $product, ProductStage $stage, StageHazard $hazard): RedirectResponse
    {
        $limit = $this->limits->add($hazard, $request->limitData());

        return $this->back($product, $stage, __('reference.flash.created', ['code' => $limit->code]));
    }

    public function update(StageCriticalLimitRequest $request, Product $product, ProductStage $stage, StageHazard $hazard, StageCriticalLimit $criticalLimit): RedirectResponse
    {
        $this->limits->update($criticalLimit, $request->limitData());

        return $this->back($product, $stage, __('reference.flash.saved', ['code' => $criticalLimit->code]));
    }

    public function destroy(Product $product, ProductStage $stage, StageHazard $hazard, StageCriticalLimit $criticalLimit): RedirectResponse
    {
        $this->limits->delete($criticalLimit);

        return $this->back($product, $stage, __('reference.flash.deleted', ['code' => $criticalLimit->code]));
    }

    private function back(Product $product, ProductStage $stage, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.reference.products.show', $product).'#stage-card-'.$stage->id)->with('status', $message);
    }
}
