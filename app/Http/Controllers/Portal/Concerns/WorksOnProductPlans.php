<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal\Concerns;

use App\Models\ClientBranch;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;
use App\Services\Haccp\ProductPlans;
use App\Services\PortalSession;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Product HACCP plans in the portal follow the branch's products: the open branch's (or, in "all
 * branches" mode, every accessible branch's). Changes always go to the open branch's own copy.
 * Expects $this->portal (PortalSession) and $this->plans (ProductPlans).
 *
 * @property-read PortalSession $portal
 * @property-read ProductPlans $plans
 */
trait WorksOnProductPlans
{
    /**
     * Branches whose products are in view.
     *
     * @return list<int>
     */
    protected function planBranchIds(): array
    {
        $branch = $this->portal->currentBranch();

        return $branch ? [$branch->id] : $this->portal->branches()->pluck('id')->all();
    }

    /**
     * The products in view, by code, with their sector and storage type.
     *
     * @return Collection<int, Product>
     */
    protected function planProducts(): Collection
    {
        return Product::query()
            ->active()
            ->visibleTo($this->portal->user()->client)
            ->whereIn('id', DB::table('branch_products')->whereIn('branch_id', $this->planBranchIds())->select('product_id'))
            ->with(['sector', 'storageType'])
            ->orderBy('code')
            ->get();
    }

    /**
     * 404 unless the product is one of the products in view.
     */
    protected function ensurePlanInView(Product $product): void
    {
        abort_unless(DB::table('branch_products')->whereIn('branch_id', $this->planBranchIds())->where('product_id', $product->id)->exists(), 404);
    }

    /**
     * The open branch, which must make the product; its plan is the one being changed.
     */
    protected function editableBranch(Product $product): ClientBranch
    {
        // "All branches" is read-only: back to the plan, asking for a branch (11_ClientCenter needBranch()).
        $branch = $this->portal->currentBranch() ?? throw new HttpResponseException(request()->expectsJson()
            ? response()->json(['message' => __('product_plans.choose_branch')], 409)
            : redirect()->route('portal.product-plans.show', $product->code)->with('error', __('product_plans.choose_branch')),
        );
        abort_unless($branch->products()->whereKey($product->id)->exists(), 404);

        return $branch;
    }

    /**
     * The plan the open branch edits (its copy, else SAFORA's).
     */
    protected function editablePlan(ClientBranch $branch, Product $product): PlanSlice
    {
        return $this->plans->plan($branch, $product);
    }

    /**
     * Back to the plan screen, at $fragment, with the "saved in the branch plan" message.
     */
    protected function backToPlan(Product $product, ClientBranch $branch, string $fragment, string $message = 'product_plans.flash.saved'): RedirectResponse
    {
        return redirect()->route('portal.product-plans.show', $product->code)
            ->withFragment($fragment)
            ->with('status', __($message, ['branch' => $branch->name, 'code' => $product->code]));
    }
}
