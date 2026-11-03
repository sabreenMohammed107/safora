<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\PlanModule;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\PortalSession;
use App\Services\PricingService;
use Illuminate\View\View;

/**
 * "Subscription & limits" (02_CLIENT_PORTAL.md "حسابي"): the company's plan, its price for the
 * current number of active branches, usage against the plan's limits, and which modules each plan
 * unlocks — priced for this company — so a manager can see what an upgrade would bring.
 * Plan changes are made by the SAFORA team. Requires subscription.view.
 */
class SubscriptionController extends Controller
{
    public function __invoke(PortalSession $portal, PricingService $pricing): View
    {
        $client = $portal->user()->client;
        $subscription = $client->subscription->load('plan.modules', 'plan.includedPlan.modules');
        $activeBranches = $client->branches()->active()->count();

        $plans = Plan::query()->active()->with(['modules', 'includedPlan.modules'])->orderBy('price_monthly')->get();

        return view('portal.subscription', [
            'client' => $client,
            'subscription' => $subscription,
            'plan' => $subscription->plan,
            'quote' => $pricing->quoteSubscription($subscription, $activeBranches),
            'branchCost' => $pricing->additionalBranchCost($subscription, $activeBranches),
            'daysLeft' => max(0, (int) today()->diffInDays($subscription->end_date, false)),
            'usage' => [
                'branches' => ['used' => $activeBranches, 'limit' => $subscription->plan->max_sites],
                'users' => ['used' => $client->users()->where('active', true)->count(), 'limit' => $subscription->plan->max_users],
            ],
            'modules' => PlanModule::cases(),
            'plans' => $plans,
            'planQuotes' => $plans->mapWithKeys(fn (Plan $plan): array => [
                $plan->id => $pricing->quote($plan, $subscription->cycle, $activeBranches),
            ]),
        ]);
    }
}
