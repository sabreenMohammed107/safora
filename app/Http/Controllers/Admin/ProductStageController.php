<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductStageRequest;
use App\Models\Product;
use App\Models\ProductStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The stages of a product's HACCP plan: add (at a position), rename, move up/down and delete. After every
 * change the stages are renumbered and each points at the stage after it, so the flow diagram follows.
 */
class ProductStageController extends Controller
{
    public function store(ProductStageRequest $request, Product $product): RedirectResponse
    {
        $stage = DB::transaction(function () use ($request, $product): ProductStage {
            ProductStage::query()->where('product_id', $product->id)->lockForUpdate()->count();

            $order = $product->stages()->pluck('id')->all();
            $stage = $product->stages()->create([
                ...$request->stageData(),
                'code' => $product->nextStageCode(),
                'sequence' => count($order) + 1,
            ]);

            $position = match (true) {
                $request->filled('after_stage_id') => array_search($request->integer('after_stage_id'), $order, true) + 1,
                $request->input('position') === 'start' => 0,
                default => count($order),
            };
            array_splice($order, $position, 0, [$stage->id]);

            $product->resequenceStages($order);

            return $stage;
        });

        return $this->back($product, $stage, __('reference.flash.created', ['code' => $stage->code]));
    }

    public function update(ProductStageRequest $request, Product $product, ProductStage $stage): RedirectResponse
    {
        $stage->update($request->stageData());

        return $this->back($product, $stage, __('reference.flash.saved', ['code' => $stage->code]));
    }

    public function move(Request $request, Product $product, ProductStage $stage): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        DB::transaction(function () use ($product, $stage, $direction): void {
            $order = $product->stages()->pluck('id')->all();
            $index = array_search($stage->id, $order, true);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($target < 0 || $target >= count($order)) {
                return;
            }

            [$order[$index], $order[$target]] = [$order[$target], $order[$index]];
            $product->resequenceStages($order);
        });

        return redirect()->to(route('admin.reference.products.show', $product).'#stage-card-'.$stage->id);
    }

    public function destroy(Product $product, ProductStage $stage): RedirectResponse
    {
        DB::transaction(function () use ($product, $stage): void {
            $stage->delete();
            $product->resequenceStages();
        });

        return redirect()->to(route('admin.reference.products.show', $product).'#stages')
            ->with('status', __('reference.flash.deleted', ['code' => $stage->code]));
    }

    private function back(Product $product, ProductStage $stage, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.reference.products.show', $product).'#stage-card-'.$stage->id)->with('status', $message);
    }
}
