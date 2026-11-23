<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StageHazardRequest;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageHazard;
use Illuminate\Http\RedirectResponse;

/**
 * The general hazards expected at a product stage, with their S × L and control class.
 */
class StageHazardController extends Controller
{
    public function store(StageHazardRequest $request, Product $product, ProductStage $stage): RedirectResponse
    {
        $stage->hazards()->create($request->stageHazardData());

        return $this->back($product, $stage, __('reference.flash.stage_hazard_added', ['code' => $stage->code]));
    }

    public function update(StageHazardRequest $request, Product $product, ProductStage $stage, StageHazard $hazard): RedirectResponse
    {
        $hazard->update($request->stageHazardData());

        return $this->back($product, $stage, __('reference.flash.saved', ['code' => $stage->code]));
    }

    public function destroy(Product $product, ProductStage $stage, StageHazard $hazard): RedirectResponse
    {
        $hazard->delete();

        return $this->back($product, $stage, __('reference.flash.stage_hazard_removed', ['code' => $stage->code]));
    }

    private function back(Product $product, ProductStage $stage, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.reference.products.show', $product).'#stage-card-'.$stage->id)->with('status', $message);
    }
}
