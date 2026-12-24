<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ReferralController;
use App\Http\Requests\RegisterClientRequest;
use App\Models\Plan;
use App\Models\SectorCategory;
use App\Services\ClientRegistrationService;
use App\Services\PriceQuote;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function create(Request $request, PricingService $pricing): View
    {
        $plans = Plan::query()->active()->with(['modules', 'includedPlan'])->orderBy('price_monthly')->get();

        return view('portal.auth.register', [
            'categories' => SectorCategory::query()->active()->orderBy('code')->get(),
            'referringAgent' => ReferralController::referringAgent($request),
            'plans' => $plans,
            // One branch (the main one) with VAT, as the first payment would be: plan id => cycle => quote.
            'quotes' => $plans->mapWithKeys(fn (Plan $plan): array => [$plan->id => collect(BillingCycle::cases())
                ->mapWithKeys(fn (BillingCycle $cycle): array => [$cycle->value => $pricing->quote($plan, $cycle, 1)])
                ->all()])->all(),
        ]);
    }

    public function store(RegisterClientRequest $request, ClientRegistrationService $registration): RedirectResponse
    {
        $client = $registration->register(
            $request->companyData(),
            $request->string('password')->value(),
            $request->documents(),
            ReferralController::referringAgent($request),
            $request->plan(),
            $request->cycle(),
        );

        $request->session()->forget(ReferralController::SESSION_KEY);

        return redirect()
            ->route('portal.login')
            ->with('status', __('portal.register.submitted', ['code' => $client->code]));
    }

    /**
     * How much the annual cycle saves against twelve monthly payments (halalas, never negative).
     *
     * @param  array<string, PriceQuote>  $quotes
     */
    public static function annualSaving(array $quotes): int
    {
        if (! isset($quotes['monthly'], $quotes['annual'])) {
            return 0;
        }

        return max(0, $quotes['monthly']->total * 12 - $quotes['annual']->total);
    }
}
