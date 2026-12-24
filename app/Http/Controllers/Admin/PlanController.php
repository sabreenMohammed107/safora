<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Models\Plan;
use App\Services\PriceQuote;
use App\Services\PricingService;
use App\Services\SubscriptionPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Plans & pricing (01_ADMIN.md §E): the two plans are edited only, never added or deleted.
 * Quotes are computed live from the plan, so a saved change applies to every subscribed client.
 */
class PlanController extends Controller
{
    /**
     * Branch counts shown in each plan's price table.
     */
    private const array SAMPLE_BRANCHES = [1, 2, 3, 5];

    public function __construct(private readonly PricingService $pricing) {}

    public function index(): View
    {
        $plans = Plan::query()
            ->with(['modules', 'includedPlan.modules'])
            ->withCount('subscriptions')
            ->orderBy('price_monthly')
            ->get();

        return view('admin.plans.index', [
            'plans' => $plans,
            'sampleBranches' => self::SAMPLE_BRANCHES,
            'quotes' => $plans->mapWithKeys(fn (Plan $plan): array => [$plan->id => $this->sampleQuotes($plan)]),
            'bank' => app(SubscriptionPayments::class)->bankDetails(),
        ]);
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan): void {
            $plan->update($request->planData());
            $plan->syncModules($request->ownModules());
        });

        return redirect()->route('admin.plans.index')
            ->with('status', __('admin.plans.flash.saved', ['name' => $plan->name]));
    }

    /**
     * @return array<string, array<int, PriceQuote>> cycle => branches => quote
     */
    private function sampleQuotes(Plan $plan): array
    {
        $quotes = [];

        foreach (BillingCycle::cases() as $cycle) {
            foreach (self::SAMPLE_BRANCHES as $branches) {
                $quotes[$cycle->value][$branches] = $this->pricing->quote($plan, $cycle, $branches);
            }
        }

        return $quotes;
    }
}
